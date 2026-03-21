<?php
/**
 * Clase para gestión de base de datos
 * VERSIÓN CORREGIDA — sincronizada con BD real u130424059_Pwnj3
 * 
 * Cambios respecto a la versión anterior:
 * - Tabla wp_itinerix_agencias: añadidas todas las columnas que ya existen en BD
 *   (color_primario, color_secundario, color_titulos, color_terminos, color_vigencia,
 *    logo_url, telefono_agencia, telefono2, email_agencia, direccion, sitio_web,
 *    redes_sociales, pie_pagina, pie_pagina_es/en/pt, terminos_legales_es/en/pt,
 *    terminos_legales, precio_especial, usar_precio_especial, ediciones_autorizadas)
 * - Tabla wp_itinerix_usuarios_agencia: añadidas columnas telefono, cargo, activo,
 *   ultimo_acceso, creado_por (que ya existen en BD pero faltaban en CREATE TABLE)
 * - Tabla wp_itinerix_solicitudes_recarga: ya existe en BD, declarada correctamente
 * - wp_tinerix_* (tablas duplicadas sin la 'i'): NO se crean — son basura a eliminar
 */

if (!defined('ABSPATH')) {
    exit;
}

class Itinerix_Database {

    public static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $prefix = $wpdb->prefix;

        // ------------------------------------------------------------------
        // IDIOMAS
        // ------------------------------------------------------------------
        $sql_idiomas = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_idiomas (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            codigo      VARCHAR(5)  NOT NULL,
            nombre      VARCHAR(50) NOT NULL,
            activo      TINYINT(1)  NOT NULL DEFAULT 1,
            por_defecto TINYINT(1)  NOT NULL DEFAULT 0,
            orden       INT         NOT NULL DEFAULT 0,
            UNIQUE KEY codigo (codigo)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // TRADUCCIONES
        // ------------------------------------------------------------------
        $sql_traducciones = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_traducciones (
            id        INT AUTO_INCREMENT PRIMARY KEY,
            clave     VARCHAR(100) NOT NULL,
            idioma_id INT          NOT NULL,
            valor     TEXT         NOT NULL,
            actualizado DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_clave_idioma (clave, idioma_id)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // AGENCIAS — columnas completas según BD real
        // ------------------------------------------------------------------
        $sql_agencias = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_agencias (
            id                    INT AUTO_INCREMENT PRIMARY KEY,
            nombre                VARCHAR(200) NOT NULL,
            email                 VARCHAR(100) NOT NULL,
            telefono              VARCHAR(50)  DEFAULT NULL,
            saldo_actual          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            moneda                VARCHAR(10)  NOT NULL DEFAULT 'COP',
            precio_especial       DECIMAL(10,2) DEFAULT NULL,
            usar_precio_especial  TINYINT(1)   NOT NULL DEFAULT 0,

            -- Branding básico (JSON legacy, se mantiene por compatibilidad)
            branding_config       LONGTEXT     DEFAULT NULL,

            -- Branding explícito (columnas individuales para queries eficientes)
            logo_url              VARCHAR(500) DEFAULT NULL,
            color_primario        VARCHAR(7)   NOT NULL DEFAULT '#00b894',
            color_secundario      VARCHAR(7)   NOT NULL DEFAULT '#0984e3',
            color_titulos         VARCHAR(7)   NOT NULL DEFAULT '#004d40',
            color_terminos        VARCHAR(7)   NOT NULL DEFAULT '#6c5ce7',
            color_vigencia        VARCHAR(7)   NOT NULL DEFAULT '#f39c12',

            -- Contacto
            telefono_agencia      VARCHAR(50)  DEFAULT NULL,
            telefono2             VARCHAR(50)  DEFAULT NULL,
            email_agencia         VARCHAR(100) DEFAULT NULL,
            direccion             TEXT         DEFAULT NULL,
            sitio_web             VARCHAR(255) DEFAULT NULL,
            redes_sociales        TEXT         DEFAULT NULL,

            -- Textos multilingüe (pie de página editable por la agencia)
            pie_pagina            TEXT         DEFAULT NULL,
            pie_pagina_es         TEXT         DEFAULT NULL,
            pie_pagina_en         TEXT         DEFAULT NULL,
            pie_pagina_pt         TEXT         DEFAULT NULL,

            -- Términos legales (solo editables por super admin)
            terminos_legales      LONGTEXT     DEFAULT NULL,
            terminos_legales_es   LONGTEXT     DEFAULT NULL,
            terminos_legales_en   LONGTEXT     DEFAULT NULL,
            terminos_legales_pt   LONGTEXT     DEFAULT NULL,

            -- Config general
            idioma_preferido_id   INT          NOT NULL DEFAULT 1,
            activo                TINYINT(1)   NOT NULL DEFAULT 1,
            ediciones_autorizadas INT          NOT NULL DEFAULT 0,
            fecha_registro        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

            INDEX idx_activo (activo)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // USUARIOS POR AGENCIA — columnas completas según BD real
        // ------------------------------------------------------------------
        $sql_usuarios = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_usuarios_agencia (
            user_id             BIGINT UNSIGNED NOT NULL,
            agencia_id          INT             NOT NULL,
            rol                 VARCHAR(50)     NOT NULL,
            telefono            VARCHAR(50)     DEFAULT NULL,
            cargo               VARCHAR(100)    DEFAULT NULL,
            idioma_preferido_id INT             NOT NULL DEFAULT 1,
            activo              TINYINT(1)      NOT NULL DEFAULT 1,
            ultimo_acceso       DATETIME        DEFAULT NULL,
            creado_por          INT             DEFAULT NULL,
            PRIMARY KEY (user_id),
            INDEX idx_agencia_id (agencia_id),
            INDEX idx_rol (rol)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // TRANSACCIONES
        // ------------------------------------------------------------------
        $sql_transacciones = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_transacciones (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id      INT             NOT NULL,
            tipo            ENUM('recarga','debito') NOT NULL,
            monto           DECIMAL(10,2)   NOT NULL,
            descripcion     TEXT            DEFAULT NULL,
            fecha           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            comprobante_url TEXT            DEFAULT NULL,
            verificado      TINYINT(1)      NOT NULL DEFAULT 0,
            INDEX idx_agencia_id (agencia_id),
            INDEX idx_fecha (fecha)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // COTIZACIONES
        // ------------------------------------------------------------------
        $sql_cotizaciones = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_cotizaciones (
            id                  INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id          INT             NOT NULL,
            usuario_id          BIGINT UNSIGNED NOT NULL,
            codigo_cotizacion   VARCHAR(50)     NOT NULL,
            datos_completos     LONGTEXT        DEFAULT NULL,
            monto_cobrado       DECIMAL(10,2)   NOT NULL DEFAULT 500.00,
            fecha_generacion    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_agencia_id (agencia_id),
            INDEX idx_usuario_id (usuario_id),
            INDEX idx_fecha (fecha_generacion)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // SOLICITUDES DE RECARGA (ya existe en BD, declarada aquí para reinstalaciones)
        // ------------------------------------------------------------------
        $sql_solicitudes = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_solicitudes_recarga (
            id                  INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id          INT             NOT NULL,
            usuario_id          BIGINT UNSIGNED NOT NULL,
            monto               DECIMAL(10,2)   NOT NULL,
            metodo_pago         VARCHAR(50)     NOT NULL,
            comprobante_url     TEXT            DEFAULT NULL,
            notas               TEXT            DEFAULT NULL,
            estado              ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
            fecha_solicitud     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            fecha_resolucion    DATETIME        DEFAULT NULL,
            admin_notas         TEXT            DEFAULT NULL,
            INDEX idx_agencia_id (agencia_id),
            INDEX idx_estado (estado)
        ) $charset_collate;";

        // ------------------------------------------------------------------
        // EDICIONES DE TÉRMINOS
        // ------------------------------------------------------------------
        $sql_ediciones = "CREATE TABLE IF NOT EXISTS {$prefix}itinerix_ediciones_terminos (
            id                  INT AUTO_INCREMENT PRIMARY KEY,
            agencia_id          INT             NOT NULL,
            usuario_id          BIGINT UNSIGNED NOT NULL,
            fecha_edicion       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            version             INT             NOT NULL,
            contenido_anterior  LONGTEXT        DEFAULT NULL,
            contenido_nuevo     LONGTEXT        DEFAULT NULL,
            ip_address          VARCHAR(45)     DEFAULT NULL,
            INDEX idx_agencia_id (agencia_id),
            INDEX idx_fecha (fecha_edicion)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta($sql_idiomas);
        dbDelta($sql_traducciones);
        dbDelta($sql_agencias);
        dbDelta($sql_usuarios);
        dbDelta($sql_transacciones);
        dbDelta($sql_cotizaciones);
        dbDelta($sql_solicitudes);
        dbDelta($sql_ediciones);

        self::insert_default_data();
        self::migrate_existing_tables();
    }

    /**
     * Insertar datos por defecto (idiomas base)
     * Usa INSERT IGNORE para no duplicar si ya existen
     */
    private static function insert_default_data() {
        global $wpdb;
        $table = $wpdb->prefix . 'itinerix_idiomas';

        $idiomas = [
            ['codigo' => 'es', 'nombre' => 'Español',    'por_defecto' => 1, 'orden' => 1],
            ['codigo' => 'en', 'nombre' => 'English',    'por_defecto' => 0, 'orden' => 2],
            ['codigo' => 'pt', 'nombre' => 'Português',  'por_defecto' => 0, 'orden' => 3],
        ];

        foreach ($idiomas as $idioma) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE codigo = %s",
                $idioma['codigo']
            ));
            if (!$exists) {
                $wpdb->insert($table, $idioma);
            }
        }
    }

    /**
     * Migraciones para tablas existentes
     * Añade columnas nuevas si no existen (para actualizaciones del plugin)
     */
    private static function migrate_existing_tables() {
        global $wpdb;
        $table_agencias = $wpdb->prefix . 'itinerix_agencias';

        // Lista de columnas a añadir si faltan: [columna, definición SQL]
        $columnas_agencias = [
            'precio_especial'       => 'DECIMAL(10,2) DEFAULT NULL',
            'usar_precio_especial'  => 'TINYINT(1) NOT NULL DEFAULT 0',
            'logo_url'              => 'VARCHAR(500) DEFAULT NULL',
            'color_primario'        => "VARCHAR(7) NOT NULL DEFAULT '#00b894'",
            'color_secundario'      => "VARCHAR(7) NOT NULL DEFAULT '#0984e3'",
            'color_titulos'         => "VARCHAR(7) NOT NULL DEFAULT '#004d40'",
            'color_terminos'        => "VARCHAR(7) NOT NULL DEFAULT '#6c5ce7'",
            'color_vigencia'        => "VARCHAR(7) NOT NULL DEFAULT '#f39c12'",
            'telefono_agencia'      => 'VARCHAR(50) DEFAULT NULL',
            'telefono2'             => 'VARCHAR(50) DEFAULT NULL',
            'email_agencia'         => 'VARCHAR(100) DEFAULT NULL',
            'direccion'             => 'TEXT DEFAULT NULL',
            'sitio_web'             => 'VARCHAR(255) DEFAULT NULL',
            'redes_sociales'        => 'TEXT DEFAULT NULL',
            'pie_pagina'            => 'TEXT DEFAULT NULL',
            'pie_pagina_es'         => 'TEXT DEFAULT NULL',
            'pie_pagina_en'         => 'TEXT DEFAULT NULL',
            'pie_pagina_pt'         => 'TEXT DEFAULT NULL',
            'terminos_legales'      => 'LONGTEXT DEFAULT NULL',
            'terminos_legales_es'   => 'LONGTEXT DEFAULT NULL',
            'terminos_legales_en'   => 'LONGTEXT DEFAULT NULL',
            'terminos_legales_pt'   => 'LONGTEXT DEFAULT NULL',
            'ediciones_autorizadas' => 'INT NOT NULL DEFAULT 0',
        ];

        foreach ($columnas_agencias as $columna => $definicion) {
            $existe = $wpdb->get_results(
                "SHOW COLUMNS FROM `$table_agencias` LIKE '$columna'"
            );
            if (empty($existe)) {
                $wpdb->query(
                    "ALTER TABLE `$table_agencias` ADD COLUMN `$columna` $definicion"
                );
            }
        }

        // Columnas adicionales en usuarios_agencia
        $table_usuarios = $wpdb->prefix . 'itinerix_usuarios_agencia';
        $columnas_usuarios = [
            'telefono'    => 'VARCHAR(50) DEFAULT NULL',
            'cargo'       => 'VARCHAR(100) DEFAULT NULL',
            'activo'      => 'TINYINT(1) NOT NULL DEFAULT 1',
            'ultimo_acceso' => 'DATETIME DEFAULT NULL',
            'creado_por'  => 'INT DEFAULT NULL',
        ];

        foreach ($columnas_usuarios as $columna => $definicion) {
            $existe = $wpdb->get_results(
                "SHOW COLUMNS FROM `$table_usuarios` LIKE '$columna'"
            );
            if (empty($existe)) {
                $wpdb->query(
                    "ALTER TABLE `$table_usuarios` ADD COLUMN `$columna` $definicion"
                );
            }
        }
    }

    /**
     * Eliminar las tablas duplicadas wp_tinerix_* (sin la 'i')
     * Llama esto UNA sola vez desde el panel de super admin después de confirmar
     * que no tienen datos importantes.
     * 
     * PRECAUCIÓN: revisa en phpMyAdmin que las tablas wp_tinerix_* estén vacías antes de ejecutar.
     */
    public static function drop_duplicate_tables() {
        global $wpdb;

        $tablas_duplicadas = [
            $wpdb->prefix . 'tinerix_agencias',
            $wpdb->prefix . 'tinerix_cotizaciones',
            $wpdb->prefix . 'tinerix_idiomas',
            $wpdb->prefix . 'tinerix_traducciones',
            $wpdb->prefix . 'tinerix_transacciones',
            $wpdb->prefix . 'tinerix_usuarios_agencia',
        ];

        foreach ($tablas_duplicadas as $tabla) {
            $wpdb->query("DROP TABLE IF EXISTS `$tabla`");
        }

        return true;
    }
}
