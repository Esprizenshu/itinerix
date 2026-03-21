<?php
/**
 * Clase para la API REST del cotizador
 * Endpoints: /wp-json/itinerix/v1/
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Itinerix_Api {

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'registrar_endpoints' ] );
    }

    /**
     * Registrar todos los endpoints REST
     */
    public function registrar_endpoints() {

        // POST /wp-json/itinerix/v1/cotizaciones
        // Guardar una cotización y descontar saldo
        register_rest_route( 'itinerix/v1', '/cotizaciones', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'guardar_cotizacion' ],
            'permission_callback' => [ $this, 'verificar_permiso_cotizar' ],
            'args'                => [
                'codigo_cotizacion' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'datos_completos' => [
                    'required' => true,
                ],
            ],
        ] );

        // GET /wp-json/itinerix/v1/cotizaciones
        // Obtener cotizaciones del usuario actual
        register_rest_route( 'itinerix/v1', '/cotizaciones', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'obtener_cotizaciones' ],
            'permission_callback' => [ $this, 'verificar_permiso_cotizar' ],
        ] );

        // GET /wp-json/itinerix/v1/saldo
        // Obtener saldo actual de la agencia
        register_rest_route( 'itinerix/v1', '/saldo', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'obtener_saldo' ],
            'permission_callback' => [ $this, 'verificar_permiso_cotizar' ],
        ] );

        // GET /wp-json/itinerix/v1/branding
        // Obtener configuración de branding de la agencia
        register_rest_route( 'itinerix/v1', '/branding', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'obtener_branding' ],
            'permission_callback' => [ $this, 'verificar_permiso_cotizar' ],
        ] );
    }

    /**
     * Verificar que el usuario puede generar cotizaciones
     */
    public function verificar_permiso_cotizar() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'no_autenticado',
                'Debes iniciar sesión para usar esta función.',
                [ 'status' => 401 ]
            );
        }

        $user_id = get_current_user_id();

        if ( ! Itinerix_Auth::puede_acceder_dashboard( $user_id ) ) {
            return new WP_Error(
                'sin_permisos',
                'No tienes permisos para generar cotizaciones.',
                [ 'status' => 403 ]
            );
        }

        return true;
    }

    /**
     * POST /cotizaciones — guardar cotización y descontar saldo
     */
    public function guardar_cotizacion( WP_REST_Request $request ) {
        $user_id    = get_current_user_id();
        $agencia_id = Itinerix_Saldo::get_agencia_usuario( $user_id );

        // Freelancers sin agencia también pueden cotizar (se maneja diferente)
        if ( ! $agencia_id && ! Itinerix_Auth::es_freelancer( $user_id ) ) {
            return new WP_Error(
                'sin_agencia',
                'No tienes una agencia asociada.',
                [ 'status' => 400 ]
            );
        }

        // Verificar saldo solo si tiene agencia
        if ( $agencia_id && ! Itinerix_Saldo::tiene_saldo( $agencia_id ) ) {
            return new WP_Error(
                'saldo_insuficiente',
                'Tu agencia no tiene saldo suficiente para generar cotizaciones.',
                [ 'status' => 402 ]
            );
        }

        $codigo          = $request->get_param( 'codigo_cotizacion' );
        $datos_completos = $request->get_param( 'datos_completos' );

        // Asegurar que datos_completos sea array
        if ( is_string( $datos_completos ) ) {
            $datos_completos = json_decode( $datos_completos, true );
        }

        // Descontar saldo y guardar cotización
        if ( $agencia_id ) {
            $resultado = Itinerix_Saldo::descontar_saldo(
                $agencia_id,
                $user_id,
                $codigo,
                $datos_completos
            );

            if ( ! $resultado['success'] ) {
                return new WP_Error(
                    'error_saldo',
                    $resultado['message'],
                    [ 'status' => 500 ]
                );
            }
        }

        return rest_ensure_response( [
            'success'           => true,
            'codigo_cotizacion' => $codigo,
            'message'           => 'Cotización guardada correctamente.',
        ] );
    }

    /**
     * GET /cotizaciones — obtener cotizaciones del usuario
     */
    public function obtener_cotizaciones( WP_REST_Request $request ) {
        global $wpdb;

        $user_id    = get_current_user_id();
        $agencia_id = Itinerix_Saldo::get_agencia_usuario( $user_id );
        $table      = $wpdb->prefix . 'itinerix_cotizaciones';

        $limite = intval( $request->get_param( 'limite' ) ?? 20 );
        $limite = min( $limite, 100 ); // máximo 100

        $cotizaciones = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, codigo_cotizacion, monto_cobrado, fecha_generacion
             FROM $table
             WHERE agencia_id = %d AND usuario_id = %d
             ORDER BY fecha_generacion DESC
             LIMIT %d",
            $agencia_id,
            $user_id,
            $limite
        ) );

        return rest_ensure_response( [
            'success'      => true,
            'cotizaciones' => $cotizaciones,
            'total'        => count( $cotizaciones ),
        ] );
    }

    /**
     * GET /saldo — obtener saldo actual
     */
    public function obtener_saldo() {
        $user_id    = get_current_user_id();
        $agencia_id = Itinerix_Saldo::get_agencia_usuario( $user_id );

        if ( ! $agencia_id ) {
            return rest_ensure_response( [ 'saldo' => 0, 'moneda' => 'COP' ] );
        }

        global $wpdb;
        $agencia = $wpdb->get_row( $wpdb->prepare(
            "SELECT saldo_actual, moneda FROM {$wpdb->prefix}itinerix_agencias WHERE id = %d",
            $agencia_id
        ) );

        return rest_ensure_response( [
            'success'          => true,
            'saldo'            => floatval( $agencia->saldo_actual ),
            'moneda'           => $agencia->moneda,
            'saldo_formateado' => Itinerix_Saldo::formatear_monto( $agencia->saldo_actual, $agencia->moneda ),
            'precio_cotizacion'=> Itinerix_Saldo::get_precio_cotizacion( $agencia_id ),
            'tiene_saldo'      => Itinerix_Saldo::tiene_saldo( $agencia_id ),
        ] );
    }

    /**
     * GET /branding — obtener branding de la agencia para el cotizador
     */
    public function obtener_branding() {
        $user_id = get_current_user_id();
        $agencia = Itinerix_Auth::get_agencia_actual( $user_id );

        if ( ! $agencia ) {
            return rest_ensure_response( self::branding_por_defecto() );
        }

        return rest_ensure_response( [
            'success'          => true,
            'nombre'           => $agencia->nombre,
            'logo_url'         => $agencia->logo_url ?? '',
            'color_primario'   => $agencia->color_primario ?? '#00b894',
            'color_secundario' => $agencia->color_secundario ?? '#0984e3',
            'color_titulos'    => $agencia->color_titulos ?? '#004d40',
            'color_terminos'   => $agencia->color_terminos ?? '#6c5ce7',
            'color_vigencia'   => $agencia->color_vigencia ?? '#f39c12',
            'telefono'         => $agencia->telefono_agencia ?? '',
            'telefono2'        => $agencia->telefono2 ?? '',
            'email'            => $agencia->email_agencia ?? $agencia->email,
            'sitio_web'        => $agencia->sitio_web ?? '',
            'pie_pagina_es'    => $agencia->pie_pagina_es ?? '',
            'pie_pagina_en'    => $agencia->pie_pagina_en ?? '',
            'pie_pagina_pt'    => $agencia->pie_pagina_pt ?? '',
            'terminos_es'      => $agencia->terminos_legales_es ?? '',
            'terminos_en'      => $agencia->terminos_legales_en ?? '',
            'terminos_pt'      => $agencia->terminos_legales_pt ?? '',
        ] );
    }

    /**
     * Valores por defecto si no hay agencia
     */
    private static function branding_por_defecto() {
        return [
            'success'          => true,
            'nombre'           => get_bloginfo( 'name' ),
            'logo_url'         => '',
            'color_primario'   => '#00b894',
            'color_secundario' => '#0984e3',
            'color_titulos'    => '#004d40',
            'color_terminos'   => '#6c5ce7',
            'color_vigencia'   => '#f39c12',
            'telefono'         => '',
            'telefono2'        => '',
            'email'            => get_bloginfo( 'admin_email' ),
            'sitio_web'        => home_url(),
            'pie_pagina_es'    => '',
            'pie_pagina_en'    => '',
            'pie_pagina_pt'    => '',
            'terminos_es'      => '',
            'terminos_en'      => '',
            'terminos_pt'      => '',
        ];
    }
}
