<?php
/**
 * Plugin Name:  Itinerix — Cotizador SaaS
 * Plugin URI:   https://itinerix.online
 * Description:  Sistema multi-tenant de cotizaciones para agencias de viajes.
 * Version:      1.0.0
 * Author:       Itinerix SAS
 * Author URI:   https://itinerix.online
 * Text Domain:  itinerix-cotizador
 * Domain Path:  /i18n
 * Requires PHP: 7.4
 */

// Seguridad: bloquear acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// =============================================================
// CONSTANTES
// =============================================================
define( 'ITINERIX_VERSION',    '1.0.0' );
define( 'ITINERIX_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ITINERIX_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ITINERIX_PLUGIN_FILE', __FILE__ );

// =============================================================
// AUTOLOAD DE CLASES
// Carga automáticamente todas las clases de includes/ y admin/
// =============================================================
spl_autoload_register( function ( $class ) {
    // Solo clases con prefijo Itinerix_
    if ( strpos( $class, 'Itinerix_' ) !== 0 ) {
        return;
    }

    // Convertir nombre de clase a nombre de archivo
    // Ej: Itinerix_Database → class-database.php
    $nombre_archivo = 'class-' . strtolower(
        str_replace( [ 'Itinerix_', '_' ], [ '', '-' ], $class )
    ) . '.php';

    // Buscar en includes/
    $ruta_includes = ITINERIX_PLUGIN_DIR . 'includes/' . $nombre_archivo;
    if ( file_exists( $ruta_includes ) ) {
        require_once $ruta_includes;
        return;
    }

    // Buscar en admin/
    $ruta_admin = ITINERIX_PLUGIN_DIR . 'admin/' . $nombre_archivo;
    if ( file_exists( $ruta_admin ) ) {
        require_once $ruta_admin;
        return;
    }

    // Buscar en agencia/
    $ruta_agencia = ITINERIX_PLUGIN_DIR . 'agencia/' . $nombre_archivo;
    if ( file_exists( $ruta_agencia ) ) {
        require_once $ruta_agencia;
        return;
    }
} );

// =============================================================
// ACTIVACIÓN DEL PLUGIN
// Se ejecuta UNA VEZ cuando el admin hace clic en "Activar"
// =============================================================
register_activation_hook( __FILE__, function () {
    // 1. Crear / actualizar tablas en BD
    Itinerix_Database::create_tables();

    // 2. Crear roles de WordPress
    Itinerix_Roles::create_roles();

    // 3. Migrar usuarios con roles viejos (si los hay)
    Itinerix_Roles::migrate_old_roles();

    // 4. Forzar regeneración de reglas de URL
    flush_rewrite_rules();

    // 5. Guardar versión para detectar actualizaciones futuras
    update_option( 'itinerix_version', ITINERIX_VERSION );
} );

// =============================================================
// DESACTIVACIÓN DEL PLUGIN
// NO elimina datos — solo limpia reglas de URL
// =============================================================
register_deactivation_hook( __FILE__, function () {
    flush_rewrite_rules();
} );

// =============================================================
// DESINSTALACIÓN DEL PLUGIN
// Solo se ejecuta cuando el admin hace clic en "Eliminar"
// =============================================================
register_uninstall_hook( __FILE__, 'itinerix_uninstall' );

function itinerix_uninstall() {
    // PRECAUCIÓN: esto borra TODOS los datos.
    // Solo activo si el admin lo confirma explícitamente.
    $borrar_datos = get_option( 'itinerix_borrar_datos_al_desinstalar', false );

    if ( $borrar_datos ) {
        global $wpdb;
        $tablas = [
            $wpdb->prefix . 'itinerix_agencias',
            $wpdb->prefix . 'itinerix_usuarios_agencia',
            $wpdb->prefix . 'itinerix_cotizaciones',
            $wpdb->prefix . 'itinerix_transacciones',
            $wpdb->prefix . 'itinerix_solicitudes_recarga',
            $wpdb->prefix . 'itinerix_ediciones_terminos',
            $wpdb->prefix . 'itinerix_traducciones',
            $wpdb->prefix . 'itinerix_idiomas',
        ];
        foreach ( $tablas as $tabla ) {
            $wpdb->query( "DROP TABLE IF EXISTS `$tabla`" );
        }
        Itinerix_Roles::remove_roles();
        delete_option( 'itinerix_version' );
        delete_option( 'itinerix_precios_monedas' );
        delete_option( 'itinerix_ediciones_gratis_por_defecto' );
    }
}

// =============================================================
// INICIALIZACIÓN
// Se ejecuta en cada carga de WordPress
// =============================================================
add_action( 'plugins_loaded', function () {

    // Verificar si la BD necesita actualización
    $version_guardada = get_option( 'itinerix_version', '0' );
    if ( version_compare( $version_guardada, ITINERIX_VERSION, '<' ) ) {
        Itinerix_Database::create_tables();
        update_option( 'itinerix_version', ITINERIX_VERSION );
    }

    // Cargar panel de super admin (solo en wp-admin)
    if ( is_admin() ) {
        new Itinerix_Admin();
    }

    // Cargar dashboard de agencia (frontend)
    new Itinerix_Agencia_Dashboard();

    // Cargar perfil de asesores
    new Itinerix_Asesor_Profile();

    // Registrar endpoints REST API
    new Itinerix_Api();

    // Registrar acceso del usuario al hacer login
    add_action( 'wp_login', function ( $user_login, $user ) {
        Itinerix_Auth::registrar_acceso( $user->ID );
    }, 10, 2 );

    // Redirigir usuarios con roles itinerix fuera del wp-admin
    add_action( 'admin_init', function () {
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) return;
        if ( ! is_user_logged_in() ) return;

        $user = wp_get_current_user();
        $roles_itinerix = [ 'itinerix_admin', 'itinerix_asesor', 'itinerix_freelancer' ];

        // Si tiene rol itinerix pero NO es administrator de WP → sacarlo del wp-admin
        $tiene_rol_itinerix = ! empty( array_intersect( $roles_itinerix, $user->roles ) );
        $es_admin_wp        = in_array( 'administrator', $user->roles, true );

        if ( $tiene_rol_itinerix && ! $es_admin_wp ) {
            wp_redirect( home_url( '/dashboard-agencia/' ) );
            exit;
        }
    } );

    // Ocultar barra de admin para usuarios itinerix
    add_filter( 'show_admin_bar', function ( $mostrar ) {
        if ( ! is_user_logged_in() ) return $mostrar;
        $user = wp_get_current_user();
        $roles_itinerix = [ 'itinerix_admin', 'itinerix_asesor', 'itinerix_freelancer' ];
        if ( ! empty( array_intersect( $roles_itinerix, $user->roles ) )
            && ! in_array( 'administrator', $user->roles, true ) ) {
            return false;
        }
        return $mostrar;
    } );

} );

// =============================================================
// VERIFICAR ACTUALIZACIÓN AL ACTIVAR (para reinstalaciones)
// =============================================================
add_action( 'upgrader_process_complete', function ( $upgrader, $hook_extra ) {
    if ( isset( $hook_extra['plugins'] ) ) {
        $plugin_file = plugin_basename( ITINERIX_PLUGIN_FILE );
        if ( in_array( $plugin_file, $hook_extra['plugins'], true ) ) {
            Itinerix_Database::create_tables();
            update_option( 'itinerix_version', ITINERIX_VERSION );
        }
    }
}, 10, 2 );
