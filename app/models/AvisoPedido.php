<?php

/**
 * El aviso de Telegram de un pedido nuevo, de la landing o del club.
 * (El aviso al celular es PushNotificar.)
 */
class AvisoPedido
{
    /**
     * Aviso para Telegram si este teléfono ya tuvo una devolución que fue culpa del cliente
     * (ver DropiOrden::riesgoPorTelefonos), o '' si no hay nada que avisar. Si el flete de
     * regreso lo paga el dueño, enterarse al llegar el pedido —y no cuando ya se despachó—
     * es lo que permite confirmarlo antes. Nunca debe romper ni retrasar el pedido: no crea
     * tablas, y cualquier error se registra y se ignora.
     *
     * Telegram usa Markdown: de lo que viene de los datos se quitan los signos que lo rompen.
     */
    private static function alertaRiesgoCliente(string $telefono): string
    {
        try {
            $riesgo = (new DropiOrden(false))->riesgoPorTelefonos([$telefono])[DropiOrden::sufijo($telefono)] ?? null;
            if (!$riesgo) return '';

            $detalle = str_replace(['*', '_', '`', '[', ']'], '', DropiOrden::riesgoEtiqueta($riesgo));
            return "⚠️ *Cliente con devolución anterior:* {$detalle}. Confírmalo por WhatsApp antes de despachar.";
        } catch (\Throwable $e) {
            error_log('[Telegram] riesgo del cliente: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Texto del aviso de Telegram de un pedido nuevo (Markdown), con la alerta del cliente con
     * devolución anterior bajo el título si la hay. Aparte de telegram() para poder
     * probarlo sin enviar nada. Los del club ('club' => true) traen 'items' y 'descuento'.
     */
    public static function textoTelegram(array $d): string
    {
        // Lo que escribe el cliente va sin los signos de Markdown: un «_» suelto y Telegram rechaza el aviso entero.
        $limpio = static fn($t) => is_string($t) ? str_replace(['*', '_', '`', '[', ']'], ' ', $t) : $t;
        $d = array_map(static fn($v) => is_array($v) ? array_map(static fn($i) => array_map($limpio, $i), $v) : $limpio($v), $d);
        $club = !empty($d['club']);

        $entrega = $d['tipo_entrega'] === 'domicilio'
            ? "Domicilio: " . ($d['direccion'] ?: '—')
            : "Recoge en oficina";

        $precio = '$' . number_format((float)$d['precio_total'], 0, ',', '.');

        $lineas = [
            ($club ? "🎁 *Pedido del Club #" : "🛒 *Nuevo Pedido #") . $d['pedido_id'] . "*",
            "",
            "👤 " . $d['nombre'],
            "📱 " . $d['telefono'],
            "📍 " . $d['municipio'] . ", " . $d['departamento'],
            "",
            ...($club
                ? array_map(static fn($i) => "🛍️ {$i['cantidad']} × {$i['nombre']}" . ($i['color'] !== '' ? " ({$i['color']})" : ''), $d['items'])
                : ["🛍️ " . $d['producto'], "🎨 " . ($d['color'] ?: "Sin color"), "📦 Unidades: " . $d['cantidad']]),
            "💰 Total: " . $precio . (!empty($d['descuento']) ? ' (con $' . number_format((float)$d['descuento'], 0, ',', '.') . ' de regalo)' : ''),
            "",
            "🚚 " . $entrega,
        ];
        if (!empty($d['nota_entrega'])) {
            $lineas[] = "📝 Nota: " . $d['nota_entrega'];
        }

        // Bajo el título, para que se vea antes que nada: así se confirma por WhatsApp antes de despachar.
        $alerta = self::alertaRiesgoCliente((string)$d['telefono']);
        if ($alerta !== '') array_splice($lineas, 2, 0, [$alerta, ""]);

        $texto = implode("\n", $lineas);

        return $texto;
    }

    public static function telegram(array $d): void
    {
        $settings = new AppSettings();
        $token  = trim((string)$settings->get('telegram_bot_token', '')) ?: trim((string)getenv('TELEGRAM_BOT_TOKEN'));
        $chatId = trim((string)$settings->get('telegram_chat_id',  '')) ?: trim((string)getenv('TELEGRAM_CHAT_ID'));

        if (!$token || !$chatId) {
            error_log('[Telegram] Token o chat_id no configurados (panel ni .env)');
            return;
        }

        $texto = self::textoTelegram($d);

        $url  = "https://api.telegram.org/bot{$token}/sendMessage";
        $body = json_encode(['chat_id' => $chatId, 'text' => $texto, 'parse_mode' => 'Markdown']);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                /* La notificacion sale antes de responderle al comprador, asi
                   que su espera es este timeout. 5s es demasiado para algo que
                   no afecta al pedido: si Telegram no contesta en 2s, el aviso
                   se pierde y queda en el log, pero la compra no se frena. */
                CURLOPT_TIMEOUT        => 2,
                CURLOPT_CONNECTTIMEOUT => 2,
                /* Verificar el certificado: no hay razon para hablar con la API
                   de Telegram sin comprobar con quien se esta hablando. */
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $resp = curl_exec($ch);
            $err  = curl_error($ch);
            curl_close($ch);

            if ($err) {
                error_log('[Telegram] cURL error: ' . $err);
            } else {
                $decoded = json_decode($resp, true);
                if (empty($decoded['ok'])) {
                    error_log('[Telegram] API error: ' . $resp);
                }
            }
        } else {
            error_log('[Telegram] cURL no disponible en este servidor');
        }
    }
}
