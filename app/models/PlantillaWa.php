<?php

class PlantillaWa extends Model
{
    private static bool $tableReady = false;

    /**
     * Se sube cada vez que cambia el texto base de self::textos(). En
     * instalaciones donde la tabla ya está sembrada, refrescarSiDesactualizado()
     * reescribe las plantillas una sola vez por versión.
     *   2026-09-01: emojis reducidos a los que WhatsApp sí renderiza (📦 ✅ 🙏 😊).
     *   2026-09-14: copy orientado a reducir devoluciones — recuerda envío
     *   gratis y pago contraentrega, y agrega el monto exacto a pagar en los
     *   estados donde el cliente ya va a recibir/pagar (confirmado, enviado,
     *   en_oficina) para que no le tome por sorpresa al mensajero.
     *   2026-09-14-2: agrega la garantía de 1 año (nuevo, entregado) y una
     *   plantilla extra "recordatorio_oficina" — no es un estado del pipeline
     *   de pedidos, solo un mensaje adicional seleccionable en el picker de
     *   WhatsApp para avisar antes de que Interrapidísimo devuelva
     *   automáticamente un pedido no reclamado a los 5 días hábiles.
     *   2026-09-14-3: corrige nuevo/confirmado/enviado, que prometían "el
     *   mensajero" incluso para pedidos de oficina (nadie entrega en la
     *   puerta ahí). Usan {momento_pago}/{receptor_pago}, que se resuelven
     *   según tipo_entrega igual que {transportadora}/{rastreo}.
     *   2026-09-15: en_oficina ya avisa desde el primer mensaje que pase
     *   pronto para evitar la devolución automática — sin dar el plazo
     *   exacto todavía, eso queda para recordatorio_oficina si no pasa.
     *   2026-09-21: agrega "ultimo_aviso_oficina" — último mensaje antes de
     *   que Interrapidísimo devuelva el pedido, con impacto emocional y el
     *   argumento de que el envío ya lo pagamos nosotros. Se envía cuando
     *   el recordatorio no funcionó y todavía quedan días para recogerlo
     *   (no es un estado del pipeline, igual que recordatorio_oficina).
     *   2026-10-23: con las órdenes de Dropi ya se sabe desde cuándo está el paquete en
     *   la oficina. en_oficina/recordatorio_oficina/ultimo_aviso_oficina dan una FECHA
     *   límite ({plazo}) en vez de "pronto"; enviado dice según el tipo de entrega qué
     *   esperar ({aviso_llegada}: no ir antes a la oficina / estar pendiente del teléfono);
     *   y dos mensajes nuevos: en_reparto ("hoy te lo llevan": tener el efectivo listo) y
     *   novedad (según el tipo de novedad de la transportadora pide confirmar la dirección,
     *   decir cuándo estará, etc.: {novedad_motivo}/{novedad_peticion}).
     *   2026-12-14: copy más corto — lo que pasó en la primera línea (es lo que se ve en la
     *   notificación), una sola petición por mensaje y preguntas que piden respuesta. Los de
     *   oficina usan {transportadora} en vez de "Interrapidísimo" fijo. Se quita "contactado"
     *   (al dueño le enfriaba al cliente) y se agrega "pago_anticipado": para un cliente con
     *   devoluciones anteriores, pedirle el valor del envío por adelantado ({valor_envio}, lo
     *   escribe el admin en el selector, como la guía).
     *   2026-12-14-2: íconos como guía visual (todos de Emoji 1.0 y sin selector de variante, ver
     *   textos()), la guía sola en su línea sin "#" ni asteriscos para que el cliente la pueda
     *   tocar y copiar, y solo "en_reparto" dice que el mensajero va a llamar.
     */
    private const TEMPLATES_VERSION = '2026-12-14-2';

    /**
     * El enlace al Club de clientes, al final de «Pedir foto». El compositor quita este párrafo entero cuando la
     * orden no tiene enlace (club apagado, no entregada…), así que puede estar siempre en la plantilla.
     */
    private const PARRAFO_CLUB = "\n\n🎁 {regalo_club} Entra aquí 👇\n{enlace_club}";

    /** Plantillas que existieron y ya no se ofrecen: se borran de la tabla al refrescar. */
    private const RETIRADAS = ['contactado'];

    public function __construct()
    {
        parent::__construct();
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        if (self::$tableReady) return;
        self::$tableReady = true;

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS plantillas_wa (
                id         INT AUTO_INCREMENT PRIMARY KEY,
                estado     VARCHAR(50)  NOT NULL UNIQUE,
                titulo     VARCHAR(100) NOT NULL DEFAULT '',
                mensaje    TEXT         NOT NULL,
                activo     TINYINT(1)   DEFAULT 1,
                updated_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $count = (int) $this->db->query("SELECT COUNT(*) FROM plantillas_wa")->fetchColumn();
        if ($count === 0) {
            $this->insertDefaults();
            $this->marcarVersion();
            return;
        }

        $this->migrateTemplates();          // agrega estados nuevos que falten
        $this->refrescarSiDesactualizado(); // propaga cambios de copy una vez por versión
        $this->agregarParrafoClub();
    }

    /**
     * Agrega el párrafo del club a «Pedir foto» en las tablas ya sembradas, una sola vez y sin tocar el resto del
     * texto (subir TEMPLATES_VERSION reescribiría todas las plantillas, incluso las cambiadas a mano).
     */
    private function agregarParrafoClub(): void
    {
        $settings = new AppSettings();
        if ($settings->get('plantillas_wa_club') === '1') return;
        $settings->set('plantillas_wa_club', '1');
        if ($settings->get('plantillas_wa_club') !== '1') return;

        $this->db->prepare("UPDATE plantillas_wa SET mensaje = CONCAT(mensaje, ?) WHERE estado = 'entregado' AND mensaje NOT LIKE '%{enlace_club}%'")
            ->execute([self::PARRAFO_CLUB]);
    }

    /**
     * Reescribe las plantillas con el texto de self::textos(), una única vez
     * por TEMPLATES_VERSION. Sirve para propagar cambios de copy (p. ej. quitar
     * emojis que WhatsApp no renderiza) a instalaciones ya sembradas.
     *
     * Sí sobrescribe plantillas editadas a mano: es intencional. Sólo corre si
     * la versión se puede persistir en app_settings; si esa tabla no existe, no
     * toca nada (evita reescribir en cada request).
     */
    private function refrescarSiDesactualizado(): void
    {
        $settings = new AppSettings();
        if ($settings->get('plantillas_wa_version') === self::TEMPLATES_VERSION) return;

        $settings->set('plantillas_wa_version', self::TEMPLATES_VERSION);
        if ($settings->get('plantillas_wa_version') !== self::TEMPLATES_VERSION) return;

        $stmt = $this->db->prepare(
            "UPDATE plantillas_wa SET titulo = :titulo, mensaje = :mensaje WHERE estado = :estado"
        );
        foreach (self::textos() as $estado => $data) {
            $stmt->execute([':estado' => $estado, ':titulo' => $data[0], ':mensaje' => $data[1]]);
        }

        $in = implode(',', array_fill(0, count(self::RETIRADAS), '?'));
        $this->db->prepare("DELETE FROM plantillas_wa WHERE estado IN ({$in})")->execute(self::RETIRADAS);
    }

    private function marcarVersion(): void
    {
        (new AppSettings())->set('plantillas_wa_version', self::TEMPLATES_VERSION);
    }

    private function insertDefaults(): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO plantillas_wa (estado, titulo, mensaje)
            VALUES (:estado, :titulo, :mensaje)
        ");
        foreach (self::textos() as $estado => $data) {
            $stmt->execute([':estado' => $estado, ':titulo' => $data[0], ':mensaje' => $data[1]]);
        }
    }

    private static function textos(): array
    {
        // Íconos: solo emojis de Emoji 1.0 (2015) que no necesitan selector de variante
        // (FE0F), así se ven igual en cualquier WhatsApp: 📦 ✅ 🙏 😊 🎉 🚚 📍 💵 ⏰ 📞 👇 🔎 📸.
        // Nada de ☎️ ⚠️ ✔️ 🛡️: dependen del FE0F y en teléfonos viejos salen como símbolo plano.
        // Cada ícono abre una línea con un dato (destino, pago, plazo) para leer de un vistazo.
        //
        // La guía va SOLA en su línea, sin "#" ni asteriscos: así WhatsApp la reconoce como
        // número y el cliente la toca para copiarla y mostrarla en la oficina o rastrearla.
        //
        // Solo "en_reparto" dice que el mensajero va a llamar: es el único día en que pasa.
        return [
            'nuevo' => [
                'Recibimos tu pedido',
                "Hola {nombre} 😊 ¡Recibimos tu pedido de *{producto}*!\n\n🚚 El envío es gratis\n💵 Pagas solo cuando {momento_pago}, sin adelantos\n\nApenas salga te mandamos por aquí el número de guía. ¡Gracias por tu compra! 🙏",
            ],
            // No es un estado del pedido: se ofrece a clientes con devoluciones anteriores.
            // {valor_envio} lo escribe el admin en el selector, igual que la guía.
            'pago_anticipado' => [
                'Pago del envío por adelantado',
                "Hola {nombre} 😊 Recibimos tu pedido de *{producto}* y con gusto te lo enviamos.\n\nComo un envío anterior se nos devolvió, esta vez te pedimos pagar por adelantado solo el valor del envío:\n\n💵 Envío, por adelantado: *{valor_envio}*\n📦 Producto, contraentrega: *{precio}* cuando {momento_pago}\n\nSi estás de acuerdo, responde *SÍ* y te mandamos los datos para el pago. Apenas lo recibamos, despachamos tu pedido. 🙏",
            ],
            'confirmado' => [
                'Pedido confirmado',
                "¡Listo, {nombre}! ✅ Tu pedido de *{producto}* quedó confirmado.\n\n📍 Destino: *{municipio}*\n💵 Pagas {receptor_pago}: *{precio}*, sin cobros adicionales\n\nSi el municipio no es el correcto, avísanos ya para corregirlo antes del envío. Cuando salga te mandamos el número de guía. 📦",
            ],
            'enviado' => [
                'Pedido despachado',
                "🎉 ¡{nombre}, tu pedido ya va en camino!\n\n📦 *{producto}*\n📍 Destino: {municipio}\n🚚 Transportadora: {transportadora}\n\nTu número de guía 👇\n{guia}\n\n🔎 Rastréalo aquí: {rastreo}\n\n{aviso_llegada}\n\n💵 Ten listo *{precio}* en efectivo para cuando {momento_pago}.\n\nBendiciones 🙏",
            ],
            'en_reparto' => [
                'Hoy te lo llevan',
                "🚚 ¡{nombre}, hoy te entregan tu pedido de *{producto}*!\n\n📞 Contesta el teléfono: el mensajero te va a llamar.\n💵 Ten listo *{precio}* en efectivo, mejor si es el valor exacto.\n\nSi hoy no vas a estar, escríbenos ya y te ayudamos. 🙏",
            ],
            'en_oficina' => [
                'Listo para recoger',
                "🎉 ¡{nombre}, tu pedido ya llegó!\n📍 Tu *{producto}* te espera en la oficina de *{transportadora}* en {municipio}.\n\n⏰ {plazo}\n\nLleva:\n• Tu cédula\n• *{precio}* en efectivo\n• Tu número de guía 👇\n{guia}\n\n¡Te esperamos! 🙏",
            ],
            'entregado' => [
                '¿Cómo llegó todo?',
                "Hola {nombre} 😊 ¿Cómo te fue con tu *{producto}*?\n\n📸 Si todo llegó bien, nos alegraría mucho que nos mandes una foto.\n✅ Y si algo no está bien, dinos: tienes *garantía de 1 año* por defectos de fabricación.\n\n¡Gracias por confiar en nosotros! 🙏" . self::PARRAFO_CLUB,
            ],
            'cancelado' => [
                'Pedido cancelado',
                "Hola {nombre}. Tu pedido de *{producto}* quedó cancelado.\n\nSi fue un error o quieres pedirlo de nuevo, respóndenos aquí y lo dejamos listo otra vez, con envío gratis y pago contraentrega. 😊",
            ],
            'recordatorio_oficina' => [
                'Recordatorio de recogida',
                "Hola {nombre} 😊 Tu pedido de *{producto}* todavía está en la oficina de *{transportadora}* en {municipio}. 📍\n\n⏰ {plazo} Si se devuelve, en tus próximos pedidos ya no tendrías envío gratis.\n\nLleva tu cédula y *{precio}* en efectivo. Tu número de guía 👇\n{guia}\n\n¿Puedes pasar hoy o mañana? Respóndenos para saber. 🙏",
            ],
            'ultimo_aviso_oficina' => [
                'Última oportunidad',
                "⏰ {nombre}, este es el último aviso de tu pedido de *{producto}*\n\n{plazo}\n\nNosotros ya pagamos el envío hasta {municipio}. Si se devuelve, perdemos los dos: tú tu pedido y nosotros el flete.\n\nLleva tu cédula y *{precio}* en efectivo. Tu número de guía 👇\n{guia}\n\n¿Tuviste algún problema para ir? Cuéntanos y buscamos cómo ayudarte. 🙏",
            ],
            'novedad' => [
                'Novedad con la entrega',
                "Hola {nombre} 😊 Te escribimos por tu pedido de *{producto}*. {novedad_motivo}\n\n{novedad_peticion}\n\nApenas nos respondas lo resolvemos con la transportadora. 🙏",
            ],
        ];
    }

    // Solo agrega estados que todavía no existan en la tabla (p.ej. si en el
    // futuro se agrega un estado nuevo a self::textos()). NUNCA debe tocar
    // filas ya existentes: sobrescribía en cada request cualquier plantilla
    // que el admin hubiera personalizado, con INSERT ... ON DUPLICATE KEY
    // UPDATE incondicional — el admin nunca podía guardar un cambio real.
    private function migrateTemplates(): void
    {
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO plantillas_wa (estado, titulo, mensaje)
            VALUES (:estado, :titulo, :mensaje)
        ");

        foreach (self::textos() as $estado => $data) {
            $stmt->execute([':estado' => $estado, ':titulo' => $data[0], ':mensaje' => $data[1]]);
        }
    }

    public function todas(): array
    {
        $order = "'nuevo','pago_anticipado','confirmado','enviado','en_reparto','en_oficina','recordatorio_oficina','ultimo_aviso_oficina','novedad','entregado','cancelado'";
        return $this->db->query(
            "SELECT * FROM plantillas_wa ORDER BY FIELD(estado, {$order})"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function keyedByEstado(): array
    {
        $map = [];
        foreach ($this->todas() as $r) {
            $map[$r['estado']] = $r;
        }
        return $map;
    }
}
