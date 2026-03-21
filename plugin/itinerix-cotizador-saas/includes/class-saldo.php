<?php
/**
 * Clase para gestionar saldos y créditos por agencia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Itinerix_Saldo {

    /**
     * Obtener el precio por cotización para una agencia
     * Prioridad: precio especial de la agencia > precio global de su moneda
     */
    public static function get_precio_cotizacion( $agencia_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_agencias';

        $agencia = $wpdb->get_row( $wpdb->prepare(
            "SELECT moneda, precio_especial, usar_precio_especial FROM $table WHERE id = %d",
            $agencia_id
        ) );

        if ( $agencia && $agencia->usar_precio_especial && $agencia->precio_especial !== null ) {
            return floatval( $agencia->precio_especial );
        }

        $precios_globales = get_option( 'itinerix_precios_monedas', [
            'COP' => 500,
            'USD' => 0.12,
            'EUR' => 0.11,
            'BRL' => 0.70,
        ] );

        $moneda = $agencia ? $agencia->moneda : 'COP';

        return isset( $precios_globales[ $moneda ] )
            ? floatval( $precios_globales[ $moneda ] )
            : floatval( $precios_globales['COP'] );
    }

    /**
     * Verificar si una agencia tiene saldo suficiente
     */
    public static function tiene_saldo( $agencia_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_agencias';

        $saldo = $wpdb->get_var( $wpdb->prepare(
            "SELECT saldo_actual FROM $table WHERE id = %d",
            $agencia_id
        ) );

        return floatval( $saldo ) >= self::get_precio_cotizacion( $agencia_id );
    }

    /**
     * Descontar saldo al generar una cotización
     * Usa transacción SQL para garantizar consistencia
     */
    public static function descontar_saldo( $agencia_id, $usuario_id, $codigo_cotizacion, $datos_cotizacion = [] ) {
        global $wpdb;

        $table_agencias      = $wpdb->prefix . 'itinerix_agencias';
        $table_transacciones = $wpdb->prefix . 'itinerix_transacciones';
        $table_cotizaciones  = $wpdb->prefix . 'itinerix_cotizaciones';

        $precio = self::get_precio_cotizacion( $agencia_id );

        $wpdb->query( 'START TRANSACTION' );

        try {
            // Descontar saldo
            $resultado = $wpdb->query( $wpdb->prepare(
                "UPDATE $table_agencias SET saldo_actual = saldo_actual - %f WHERE id = %d AND saldo_actual >= %f",
                $precio,
                $agencia_id,
                $precio
            ) );

            if ( $resultado === 0 ) {
                throw new Exception( 'Saldo insuficiente' );
            }

            // Registrar débito
            $wpdb->insert( $table_transacciones, [
                'agencia_id'  => $agencia_id,
                'tipo'        => 'debito',
                'monto'       => $precio,
                'descripcion' => 'Cotización #' . $codigo_cotizacion,
                'verificado'  => 1,
            ] );

            // Guardar cotización
            $wpdb->insert( $table_cotizaciones, [
                'agencia_id'        => $agencia_id,
                'usuario_id'        => $usuario_id,
                'codigo_cotizacion' => $codigo_cotizacion,
                'datos_completos'   => wp_json_encode( $datos_cotizacion ),
                'monto_cobrado'     => $precio,
            ] );

            $wpdb->query( 'COMMIT' );
            return [ 'success' => true, 'monto' => $precio ];

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );
            return [ 'success' => false, 'message' => $e->getMessage() ];
        }
    }

    /**
     * Obtener el agencia_id de un usuario
     */
    public static function get_agencia_usuario( $usuario_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_usuarios_agencia';

        return $wpdb->get_var( $wpdb->prepare(
            "SELECT agencia_id FROM $table WHERE user_id = %d",
            $usuario_id
        ) );
    }

    /**
     * Actualizar precios globales por moneda
     */
    public static function actualizar_precios_globales( $nuevos_precios, $aplicar_a_todas = false ) {
        update_option( 'itinerix_precios_monedas', $nuevos_precios );

        if ( $aplicar_a_todas ) {
            global $wpdb;
            $wpdb->query(
                "UPDATE {$wpdb->prefix}itinerix_agencias SET precio_especial = NULL, usar_precio_especial = 0"
            );
        }

        return true;
    }

    /**
     * Formatear monto con símbolo de moneda
     */
    public static function formatear_monto( $monto, $moneda = 'COP' ) {
        $simbolos = [
            'COP' => '$',
            'USD' => 'US$',
            'EUR' => '€',
            'BRL' => 'R$',
        ];

        $simbolo   = $simbolos[ $moneda ] ?? '$';
        $decimales = in_array( $moneda, [ 'COP', 'BRL' ], true ) ? 0 : 2;

        return $simbolo . ' ' . number_format( $monto, $decimales, ',', '.' );
    }
}
