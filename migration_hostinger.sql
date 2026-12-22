-- ============================================================
-- MIGRACIÓN PARA HOSTINGER — Ejecutar en phpMyAdmin
-- Todas las sentencias usan IF NOT EXISTS / IF EXISTS:
-- son idempotentes (se pueden correr varias veces sin error)
-- ============================================================

-- ── landing_config: columnas de visibilidad de secciones ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_benefits      TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_gallery       TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_antes_despues TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_como_funciona TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_countdown     TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_porque        TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_para_quien    TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_testimonios   TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_faqs          TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS section_order      VARCHAR(500) NULL;

-- ── landing_config: títulos de secciones configurables ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS gallery_title      TEXT NULL,
    ADD COLUMN IF NOT EXISTS testimonios_title  TEXT NULL,
    ADD COLUMN IF NOT EXISTS para_quien_title   TEXT NULL,
    ADD COLUMN IF NOT EXISTS faq_title          TEXT NULL;

-- ── landing_config: barra de anuncios ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS announcement_item_1 TEXT NULL,
    ADD COLUMN IF NOT EXISTS announcement_item_2 TEXT NULL,
    ADD COLUMN IF NOT EXISTS announcement_item_3 TEXT NULL,
    ADD COLUMN IF NOT EXISTS announcement_item_4 TEXT NULL,
    ADD COLUMN IF NOT EXISTS announcement_item_5 TEXT NULL,
    ADD COLUMN IF NOT EXISTS announcement_item_6 TEXT NULL;

-- ── landing_config: hero trust badges ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS hero_trust_1 TEXT NULL,
    ADD COLUMN IF NOT EXISTS hero_trust_2 TEXT NULL,
    ADD COLUMN IF NOT EXISTS hero_trust_3 TEXT NULL;

-- ── landing_config: "cómo funciona" ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS cf_title      TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step1_icon  VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS cf_step1_title TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step1_desc  TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step2_icon  VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS cf_step2_title TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step2_desc  TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step3_icon  VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS cf_step3_title TEXT NULL,
    ADD COLUMN IF NOT EXISTS cf_step3_desc  TEXT NULL;

-- ── landing_config: garantía ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_garantia  TINYINT(1) NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS garantia_title TEXT NULL,
    ADD COLUMN IF NOT EXISTS garantia_desc  TEXT NULL,
    ADD COLUMN IF NOT EXISTS garantia_item1 TEXT NULL,
    ADD COLUMN IF NOT EXISTS garantia_item2 TEXT NULL,
    ADD COLUMN IF NOT EXISTS garantia_item3 TEXT NULL,
    ADD COLUMN IF NOT EXISTS garantia_item4 TEXT NULL;

-- ── landing_config: trust strip ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_trust_strip TINYINT(1) NULL DEFAULT 1;

-- ── landing_config: toggles de elementos fijos ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_announcement_bar TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_sticky_bar       TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_comparison       TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_resumen_oferta   TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_cta_sticky       TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_whatsapp_btn     TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_fomo             TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_exit_popup       TINYINT(1) NOT NULL DEFAULT 1;

-- ── landing_config: imágenes antes/después en comparativa ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS comparison_img_without VARCHAR(300) NULL,
    ADD COLUMN IF NOT EXISTS comparison_img_with    VARCHAR(300) NULL;

-- ── landing_config: testimonios de WhatsApp toggle ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_wa_testimonios TINYINT(1) NOT NULL DEFAULT 1;

-- ── productos: descuentos multicantidad ──
ALTER TABLE productos
    ADD COLUMN IF NOT EXISTS precio_regular               DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS descuento_multicantidad_activo TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS descuento_2da                TINYINT(3) UNSIGNED NOT NULL DEFAULT 15,
    ADD COLUMN IF NOT EXISTS descuento_3ra                TINYINT(3) UNSIGNED NOT NULL DEFAULT 20;

-- ── pedidos: totales desglosados ──
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS descuento_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS precio_total    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS utilidad_total  DECIMAL(12,2) NOT NULL DEFAULT 0.00;

-- ── Tabla pedido_colores (detalle por color) ──
CREATE TABLE IF NOT EXISTS pedido_colores (
    id          INT(11) NOT NULL AUTO_INCREMENT,
    pedido_id   INT(11) NOT NULL,
    color       VARCHAR(50) NOT NULL,
    cantidad    INT(11) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pedido (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Tabla producto_colores ──
CREATE TABLE IF NOT EXISTS producto_colores (
    id          INT(11) NOT NULL AUTO_INCREMENT,
    producto_id INT(11) NOT NULL,
    color       VARCHAR(50) NOT NULL,
    activo      TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_producto (producto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Tabla plantillas_wa ──
CREATE TABLE IF NOT EXISTS plantillas_wa (
    id         INT(11) NOT NULL AUTO_INCREMENT,
    tipo       VARCHAR(50) NOT NULL,
    nombre     VARCHAR(100) NOT NULL,
    mensaje    TEXT NOT NULL,
    activo     TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── landing_config: encabezados editables de tabla comparativa ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS comparison_label_without VARCHAR(120) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS comparison_label_with    VARCHAR(120) DEFAULT NULL;

-- ── landing_config: formulario modal ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS form_title    TEXT NULL,
    ADD COLUMN IF NOT EXISTS form_subtitle TEXT NULL;

-- ── landing_config: aviso de impulso sobre el formulario (con puntico animado) ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS form_kicker TEXT NULL;

-- ── landing_config: hero subtítulos adicionales y pie de página ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS hero_subtitle_2 TEXT NULL,
    ADD COLUMN IF NOT EXISTS hero_subtitle_3 TEXT NULL,
    ADD COLUMN IF NOT EXISTS show_footer     TINYINT(1) NOT NULL DEFAULT 1;

-- ── landing_config: imágenes por beneficio ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS benefit_1_img TEXT NULL,
    ADD COLUMN IF NOT EXISTS benefit_2_img TEXT NULL,
    ADD COLUMN IF NOT EXISTS benefit_3_img TEXT NULL,
    ADD COLUMN IF NOT EXISTS benefit_4_img TEXT NULL;

-- ── landing_config: toggles de CTA por sección ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_cta_benefits    TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_cta_gallery     TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_cta_porque      TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_cta_testimonials TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS show_cta_faq         TINYINT(1) NOT NULL DEFAULT 1;

-- ── landing_config: sección características (carrusel) ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_caracteristicas TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS caract_section_title TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract1_media_path   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract1_media_type   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract1_title        TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract1_text         TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract2_media_path   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract2_media_type   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract2_title        TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract2_text         TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract3_media_path   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract3_media_type   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract3_title        TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract3_text         TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract4_media_path   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract4_media_type   TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract4_title        TEXT NULL,
    ADD COLUMN IF NOT EXISTS caract4_text         TEXT NULL;

-- ── landing_config: CTAs configurables por sección ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS show_cta_como_funciona   TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS cta_como_funciona_text   TEXT NULL,
    ADD COLUMN IF NOT EXISTS cta_como_funciona_button TEXT NULL,
    ADD COLUMN IF NOT EXISTS show_cta_comparison      TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS cta_comparison_button    TEXT NULL,
    ADD COLUMN IF NOT EXISTS show_cta_para_quien      TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS cta_para_quien_button    TEXT NULL,
    ADD COLUMN IF NOT EXISTS show_cta_wa_testimonios  TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS cta_wa_testimonios_button TEXT NULL;

-- ── landing_config: ciudad del testimonio ──
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS test1_city TEXT NULL,
    ADD COLUMN IF NOT EXISTS test2_city TEXT NULL,
    ADD COLUMN IF NOT EXISTS test3_city TEXT NULL;

-- ── app_settings: tabla global de configuración (API keys, etc.) ──
CREATE TABLE IF NOT EXISTS app_settings (
    id         INT(11)      NOT NULL AUTO_INCREMENT,
    `key`      VARCHAR(100) NOT NULL,
    `value`    TEXT         NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_key (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── pedidos: atribución de Facebook (fbclid, _fbp, _fbc) ──
-- Sin esto ningún pedido se puede unir a un anuncio ni reenviar a la
-- Conversions API (ver AUDITORIA.md C3).
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS fbclid VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS fbp    VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS fbc    VARCHAR(255) NULL;

-- ── landing_config: Pixel de Facebook y Clarity por producto ──
-- Antes vivían escritos a mano en la vista — cambiarlos exigía tocar
-- código y hacer push a main (ver AUDITORIA.md M8). Vacío = usa el
-- valor por defecto (fb_pixel_id() en app/helpers.php).
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS pixel_id   VARCHAR(50) NULL,
    ADD COLUMN IF NOT EXISTS clarity_id VARCHAR(50) NULL;

-- ── Integración con Dropi (creación de órdenes en el proveedor) ──
-- dropi_product_id: liga el producto local con el producto en Dropi. Sin
-- esto, un pedido de ese producto nunca intenta sincronizarse (no-op).
ALTER TABLE productos
    ADD COLUMN IF NOT EXISTS dropi_product_id INT NULL;

-- dropi_variation_id: solo se llena para productos VARIABLE en Dropi (uno
-- por color). Si el producto es SIMPLE en Dropi, se deja NULL en todos los
-- colores y el pedido se manda como un solo ítem sin variación.
ALTER TABLE producto_colores
    ADD COLUMN IF NOT EXISTS dropi_variation_id INT NULL;

-- dropi_order_id: id de la orden ya creada en Dropi — funciona como
-- guarda de idempotencia (si ya tiene valor, no se reintenta el envío).
-- dropi_sync_error: último mensaje de error de Dropi, visible en el panel
-- para que el admin sepa por qué no se sincronizó (ciudad no reconocida,
-- producto sin mapear, etc.) sin tener que mirar los logs del servidor.
-- dropi_syncing: mutex de una sola fila. Un pedido puede llegar a
-- cambiarEstado() dos veces casi a la vez (doble clic, o el fallback de
-- funciones.js reintentando por fetch fallido) — sin esto, ambas peticiones
-- pasan el chequeo de "¿ya tiene dropi_order_id?" antes de que la primera
-- termine de llamar a Dropi, y se crean dos órdenes para el mismo pedido.
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS dropi_order_id   INT NULL,
    ADD COLUMN IF NOT EXISTS dropi_sync_error VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS dropi_syncing    TINYINT(1) NOT NULL DEFAULT 0;

-- Antetítulos (eyebrow) por sección: la línea corta sobre el título.
-- La IA los rellena junto con el resto del copy; vacío = no se muestra.
-- Una sola columna JSON (como color_variants): landing_config ya está al
-- tope del row size de InnoDB (65535 B) y no admite 11 columnas más.
ALTER TABLE landing_config
    ADD COLUMN IF NOT EXISTS section_eyebrows TEXT NULL;

-- ── Club de clientes (tienda privada de quienes ya recibieron) ──
-- También se crean solas: ver Producto::asegurarColumnasClub() y Club::crearTablas().
ALTER TABLE productos
    ADD COLUMN IF NOT EXISTS dropi_proveedor_id INT NULL,
    ADD COLUMN IF NOT EXISTS club_activo        TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS club_orden         INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS club_revisado_at   DATETIME NULL;

CREATE TABLE IF NOT EXISTS club_accesos (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    token                  VARCHAR(64)  NOT NULL,
    telefono               VARCHAR(20)  NOT NULL,
    nombre                 VARCHAR(150) NOT NULL DEFAULT '',
    dropi_orden_id         INT NULL,
    creado_at              DATETIME NOT NULL,
    vence_at               DATETIME NOT NULL,
    visto_at               DATETIME NULL,
    veces_visto            INT NOT NULL DEFAULT 0,
    cupon_usado_pedido_id  INT NULL,
    cupon_usado_at         DATETIME NULL,
    activo                 TINYINT(1) NOT NULL DEFAULT 1,
    apagado_at             DATETIME NULL,
    carrito                TEXT NULL,   -- JSON: lo que el cliente lleva en «Tu pedido»
    entrega                TEXT NULL,   -- JSON: a dónde se le envía
    UNIQUE KEY uq_token (token),
    KEY idx_telefono (telefono),
    KEY idx_orden (dropi_orden_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── CRM (fase 1): ficha por cliente, notas privadas y etiquetas ──
-- Un cliente es un teléfono de 10 dígitos. Se llena con Cliente::reconstruir() (idempotente).
-- negocio_id existe por si algún día esto se vende a otros negocios; hoy todo es el negocio 1.
CREATE TABLE IF NOT EXISTS clientes (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id       INT          NOT NULL DEFAULT 1,
    telefono         CHAR(10)     NOT NULL,
    nombre           VARCHAR(150) NOT NULL DEFAULT '',
    departamento     VARCHAR(100) NOT NULL DEFAULT '',
    municipio        VARCHAR(100) NOT NULL DEFAULT '',
    direccion        VARCHAR(255) NOT NULL DEFAULT '',
    vendedora_id     INT NULL,
    riesgo           VARCHAR(10)  NOT NULL DEFAULT 'nuevo',
    riesgo_manual    TINYINT(1)   NOT NULL DEFAULT 0,
    entregados       INT          NOT NULL DEFAULT 0,
    devueltos        INT          NOT NULL DEFAULT 0,
    en_curso         INT          NOT NULL DEFAULT 0,
    pedidos_total    INT          NOT NULL DEFAULT 0,
    ultimo_pedido_at DATETIME NULL,
    wa_permiso       TINYINT(1)   NOT NULL DEFAULT 0,
    wa_permiso_at    DATETIME NULL,
    creado_at        DATETIME     NOT NULL,
    actualizado_at   DATETIME     NOT NULL,
    UNIQUE KEY uq_negocio_telefono (negocio_id, telefono),
    KEY idx_riesgo (riesgo),
    KEY idx_vendedora (vendedora_id),
    KEY idx_ultimo (ultimo_pedido_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clientes_notas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id     INT          NOT NULL DEFAULT 1,
    cliente_id     INT          NOT NULL,
    texto          TEXT         NOT NULL,
    usuario_nombre VARCHAR(150) NOT NULL DEFAULT '',
    creado_at      DATETIME     NOT NULL,
    KEY idx_cliente (cliente_id, creado_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- origen: 'auto' = la pone el sistema (se recalcula), 'manual' = la puso una persona (no se toca).
CREATE TABLE IF NOT EXISTS clientes_etiquetas (
    cliente_id INT         NOT NULL,
    etiqueta   VARCHAR(40) NOT NULL,
    origen     VARCHAR(6)  NOT NULL DEFAULT 'manual',
    PRIMARY KEY (cliente_id, etiqueta),
    KEY idx_etiqueta (etiqueta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── WhatsApp (fase 2 del CRM): cola del webhook, conversaciones y mensajes ──
CREATE TABLE IF NOT EXISTS wa_cola (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        payload_hash  CHAR(64)    NOT NULL,
        payload       MEDIUMTEXT  NOT NULL,
        recibido_at   TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reclamado_at  DATETIME    NULL,
        procesado_at  DATETIME    NULL,
        intentos      TINYINT UNSIGNED NOT NULL DEFAULT 0,
        error         VARCHAR(255) NULL,
        UNIQUE KEY uq_hash (payload_hash),
        KEY idx_pendientes (procesado_at, intentos, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_conversaciones (
        id                   INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id           INT NOT NULL DEFAULT 1,
        wa_id                VARCHAR(20)  NOT NULL,
        telefono             CHAR(10)     NULL,
        cliente_id           INT          NULL,
        nombre_perfil        VARCHAR(150) NOT NULL DEFAULT '',
        estado               VARCHAR(10)  NOT NULL DEFAULT 'abierta',
        modo                 VARCHAR(10)  NOT NULL DEFAULT 'humano',
        asignada_a           INT          NULL,
        no_leidos            INT          NOT NULL DEFAULT 0,
        ultimo_entrante_at   DATETIME     NULL,
        ultimo_mensaje_at    DATETIME     NULL,
        ultimo_mensaje_dir   VARCHAR(3)   NULL,
        ultimo_mensaje_texto VARCHAR(255) NOT NULL DEFAULT '',
        referral_ad_id       VARCHAR(64)  NULL,
        referral_fuente      VARCHAR(20)  NULL,
        referral_titulo      VARCHAR(255) NULL,
        referral_url         VARCHAR(500) NULL,
        referral_clid        VARCHAR(255) NULL,
        creado_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        actualizado_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_negocio_wa (negocio_id, wa_id),
        KEY idx_bandeja (negocio_id, estado, ultimo_mensaje_at),
        KEY idx_cliente (cliente_id),
        KEY idx_telefono (telefono)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_mensajes (
        id               INT AUTO_INCREMENT PRIMARY KEY,
        conversacion_id  INT          NOT NULL,
        wamid            VARCHAR(128) NOT NULL,
        direccion        VARCHAR(3)   NOT NULL,
        tipo             VARCHAR(30)  NOT NULL DEFAULT 'text',
        cuerpo           TEXT         NULL,
        media_id         VARCHAR(100) NULL,
        media_mime       VARCHAR(100) NULL,
        media_nombre     VARCHAR(255) NULL,
        media_ruta       VARCHAR(255) NULL,
        transcripcion    TEXT         NULL,
        contexto_wamid   VARCHAR(128) NULL,
        extra            TEXT         NULL,
        estado           VARCHAR(10)  NOT NULL DEFAULT 'received',
        error            VARCHAR(255) NULL,
        enviado_por      VARCHAR(80)  NOT NULL DEFAULT 'cliente',
        creado_at        DATETIME     NOT NULL,
        estado_at        DATETIME     NULL,
        recibido_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_wamid (wamid),
        KEY idx_chat (conversacion_id, creado_at, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wa_estados_sueltos (
        wamid     VARCHAR(128) NOT NULL PRIMARY KEY,
        estado    VARCHAR(10)  NOT NULL,
        error     VARCHAR(255) NULL,
        ocurrio_at DATETIME    NOT NULL,
        guardado_at TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Fin de migración ──
SELECT 'Migración completada OK' AS resultado;
