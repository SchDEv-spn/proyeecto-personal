<?php

/**
 * Envío de mensajes por la API oficial de WhatsApp (fase 2: texto libre desde la bandeja).
 * Las plantillas (fase 3) y el bot (fase 5) reutilizan este mismo camino.
 *
 * Reglas:
 *  - Texto libre solo dentro de la ventana de 24 h desde el último mensaje del cliente; fuera de ella
 *    WhatsApp exige una plantilla aprobada, así que ni se intenta.
 *  - El mensaje se registra SOLO si Meta lo aceptó (devolvió su wamid), en estado 'pending'; los
 *    estados (enviado, entregado, leído, falló) llegan después por el webhook. Si alguno llegó antes
 *    que este registro, se aplica con WhatsappInbox::aplicarEstadosSueltos().
 */
class WhatsappEnvio extends Model
{
    public const MAX_TEXTO = 4096;

    private WhatsappInbox $inbox;
    private WhatsappConfig $cfg;

    public function __construct()
    {
        parent::__construct();
        $this->inbox = new WhatsappInbox();
        $this->cfg = new WhatsappConfig();
    }

    /** @return array{ok:bool, error?:string, wamid?:string} */
    public function enviarTexto(int $convId, string $texto, string $usuario): array
    {
        $texto = trim(str_replace("\r\n", "\n", $texto));
        if ($texto === '') return ['ok' => false, 'error' => 'Escribe un mensaje antes de enviar.'];
        if (mb_strlen($texto) > self::MAX_TEXTO) return ['ok' => false, 'error' => 'El mensaje es muy largo (máximo ' . self::MAX_TEXTO . ' caracteres).'];

        $st = $this->db->prepare('SELECT id, wa_id, COALESCE(GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ultimo_entrante_at + INTERVAL 1 DAY)), 0) AS ventana
                                    FROM wa_conversaciones WHERE id = :id AND negocio_id = :neg');
        $st->execute([':id' => $convId, ':neg' => WhatsappInbox::NEGOCIO]);
        $conv = $st->fetch(PDO::FETCH_ASSOC);
        if (!$conv) return ['ok' => false, 'error' => 'Ese chat ya no existe.'];

        if ((int)$conv['ventana'] <= 0) { // ventana de 24 h, calculada en la base
            return ['ok' => false, 'error' => 'Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo deja enviar plantillas aprobadas.'];
        }
        if (!$this->cfg->completo()) {
            return ['ok' => false, 'error' => 'Faltan datos de WhatsApp en Configuración.'];
        }

        $phoneId = $this->cfg->credenciales()['phone_number_id'];
        [$cod, $d, $err] = $this->cfg->api('POST', $phoneId, 'messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $conv['wa_id'],
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $texto],
        ]);
        $wamid = (string)($d['messages'][0]['id'] ?? '');
        if ($cod !== 200 || $wamid === '' || strlen($wamid) > 128) {
            return ['ok' => false, 'error' => $this->explicar($cod, $d, $err)];
        }

        $this->registrarSaliente($convId, $wamid, 'text', $texto, 'usuario:' . mb_substr($usuario, 0, 60));
        return ['ok' => true, 'wamid' => $wamid];
    }

    /** Guarda un mensaje que Meta ya aceptó y pone al día la vista previa del chat. */
    private function registrarSaliente(int $convId, string $wamid, string $tipo, string $cuerpo, string $enviadoPor): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "INSERT IGNORE INTO wa_mensajes (conversacion_id, wamid, direccion, tipo, cuerpo, estado, enviado_por, creado_at)
                 VALUES (:c, :w, 'out', :t, :b, 'pending', :por, NOW())"
            )->execute([':c' => $convId, ':w' => $wamid, ':t' => $tipo, ':b' => $cuerpo, ':por' => $enviadoPor]);
            $this->db->prepare(
                "UPDATE wa_conversaciones SET no_leidos = 0, ultimo_mensaje_at = NOW(), ultimo_mensaje_dir = 'out',
                        ultimo_mensaje_texto = :txt WHERE id = :id"
            )->execute([':txt' => mb_substr($cuerpo, 0, 255), ':id' => $convId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            // Meta ya lo envió: aunque no se pudo registrar aquí, no es un error para quien escribió.
            error_log('WhatsappEnvio: enviado (' . $wamid . ') pero no se pudo registrar: ' . $e->getMessage());
            return;
        }
        $this->inbox->aplicarEstadosSueltos($wamid);
    }

    private function explicar(int $cod, ?array $d, string $err): string
    {
        $code = (int)($d['error']['code'] ?? 0);
        switch ($code) {
            case 131047: return 'Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo deja enviar plantillas aprobadas.';
            case 131030: return 'Con el número de prueba de Meta solo puedes escribir a los números autorizados (hasta 5). Agrega este número en Meta.';
            case 131026: return 'WhatsApp no pudo entregar el mensaje a ese número.';
            case 131056: return 'Enviaste muchos mensajes seguidos a este número; espera un momento.';
            case 130429: case 131048: return 'WhatsApp está limitando los envíos por ahora; intenta en unos minutos.';
            case 368: case 131031: return 'La cuenta de WhatsApp tiene una restricción de Meta; revísala en el Administrador de WhatsApp.';
        }
        return $this->cfg->textoError($cod, $d, $err);
    }
}
