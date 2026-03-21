<?php
/**
 * Clase para autenticación y control de acceso
 * VERSIÓN CORREGIDA — compatible con el nuevo sistema de roles unificado
 *
 * REGLA CENTRAL:
 *   - Rol de WordPress (user->roles): 'itinerix_admin' | 'itinerix_asesor' | 'itinerix_freelancer'
 *   - Rol interno BD (itinerix_usuarios_agencia.rol): 'admin' | 'asesor'
 *   - Para verificar permisos del cotizador → siempre consultar la BD
 *   - El rol de WordPress solo se usa para redirigir y mostrar/ocultar wp-admin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Itinerix_Auth {

    /**
     * Obtener el rol interno del usuario (columna `rol` en itinerix_usuarios_agencia)
     * Retorna: 'admin' | 'asesor' | '' (si no está en ninguna agencia)
     */
    public static function get_rol_usuario($user_id = null) {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        if (!$user_id) return '';

        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        return (string) $wpdb->get_var($wpdb->prepare(
            "SELECT rol FROM $table WHERE user_id = %d",
            $user_id
        ));
    }

    /**
     * Verificar si el usuario puede acceder al dashboard de agencia
     * Acepta tanto los roles BD ('admin','asesor') como los roles WP nuevos
     */
    public static function puede_acceder_dashboard($user_id = null) {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        if (!$user_id) return false;

        // Super administradores de WordPress siempre tienen acceso
        $user = get_userdata($user_id);
        if ($user && in_array('administrator', (array) $user->roles)) {
            return true;
        }

        // Freelancers también pueden acceder (sin agencia)
        if ($user && in_array('itinerix_freelancer', (array) $user->roles)) {
            return true;
        }

        // Usuarios de agencia: verificar en BD
        $rol = self::get_rol_usuario($user_id);
        return in_array($rol, ['admin', 'asesor'], true);
    }

    /**
     * ¿Es administrador de agencia?
     */
    public static function es_admin_agencia($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        return self::get_rol_usuario($user_id) === 'admin';
    }

    /**
     * ¿Es asesor de agencia?
     */
    public static function es_asesor_agencia($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        return self::get_rol_usuario($user_id) === 'asesor';
    }

    /**
     * ¿Es freelancer?
     */
    public static function es_freelancer($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        $user = get_userdata($user_id);
        if (!$user) return false;
        return in_array('itinerix_freelancer', (array) $user->roles);
    }

    /**
     * Verificar si un usuario pertenece a una agencia específica
     */
    public static function usuario_pertenece_agencia($user_id, $agencia_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND agencia_id = %d",
            $user_id,
            $agencia_id
        ));
    }

    /**
     * Redirigir si no tiene permisos — usar en todas las vistas protegidas
     */
    public static function asegurar_acceso_agencia() {
        if (!is_user_logged_in()) {
            wp_redirect(wp_login_url(get_permalink()));
            exit;
        }

        $user_id = get_current_user_id();
        $user    = wp_get_current_user();

        // Admins de WordPress: acceso total
        if (in_array('administrator', (array) $user->roles)) {
            return true;
        }

        if (!self::puede_acceder_dashboard($user_id)) {
            // Mostrar mensaje útil en lugar de pantalla en blanco
            $rol_actual = self::get_rol_usuario($user_id);
            $rol_wp     = implode(', ', (array) $user->roles);
            wp_die(
                sprintf(
                    '<h2>Sin acceso</h2><p>No tienes permisos para esta página.</p>'
                    . '<p><small>Rol BD: <code>%s</code> | Rol WP: <code>%s</code></small></p>'
                    . '<p><a href="%s">← Volver</a></p>',
                    esc_html($rol_actual ?: 'sin asignar'),
                    esc_html($rol_wp ?: 'ninguno'),
                    esc_url(home_url())
                ),
                'Sin acceso — Itinerix',
                ['response' => 403]
            );
        }

        return true;
    }

    /**
     * Obtener todos los datos de la agencia asociada al usuario actual
     */
    public static function get_agencia_actual($user_id = null) {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        if (!$user_id) return null;

        global $wpdb;
        $table_usuarios = $wpdb->prefix . 'itinerix_usuarios_agencia';
        $table_agencias = $wpdb->prefix . 'itinerix_agencias';

        return $wpdb->get_row($wpdb->prepare(
            "SELECT a.*
             FROM $table_agencias a
             INNER JOIN $table_usuarios u ON a.id = u.agencia_id
             WHERE u.user_id = %d
             LIMIT 1",
            $user_id
        ));
    }

    /**
     * Obtener el código de idioma preferido del usuario
     */
    public static function get_idioma_usuario($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();

        global $wpdb;
        $table_usuarios = $wpdb->prefix . 'itinerix_usuarios_agencia';
        $table_idiomas  = $wpdb->prefix . 'itinerix_idiomas';

        $idioma_id = $wpdb->get_var($wpdb->prepare(
            "SELECT idioma_preferido_id FROM $table_usuarios WHERE user_id = %d",
            $user_id
        ));

        if (!$idioma_id) return 'es';

        $codigo = $wpdb->get_var($wpdb->prepare(
            "SELECT codigo FROM $table_idiomas WHERE id = %d",
            $idioma_id
        ));

        return $codigo ?: 'es';
    }

    /**
     * Registrar último acceso del usuario
     * Llamar en wp_login o template_redirect después de autenticar
     */
    public static function registrar_acceso($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        if (!$user_id) return;

        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        $wpdb->update(
            $table,
            ['ultimo_acceso' => current_time('mysql')],
            ['user_id' => $user_id],
            ['%s'],
            ['%d']
        );
    }

    /**
     * Obtener usuarios de una agencia
     */
    public static function get_usuarios_agencia($agencia_id, $solo_activos = false) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        $sql = $wpdb->prepare(
            "SELECT ua.*, u.user_email, u.display_name
             FROM $table ua
             INNER JOIN {$wpdb->users} u ON ua.user_id = u.ID
             WHERE ua.agencia_id = %d",
            $agencia_id
        );

        if ($solo_activos) {
            $sql .= " AND ua.activo = 1";
        }

        $sql .= " ORDER BY ua.rol, u.display_name";

        return $wpdb->get_results($sql);
    }
}
