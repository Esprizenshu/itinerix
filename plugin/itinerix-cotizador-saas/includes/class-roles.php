<?php
/**
 * Clase para gestión de roles
 * VERSIÓN UNIFICADA — resuelve la contradicción entre 3 sistemas:
 *
 * PROBLEMA ANTERIOR:
 *   - itinerix-registro.php  creaba: itinerix_freelancer, itinerix_asesor, itinerix_admin_agencia
 *   - class-roles.php        creaba: admin_agencia, asesor_agencia  (diferente prefijo y nombre)
 *   - class-auth.php         buscaba en BD: 'admin' y 'asesor'      (completamente diferente)
 *   → Ninguno coincidía. El login funcionaba pero los permisos fallaban.
 *
 * SOLUCIÓN:
 *   - Roles de WordPress (wp_capabilities): itinerix_admin, itinerix_asesor, itinerix_freelancer
 *   - Columna `rol` en BD (itinerix_usuarios_agencia): 'admin' | 'asesor'  (sin prefijo, es internal)
 *   - class-auth.php sigue buscando 'admin'/'asesor' en BD — eso NO cambia.
 *   - El rol de WordPress solo se usa para: redirigir wp-admin, mostrar/ocultar admin bar.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Itinerix_Roles {

    /**
     * Crear roles de WordPress al activar el plugin
     * Llamar desde register_activation_hook en el plugin principal
     */
    public static function create_roles() {

        // Capacidades base compartidas
        $caps_base = [
            'read'         => true,
            'edit_posts'   => false,
            'delete_posts' => false,
            'upload_files' => true,
        ];

        // ------------------------------------------------------------------
        // ROL: Administrador de Agencia
        // Puede gestionar usuarios de su agencia y ver configuración
        // ------------------------------------------------------------------
        $caps_admin = array_merge($caps_base, [
            'itinerix_acceder_dashboard'   => true,
            'itinerix_crear_cotizaciones'  => true,
            'itinerix_ver_saldo'           => true,
            'itinerix_gestionar_usuarios'  => true,
            'itinerix_ver_configuracion'   => true,
        ]);
        add_role('itinerix_admin', 'Administrador de Agencia (Itinerix)', $caps_admin);

        // ------------------------------------------------------------------
        // ROL: Asesor de Agencia
        // Solo puede generar cotizaciones
        // ------------------------------------------------------------------
        $caps_asesor = array_merge($caps_base, [
            'itinerix_acceder_dashboard'   => true,
            'itinerix_crear_cotizaciones'  => true,
            'itinerix_ver_saldo'           => true,
        ]);
        add_role('itinerix_asesor', 'Asesor de Agencia (Itinerix)', $caps_asesor);

        // ------------------------------------------------------------------
        // ROL: Freelancer
        // Trabaja independiente, sin agencia
        // ------------------------------------------------------------------
        $caps_freelancer = array_merge($caps_base, [
            'itinerix_acceder_dashboard'   => true,
            'itinerix_crear_cotizaciones'  => true,
            'itinerix_ver_saldo'           => true,
        ]);
        add_role('itinerix_freelancer', 'Freelancer (Itinerix)', $caps_freelancer);
    }

    /**
     * Eliminar roles al desactivar el plugin
     */
    public static function remove_roles() {
        remove_role('itinerix_admin');
        remove_role('itinerix_asesor');
        remove_role('itinerix_freelancer');
    }

    /**
     * Migrar usuarios con roles antiguos al nuevo sistema
     * 
     * Roles anteriores que pueden existir en la BD de WordPress:
     *   - admin_agencia       → itinerix_admin
     *   - asesor_agencia      → itinerix_asesor
     *   - agencia_asesor      → itinerix_asesor
     *   - itinerix_admin_agencia → itinerix_admin
     *   - itinerix_asesor     → itinerix_asesor (ya correcto, pero sin las caps nuevas)
     * 
     * Ejecutar una sola vez desde admin: Settings > Itinerix > Migrar roles
     */
    public static function migrate_old_roles() {
        $mapa = [
            'admin_agencia'        => 'itinerix_admin',
            'asesor_agencia'       => 'itinerix_asesor',
            'agencia_asesor'       => 'itinerix_asesor',
            'itinerix_admin_agencia' => 'itinerix_admin',
        ];

        $migrados = 0;

        foreach ($mapa as $rol_viejo => $rol_nuevo) {
            $usuarios = get_users(['role' => $rol_viejo]);
            foreach ($usuarios as $user) {
                $user->set_role($rol_nuevo);
                $migrados++;
                error_log("[Itinerix] Usuario {$user->ID} migrado de '$rol_viejo' a '$rol_nuevo'");
            }
        }

        // Para itinerix_asesor ya existente: refrescar capacidades
        $asesores = get_users(['role' => 'itinerix_asesor']);
        foreach ($asesores as $user) {
            // Forzar re-aplicación de capacidades
            $user->set_role('itinerix_asesor');
        }

        return $migrados;
    }

    /**
     * Verificar si un usuario de WordPress tiene un rol itinerix
     */
    public static function usuario_tiene_rol_itinerix($user_id = null) {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        $user = get_userdata($user_id);
        if (!$user) return false;

        $roles_itinerix = ['itinerix_admin', 'itinerix_asesor', 'itinerix_freelancer'];
        return !empty(array_intersect($roles_itinerix, $user->roles));
    }

    /**
     * Asignar rol de WordPress al crear usuario desde el cotizador
     * 
     * @param int    $user_id   ID del usuario WordPress
     * @param string $rol_bd    Valor de la columna `rol` en itinerix_usuarios_agencia: 'admin' | 'asesor'
     */
    public static function asignar_rol_wordpress($user_id, $rol_bd) {
        $mapa = [
            'admin'      => 'itinerix_admin',
            'asesor'     => 'itinerix_asesor',
            'freelancer' => 'itinerix_freelancer',
        ];

        $rol_wp = $mapa[$rol_bd] ?? 'itinerix_asesor';
        $user = new WP_User($user_id);
        $user->set_role($rol_wp);
    }

    /**
     * Sincronizar rol BD → rol WordPress cuando se cambia el rol en la agencia
     * Llamar desde Itinerix_Usuarios_Agencia::actualizar_usuario() al cambiar el rol
     */
    public static function sincronizar_rol($user_id, $nuevo_rol_bd) {
        self::asignar_rol_wordpress($user_id, $nuevo_rol_bd);
    }
}
