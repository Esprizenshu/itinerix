-- ============================================================
-- Itinerix — Schema completo
-- Basado en BD real u130424059_Pwnj3 analizada el 2026-03-20
-- ============================================================
-- Uso: referencia y para instalaciones desde cero.
-- En el plugin, las tablas se crean via class-database.php (dbDelta).
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ============================================================
-- IDIOMAS
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_idiomas` (
  `id`          INT(11)     NOT NULL AUTO_INCREMENT,
  `codigo`      VARCHAR(5)  NOT NULL,
  `nombre`      VARCHAR(50) NOT NULL,
  `activo`      TINYINT(1)  NOT NULL DEFAULT 1,
  `por_defecto` TINYINT(1)  NOT NULL DEFAULT 0,
  `orden`       INT(11)     NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `wp_itinerix_idiomas` (`codigo`, `nombre`, `por_defecto`, `orden`) VALUES
  ('es', 'Español',   1, 1),
  ('en', 'English',   0, 2),
  ('pt', 'Português', 0, 3);

-- ============================================================
-- TRADUCCIONES
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_traducciones` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `clave`       VARCHAR(100) NOT NULL,
  `idioma_id`   INT(11)      NOT NULL,
  `valor`       TEXT         NOT NULL,
  `actualizado` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_clave_idioma` (`clave`, `idioma_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- AGENCIAS
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_agencias` (
  `id`                    INT(11)       NOT NULL AUTO_INCREMENT,
  `nombre`                VARCHAR(200)  NOT NULL,
  `email`                 VARCHAR(100)  NOT NULL,
  `telefono`              VARCHAR(50)   DEFAULT NULL,

  -- Saldo y precios
  `saldo_actual`          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `moneda`                VARCHAR(10)   NOT NULL DEFAULT 'COP',
  `precio_especial`       DECIMAL(10,2) DEFAULT NULL,
  `usar_precio_especial`  TINYINT(1)    NOT NULL DEFAULT 0,

  -- Branding (columnas individuales — más eficiente que solo JSON)
  `branding_config`       LONGTEXT      DEFAULT NULL COMMENT 'JSON legacy, mantener compatibilidad',
  `logo_url`              VARCHAR(500)  DEFAULT NULL,
  `color_primario`        VARCHAR(7)    NOT NULL DEFAULT '#00b894',
  `color_secundario`      VARCHAR(7)    NOT NULL DEFAULT '#0984e3',
  `color_titulos`         VARCHAR(7)    NOT NULL DEFAULT '#004d40',
  `color_terminos`        VARCHAR(7)    NOT NULL DEFAULT '#6c5ce7',
  `color_vigencia`        VARCHAR(7)    NOT NULL DEFAULT '#f39c12',

  -- Contacto
  `telefono_agencia`      VARCHAR(50)   DEFAULT NULL,
  `telefono2`             VARCHAR(50)   DEFAULT NULL,
  `email_agencia`         VARCHAR(100)  DEFAULT NULL,
  `direccion`             TEXT          DEFAULT NULL,
  `sitio_web`             VARCHAR(255)  DEFAULT NULL,
  `redes_sociales`        TEXT          DEFAULT NULL COMMENT 'JSON: {facebook, instagram, ...}',

  -- Textos multilingüe editables por la agencia
  `pie_pagina`            TEXT          DEFAULT NULL,
  `pie_pagina_es`         TEXT          DEFAULT NULL,
  `pie_pagina_en`         TEXT          DEFAULT NULL,
  `pie_pagina_pt`         TEXT          DEFAULT NULL,

  -- Términos legales — solo editables por super admin
  `terminos_legales`      LONGTEXT      DEFAULT NULL,
  `terminos_legales_es`   LONGTEXT      DEFAULT NULL,
  `terminos_legales_en`   LONGTEXT      DEFAULT NULL,
  `terminos_legales_pt`   LONGTEXT      DEFAULT NULL,

  -- Config
  `idioma_preferido_id`   INT(11)       NOT NULL DEFAULT 1,
  `activo`                TINYINT(1)    NOT NULL DEFAULT 1,
  `ediciones_autorizadas` INT(11)       NOT NULL DEFAULT 0,
  `fecha_registro`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (`id`),
  KEY `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- USUARIOS POR AGENCIA
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_usuarios_agencia` (
  `user_id`             BIGINT(20) UNSIGNED NOT NULL,
  `agencia_id`          INT(11)             NOT NULL,
  `rol`                 VARCHAR(50)         NOT NULL COMMENT 'admin | asesor',
  `telefono`            VARCHAR(50)         DEFAULT NULL,
  `cargo`               VARCHAR(100)        DEFAULT NULL,
  `idioma_preferido_id` INT(11)             NOT NULL DEFAULT 1,
  `activo`              TINYINT(1)          NOT NULL DEFAULT 1,
  `ultimo_acceso`       DATETIME            DEFAULT NULL,
  `creado_por`          INT(11)             DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  KEY `idx_agencia_id` (`agencia_id`),
  KEY `idx_rol` (`rol`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TRANSACCIONES (recargas y débitos)
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_transacciones` (
  `id`              INT(11)       NOT NULL AUTO_INCREMENT,
  `agencia_id`      INT(11)       NOT NULL,
  `tipo`            ENUM('recarga','debito') NOT NULL,
  `monto`           DECIMAL(10,2) NOT NULL,
  `descripcion`     TEXT          DEFAULT NULL,
  `fecha`           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `comprobante_url` TEXT          DEFAULT NULL,
  `verificado`      TINYINT(1)    NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_agencia_id` (`agencia_id`),
  KEY `idx_fecha` (`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- COTIZACIONES GENERADAS
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_cotizaciones` (
  `id`                INT(11)             NOT NULL AUTO_INCREMENT,
  `agencia_id`        INT(11)             NOT NULL,
  `usuario_id`        BIGINT(20) UNSIGNED NOT NULL,
  `codigo_cotizacion` VARCHAR(50)         NOT NULL,
  `datos_completos`   LONGTEXT            DEFAULT NULL COMMENT 'JSON con todos los datos',
  `monto_cobrado`     DECIMAL(10,2)       NOT NULL DEFAULT 500.00,
  `fecha_generacion`  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_agencia_id` (`agencia_id`),
  KEY `idx_usuario_id` (`usuario_id`),
  KEY `idx_fecha` (`fecha_generacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SOLICITUDES DE RECARGA (enviadas por la agencia)
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_solicitudes_recarga` (
  `id`                INT(11)             NOT NULL AUTO_INCREMENT,
  `agencia_id`        INT(11)             NOT NULL,
  `usuario_id`        BIGINT(20) UNSIGNED NOT NULL,
  `monto`             DECIMAL(10,2)       NOT NULL,
  `metodo_pago`       VARCHAR(50)         NOT NULL,
  `comprobante_url`   TEXT                DEFAULT NULL,
  `notas`             TEXT                DEFAULT NULL,
  `estado`            ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
  `fecha_solicitud`   DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_resolucion`  DATETIME            DEFAULT NULL,
  `admin_notas`       TEXT                DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_agencia_id` (`agencia_id`),
  KEY `idx_estado` (`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- EDICIONES DE TÉRMINOS LEGALES (auditoría)
-- ============================================================
CREATE TABLE IF NOT EXISTS `wp_itinerix_ediciones_terminos` (
  `id`                INT(11)             NOT NULL AUTO_INCREMENT,
  `agencia_id`        INT(11)             NOT NULL,
  `usuario_id`        BIGINT(20) UNSIGNED NOT NULL,
  `fecha_edicion`     DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `version`           INT(11)             NOT NULL,
  `contenido_anterior` LONGTEXT           DEFAULT NULL,
  `contenido_nuevo`   LONGTEXT            DEFAULT NULL,
  `ip_address`        VARCHAR(45)         DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_agencia_id` (`agencia_id`),
  KEY `idx_fecha` (`fecha_edicion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
