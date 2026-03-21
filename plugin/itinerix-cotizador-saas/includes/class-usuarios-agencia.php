<?php
/**
 * Clase para gestión de usuarios por agencia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Itinerix_Usuarios_Agencia {

    /**
     * Obtener todos los usuarios de una agencia
     */
    public static function get_usuarios_agencia( $agencia_id, $incluir_inactivos = true ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        $sql = $wpdb->prepare(
            "SELECT ua.*, u.user_email, u.display_name, u.user_registered
             FROM $table ua
             INNER JOIN {$wpdb->users} u ON ua.user_id = u.ID
             WHERE ua.agencia_id = %d",
            $agencia_id
        );

        if ( ! $incluir_inactivos ) {
            $sql .= ' AND ua.activo = 1';
        }

        $sql .= ' ORDER BY ua.rol, u.display_name';

        return $wpdb->get_results( $sql );
    }

    /**
     * Obtener un usuario específico de una agencia
     */
    public static function get_usuario( $user_id, $agencia_id = null ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        $sql = $wpdb->prepare(
            "SELECT ua.*, u.user_email, u.display_name, u.user_registered,
                    um_fn.meta_value AS first_name, um_ln.meta_value AS last_name
             FROM $table ua
             INNER JOIN {$wpdb->users} u ON ua.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} um_fn ON um_fn.user_id = u.ID AND um_fn.meta_key = 'first_name'
             LEFT JOIN {$wpdb->usermeta} um_ln ON um_ln.user_id = u.ID AND um_ln.meta_key = 'last_name'
             WHERE ua.user_id = %d",
            $user_id
        );

        if ( $agencia_id ) {
            $sql .= $wpdb->prepare( ' AND ua.agencia_id = %d', $agencia_id );
        }

        return $wpdb->get_row( $sql );
    }

    /**
     * Crear nuevo usuario y asignarlo a una agencia
     */
    public static function crear_usuario( $agencia_id, $datos ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        // Validar email único
        if ( email_exists( $datos['user_email'] ) ) {
            return [ 'success' => false, 'message' => 'El email ya está registrado en el sistema' ];
        }

        // Crear usuario en WordPress
        $user_id = wp_insert_user( [
            'user_login'   => sanitize_email( $datos['user_email'] ),
            'user_email'   => sanitize_email( $datos['user_email'] ),
            'user_pass'    => wp_generate_password( 12, true, true ),
            'display_name' => sanitize_text_field( $datos['display_name'] ),
            'first_name'   => sanitize_text_field( $datos['first_name'] ?? '' ),
            'last_name'    => sanitize_text_field( $datos['last_name'] ?? '' ),
            'role'         => 'itinerix_asesor', // rol WP por defecto
        ] );

        if ( is_wp_error( $user_id ) ) {
            return [ 'success' => false, 'message' => $user_id->get_error_message() ];
        }

        // Asignar rol correcto de WordPress
        $rol_bd = sanitize_text_field( $datos['rol'] ?? 'asesor' );
        Itinerix_Roles::asignar_rol_wordpress( $user_id, $rol_bd );

        // Insertar en tabla de agencia
        $wpdb->insert( $table, [
            'user_id'             => $user_id,
            'agencia_id'          => $agencia_id,
            'rol'                 => $rol_bd,
            'telefono'            => sanitize_text_field( $datos['telefono'] ?? '' ),
            'cargo'               => sanitize_text_field( $datos['cargo'] ?? '' ),
            'idioma_preferido_id' => intval( $datos['idioma_preferido_id'] ?? 1 ),
            'activo'              => 1,
            'creado_por'          => get_current_user_id(),
        ] );

        // Enviar email con enlace para establecer contraseña
        self::enviar_credenciales( $user_id, $datos['user_email'] );

        return [
            'success' => true,
            'user_id' => $user_id,
            'message' => 'Usuario creado. Se enviaron las credenciales por email.',
        ];
    }

    /**
     * Actualizar datos de un usuario existente
     */
    public static function actualizar_usuario( $user_id, $agencia_id, $datos ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        // Verificar que pertenezca a la agencia
        $usuario = self::get_usuario( $user_id, $agencia_id );
        if ( ! $usuario ) {
            return [ 'success' => false, 'message' => 'El usuario no pertenece a esta agencia' ];
        }

        // Actualizar datos en WordPress
        $wp_data = [
            'ID'           => $user_id,
            'display_name' => sanitize_text_field( $datos['display_name'] ),
            'first_name'   => sanitize_text_field( $datos['first_name'] ?? '' ),
            'last_name'    => sanitize_text_field( $datos['last_name'] ?? '' ),
        ];

        if ( ! empty( $datos['new_password'] ) ) {
            $wp_data['user_pass'] = $datos['new_password'];
        }

        $resultado = wp_update_user( $wp_data );
        if ( is_wp_error( $resultado ) ) {
            return [ 'success' => false, 'message' => $resultado->get_error_message() ];
        }

        // Sincronizar rol si cambió
        $nuevo_rol = sanitize_text_field( $datos['rol'] ?? $usuario->rol );
        if ( $nuevo_rol !== $usuario->rol ) {
            Itinerix_Roles::sincronizar_rol( $user_id, $nuevo_rol );
        }

        // Actualizar tabla de agencia
        $wpdb->update(
            $table,
            [
                'rol'                 => $nuevo_rol,
                'telefono'            => sanitize_text_field( $datos['telefono'] ?? '' ),
                'cargo'               => sanitize_text_field( $datos['cargo'] ?? '' ),
                'idioma_preferido_id' => intval( $datos['idioma_preferido_id'] ?? $usuario->idioma_preferido_id ),
            ],
            [ 'user_id' => $user_id, 'agencia_id' => $agencia_id ]
        );

        return [ 'success' => true, 'message' => 'Usuario actualizado correctamente' ];
    }

    /**
     * Activar o desactivar un usuario
     */
    public static function set_activo( $user_id, $agencia_id, $activo ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        return $wpdb->update(
            $table,
            [ 'activo' => $activo ? 1 : 0 ],
            [ 'user_id' => $user_id, 'agencia_id' => $agencia_id ]
        );
    }

    /**
     * Enviar email con enlace para establecer contraseña
     */
    private static function enviar_credenciales( $user_id, $email ) {
        $user      = get_userdata( $user_id );
        $reset_key = get_password_reset_key( $user );

        if ( is_wp_error( $reset_key ) ) {
            return false;
        }

        $reset_link = network_site_url(
            "wp-login.php?action=rp&key={$reset_key}&login=" . rawurlencode( $user->user_login ),
            'login'
        );

        $asunto  = 'Bienvenido al sistema de cotizaciones — Itinerix';
        $mensaje = "
        <html>
        <body style='font-family: Arial, sans-serif; color: #333;'>
            <h2 style='color: #00b894;'>¡Bienvenido a Itinerix!</h2>
            <p>Se ha creado una cuenta para ti en el sistema de cotizaciones.</p>
            <p><strong>Usuario:</strong> {$email}</p>
            <p>Establece tu contraseña haciendo clic aquí:</p>
            <p style='text-align: center; margin: 30px 0;'>
                <a href='{$reset_link}'
                   style='background: #00b894; color: white; padding: 12px 28px;
                          text-decoration: none; border-radius: 6px; font-weight: bold;'>
                    Establecer contraseña
                </a>
            </p>
            <p style='font-size: 12px; color: #999;'>Este enlace expira en 24 horas.</p>
        </body>
        </html>";

        wp_mail( $email, $asunto, $mensaje, [ 'Content-Type: text/html; charset=UTF-8' ] );

        return true;
    }
}
