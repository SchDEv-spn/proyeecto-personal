<?php

/**
 * Entrada de WhatsApp (fase 2 del CRM): cola del webhook, conversaciones y mensajes.
 *
 * Flujo: WhatsappWebhookController valida la firma de Meta y llama a encolar(); eso guarda el aviso
 * tal cual en `wa_cola` (única forma de no perder nada si algo falla después). procesarPendientes()
 * lo convierte en conversaciones y mensajes; lo llama el propio webhook justo después de contestar
 * 200 y, de respaldo, cron_whatsapp.php cada minuto.
 *
 * Garantías que importan:
 *  - Idempotente: Meta reenvía. El mismo aviso no se encola dos veces (hash) y cada mensaje es único
 *    por su `wamid` (INSERT IGNORE); los contadores solo suben si el mensaje era nuevo.
 *  - Estados en orden: enviado < entregado < leído; uno atrasado nunca baja el estado.
 *  - Estado que llega antes que el mensaje saliente (carrera normal al enviar): se guarda en
 *    `wa_estados_sueltos` y el envío (fase siguiente) lo aplica con aplicarEstadosSueltos().
 *  - Una fila de la cola la toma un solo proceso a la vez (reclamo atómico) y se reintenta hasta MAX_INTENTOS,
 *    esperando cada vez más (3, 4, 8, 16… min ≈ 4 h en total) para aguantar una caída corta de la base.
 *  - Un mensaje o estado que no se puede leer se SALTA (queda anotado en `error`) sin perder el resto del aviso;
 *    solo un fallo de verdad (base de datos) hace reintentar el aviso completo.
 *
 * Todavía NO descarga multimedia ni envía mensajes: eso es lo que sigue en la fase 2.
 */
class WhatsappInbox extends Model
{
    public const NEGOCIO = 1;
    public const MAX_INTENTOS = 8;
    /** Espera mínima antes de retomar una fila (proceso muerto o fallo); luego crece: 2^intentos minutos. */
    private const RECLAMO_MINUTOS = 3;
    /** Meta manda cuerpos de pocos KB; esto es un tope de cordura, no un límite de negocio. */
    public const MAX_CUERPO = 2097152;

    private static bool $tablasListas = false;
    private ?Cliente $clientes = null;

    public function __construct()
    {
        parent::__construct();
        // El modelo de clientes se crea ANTES de cualquier transacción: crear tablas cierra la transacción abierta.
        $this->clientes = new Cliente();
        $this->crearTablas();
    }

    private function crearTablas(): void
    {
        if (self::$tablasListas) return;
        self::$tablasListas = true;

        $this->db->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS wa_estados_sueltos (
                wamid     VARCHAR(128) NOT NULL PRIMARY KEY,
                estado    VARCHAR(10)  NOT NULL,
                error     VARCHAR(255) NULL,
                ocurrio_at DATETIME    NOT NULL,
                guardado_at TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    // ── Cola ──────────────────────────────────────────────────────────────

    /**
     * Guarda el aviso tal como llegó. Un aviso idéntico (Meta reenvía) no se guarda dos veces.
     * Lanza excepción si no se pudo guardar: el webhook debe contestar error para que Meta reintente.
     * @return bool true si es nuevo
     */
    public function encolar(string $crudo): bool
    {
        $st = $this->db->prepare('INSERT IGNORE INTO wa_cola (payload_hash, payload) VALUES (:h, :p)');
        $st->execute([':h' => hash('sha256', $crudo), ':p' => $crudo]);
        return $st->rowCount() === 1;
    }

    /**
     * Procesa lo pendiente (los más viejos primero). Seguro de llamar a la vez desde varios procesos.
     * @return array{procesados:int, errores:int}
     */
    public function procesarPendientes(int $max = 25): array
    {
        $r = ['procesados' => 0, 'errores' => 0];
        $st = $this->db->prepare(
            'SELECT id FROM wa_cola
              WHERE procesado_at IS NULL AND intentos < :max
                AND (reclamado_at IS NULL OR reclamado_at < (NOW() - INTERVAL GREATEST(' . self::RECLAMO_MINUTOS . ', POW(2, intentos)) MINUTE))
              ORDER BY id LIMIT ' . max(1, $max)
        );
        $st->bindValue(':max', self::MAX_INTENTOS, PDO::PARAM_INT);
        $st->execute();

        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int)$id;
            // Reclamo atómico: si otro proceso ya la tomó, rowCount es 0 y la saltamos.
            $c = $this->db->prepare(
                'UPDATE wa_cola SET reclamado_at = NOW(), intentos = intentos + 1
                  WHERE id = :id AND procesado_at IS NULL
                    AND (reclamado_at IS NULL OR reclamado_at < (NOW() - INTERVAL GREATEST(' . self::RECLAMO_MINUTOS . ', POW(2, intentos)) MINUTE))'
            );
            $c->execute([':id' => $id]);
            if ($c->rowCount() !== 1) continue;

            try {
                $f = $this->db->prepare('SELECT payload FROM wa_cola WHERE id = :id');
                $f->execute([':id' => $id]);
                $datos = json_decode((string)$f->fetchColumn(), true);
                if (!is_array($datos)) throw new RuntimeException('El aviso guardado no es JSON válido.');
                $saltados = $this->procesarAviso($datos);
                $nota = $saltados ? mb_substr('Saltado: ' . implode(' | ', $saltados), 0, 250) : null;
                $this->db->prepare('UPDATE wa_cola SET procesado_at = NOW(), reclamado_at = NULL, error = :n WHERE id = :id')
                    ->execute([':n' => $nota, ':id' => $id]);
                $r['procesados']++;
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                error_log('WhatsappInbox cola #' . $id . ': ' . $e->getMessage());
                // reclamado_at se queda: la fila espera (cada vez más) antes del siguiente intento.
                $this->db->prepare('UPDATE wa_cola SET reclamado_at = NOW(), error = :e WHERE id = :id')
                    ->execute([':e' => mb_substr($e->getMessage(), 0, 250), ':id' => $id]);
                $r['errores']++;
            }
        }
        return $r;
    }

    /** Vuelve a poner en cola los avisos que agotaron sus intentos (botón de Configuración). @return int cuántos */
    public function reintentarAgotados(): int
    {
        $st = $this->db->prepare('UPDATE wa_cola SET intentos = 0, reclamado_at = NULL WHERE procesado_at IS NULL AND intentos >= :max');
        $st->bindValue(':max', self::MAX_INTENTOS, PDO::PARAM_INT);
        $st->execute();
        return $st->rowCount();
    }

    /** Limpieza para el cron: avisos ya procesados hace más de 14 días y estados sueltos de más de 3 días. */
    public function limpiar(): void
    {
        $this->db->exec('DELETE FROM wa_cola WHERE procesado_at IS NOT NULL AND procesado_at < (NOW() - INTERVAL 14 DAY)');
        $this->db->exec('DELETE FROM wa_estados_sueltos WHERE guardado_at < (NOW() - INTERVAL 3 DAY)');
    }

    /** Para la pantalla de Configuración: cómo va el webhook. */
    public function resumen(): array
    {
        $r = $this->db->query(
            'SELECT MAX(recibido_at) AS ultimo,
                    SUM(procesado_at IS NULL AND intentos < ' . self::MAX_INTENTOS . ') AS pendientes,
                    SUM(procesado_at IS NULL AND intentos >= ' . self::MAX_INTENTOS . ') AS agotados
               FROM wa_cola'
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        $m = (int)$this->db->query('SELECT COUNT(*) FROM wa_mensajes')->fetchColumn();
        return [
            'ultimo'     => $r['ultimo'] ?? null,
            'pendientes' => (int)($r['pendientes'] ?? 0),
            'agotados'   => (int)($r['agotados'] ?? 0),
            'mensajes'   => $m,
        ];
    }

    // ── Procesar un aviso de Meta ─────────────────────────────────────────

    /**
     * @return string[] lo que se saltó por venir ilegible (para anotarlo); los fallos de base de datos se lanzan.
     */
    private function procesarAviso(array $aviso): array
    {
        $saltados = [];
        foreach (($aviso['entry'] ?? []) as $entrada) {
            foreach (($entrada['changes'] ?? []) as $cambio) {
                if (($cambio['field'] ?? '') !== 'messages') continue; // otros campos: se ignoran
                $v = $cambio['value'] ?? [];
                if (!is_array($v)) continue;

                // Nombre de perfil por wa_id (viene aparte de los mensajes).
                $perfiles = [];
                foreach (($v['contacts'] ?? []) as $c) {
                    if (!empty($c['wa_id'])) $perfiles[(string)$c['wa_id']] = (string)($c['profile']['name'] ?? '');
                }
                foreach (($v['messages'] ?? []) as $m) {
                    try {
                        if (!is_array($m)) throw new InvalidArgumentException('mensaje que no es un objeto');
                        $this->procesarMensaje($m, $perfiles);
                    } catch (InvalidArgumentException $e) {
                        $saltados[] = $e->getMessage();
                        error_log('WhatsappInbox: mensaje saltado: ' . $e->getMessage());
                    }
                }
                foreach (($v['statuses'] ?? []) as $s) {
                    if (is_array($s)) $this->procesarEstado($s); // un estado ilegible ya se ignora dentro
                }
            }
        }
        return $saltados;
    }

    private function procesarMensaje(array $m, array $perfiles): void
    {
        $wamid = trim((string)($m['id'] ?? ''));
        $waId  = preg_replace('/\D+/', '', (string)($m['from'] ?? ''));
        if ($wamid === '' || $waId === '' || strlen($waId) > 20 || strlen($wamid) > 128) {
            // Dato ilegible (no un fallo pasajero): se salta este mensaje sin perder el resto del aviso.
            throw new InvalidArgumentException('mensaje ' . ($wamid !== '' ? mb_substr($wamid, 0, 60) : 'sin id') . ' sin id o sin número de remitente');
        }
        $ts   = (int)($m['timestamp'] ?? 0);
        if ($ts <= 0) $ts = time();
        $d = $this->describir($m);

        $tel = ConsultaPedidos::normalizarTelefono($waId);
        $clienteId = $tel !== null ? $this->clientes->idPorTelefono($tel) : null;
        $ref = is_array($m['referral'] ?? null) ? $m['referral'] : null;

        $this->db->beginTransaction();

        // 1) Conversación (una por número)
        $up = $this->db->prepare(
            'INSERT INTO wa_conversaciones (negocio_id, wa_id, telefono, cliente_id, nombre_perfil)
             VALUES (:n, :w, :t, :c, :p)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id),
                cliente_id    = COALESCE(cliente_id, VALUES(cliente_id)),
                telefono      = COALESCE(telefono, VALUES(telefono)),
                nombre_perfil = IF(VALUES(nombre_perfil) <> \'\', VALUES(nombre_perfil), nombre_perfil)'
        );
        $up->execute([':n' => self::NEGOCIO, ':w' => $waId, ':t' => $tel, ':c' => $clienteId,
                      ':p' => mb_substr($perfiles[$waId] ?? '', 0, 150)]);
        $convId = (int)$this->db->lastInsertId();

        // 2) Mensaje (único por wamid)
        $ins = $this->db->prepare(
            'INSERT IGNORE INTO wa_mensajes
                (conversacion_id, wamid, direccion, tipo, cuerpo, media_id, media_mime, media_nombre,
                 contexto_wamid, extra, estado, enviado_por, creado_at)
             VALUES (:c, :w, \'in\', :tipo, :cuerpo, :mid, :mime, :mnom, :ctx, :extra, \'received\', \'cliente\', FROM_UNIXTIME(:ts))'
        );
        $ins->execute([
            ':c' => $convId, ':w' => $wamid, ':tipo' => $d['tipo'], ':cuerpo' => $d['cuerpo'],
            ':mid' => $d['media_id'], ':mime' => $d['media_mime'], ':mnom' => $d['media_nombre'],
            ':ctx' => $d['contexto'], ':extra' => $d['extra'], ':ts' => $ts,
        ]);
        $nuevo = $ins->rowCount() === 1;

        // 3) Contadores y vista previa: solo si el mensaje era nuevo (un reenvío no cuenta dos veces)
        if ($nuevo) {
            if ($d['cuenta']) {
                $this->db->prepare(
                    'UPDATE wa_conversaciones SET
                        no_leidos = no_leidos + 1,
                        estado = \'abierta\',
                        ultimo_entrante_at = IF(ultimo_entrante_at IS NULL OR ultimo_entrante_at < FROM_UNIXTIME(:ts1), FROM_UNIXTIME(:ts2), ultimo_entrante_at),
                        ultimo_mensaje_texto = IF(ultimo_mensaje_at IS NULL OR ultimo_mensaje_at <= FROM_UNIXTIME(:ts3), :txt, ultimo_mensaje_texto),
                        ultimo_mensaje_dir   = IF(ultimo_mensaje_at IS NULL OR ultimo_mensaje_at <= FROM_UNIXTIME(:ts4), \'in\', ultimo_mensaje_dir),
                        ultimo_mensaje_at    = IF(ultimo_mensaje_at IS NULL OR ultimo_mensaje_at <= FROM_UNIXTIME(:ts5), FROM_UNIXTIME(:ts6), ultimo_mensaje_at)
                     WHERE id = :id'
                )->execute([':ts1' => $ts, ':ts2' => $ts, ':ts3' => $ts, ':ts4' => $ts, ':ts5' => $ts, ':ts6' => $ts,
                            ':txt' => $d['vista'], ':id' => $convId]);
            }
            // De qué anuncio vino el chat: se queda el PRIMERO.
            if ($ref !== null && (!empty($ref['source_id']) || !empty($ref['headline']))) {
                $this->db->prepare(
                    'UPDATE wa_conversaciones SET
                        referral_ad_id = :ad, referral_fuente = :f, referral_titulo = :t, referral_url = :u, referral_clid = :clid
                     WHERE id = :id AND referral_ad_id IS NULL AND referral_titulo IS NULL'
                )->execute([
                    ':ad' => $this->corto($ref['source_id'] ?? null, 64), ':f' => $this->corto($ref['source_type'] ?? null, 20),
                    ':t' => $this->corto($ref['headline'] ?? null, 255), ':u' => $this->corto($ref['source_url'] ?? null, 500),
                    ':clid' => $this->corto($ref['ctwa_clid'] ?? null, 255), ':id' => $convId,
                ]);
            }
        }
        $this->db->commit();
    }

    /**
     * Estado de un mensaje SALIENTE (sent / delivered / read / failed). Nunca baja el estado.
     * Si el mensaje todavía no está guardado, queda en wa_estados_sueltos.
     */
    private function procesarEstado(array $s): void
    {
        $wamid = trim((string)($s['id'] ?? ''));
        $estado = (string)($s['status'] ?? '');
        if ($wamid === '' || !in_array($estado, ['sent', 'delivered', 'read', 'failed'], true)) return;
        $ts = (int)($s['timestamp'] ?? 0) ?: time();

        $err = null;
        if ($estado === 'failed') {
            $e = $s['errors'][0] ?? [];
            $txt = trim((string)($e['title'] ?? $e['message'] ?? '')) ?: 'falló el envío';
            $cod = trim((string)($e['code'] ?? ''));
            $err = mb_substr($cod !== '' ? $cod . ': ' . $txt : $txt, 0, 250);
        }

        if ($estado === 'failed') {
            $cond = "estado IN ('pending','sent')";
        } else {
            $cond = "estado <> 'failed' AND FIELD(estado,'pending','sent','delivered','read') < FIELD(:e2,'pending','sent','delivered','read')";
        }
        $sql = "UPDATE wa_mensajes SET estado = :e, error = :err, estado_at = FROM_UNIXTIME(:ts)
                 WHERE wamid = :w AND direccion = 'out' AND $cond";
        $par = [':e' => $estado, ':err' => $err, ':ts' => $ts, ':w' => $wamid];
        if ($estado !== 'failed') $par[':e2'] = $estado;
        $u = $this->db->prepare($sql);
        $u->execute($par);
        if ($u->rowCount() > 0) return;

        // ¿No se actualizó porque el mensaje no existe aún, o porque ya tenía un estado igual o mejor?
        $ex = $this->db->prepare('SELECT 1 FROM wa_mensajes WHERE wamid = :w');
        $ex->execute([':w' => $wamid]);
        if ($ex->fetchColumn()) return;

        // Aún no existe: se guarda el mejor estado visto, para aplicarlo cuando el envío registre el mensaje.
        // Mismas reglas que la tabla principal: nada reemplaza a 'failed'; 'failed' solo reemplaza a 'sent'.
        // (MySQL aplica el SET en orden: error y ocurrio_at van antes que estado, con la condición sobre el estado viejo.)
        $cambia = "(estado <> 'failed' AND ((VALUES(estado) = 'failed' AND estado = 'sent')"
                . " OR (VALUES(estado) <> 'failed' AND FIELD(VALUES(estado),'sent','delivered','read') > FIELD(estado,'sent','delivered','read'))))";
        $this->db->prepare(
            "INSERT INTO wa_estados_sueltos (wamid, estado, error, ocurrio_at)
             VALUES (:w, :e, :err, FROM_UNIXTIME(:ts))
             ON DUPLICATE KEY UPDATE
                error      = IF($cambia, VALUES(error), error),
                ocurrio_at = IF($cambia, VALUES(ocurrio_at), ocurrio_at),
                estado     = IF($cambia, VALUES(estado), estado)"
        )->execute([':w' => $wamid, ':e' => $estado, ':err' => $err, ':ts' => $ts]);
    }

    /** Para el envío (fase siguiente): al registrar un mensaje saliente, aplica el estado que llegó antes. */
    public function aplicarEstadosSueltos(string $wamid): void
    {
        $s = $this->db->prepare('SELECT estado, error, UNIX_TIMESTAMP(ocurrio_at) AS ts FROM wa_estados_sueltos WHERE wamid = :w');
        $s->execute([':w' => $wamid]);
        $f = $s->fetch(PDO::FETCH_ASSOC);
        if (!$f) return;
        $this->procesarEstado(['id' => $wamid, 'status' => $f['estado'], 'timestamp' => $f['ts'],
                               'errors' => $f['error'] !== null ? [['title' => $f['error']]] : []]);
        $this->db->prepare('DELETE FROM wa_estados_sueltos WHERE wamid = :w')->execute([':w' => $wamid]);
    }

    // ── Interpretar un mensaje entrante ───────────────────────────────────

    /**
     * @return array{tipo:string, cuerpo:?string, vista:string, media_id:?string, media_mime:?string,
     *               media_nombre:?string, contexto:?string, extra:?string, cuenta:bool}
     */
    private function describir(array $m): array
    {
        $tipo = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($m['type'] ?? 'unknown'))) ?: 'unknown';
        $tipo = substr($tipo, 0, 30);
        $r = ['tipo' => $tipo, 'cuerpo' => null, 'vista' => '', 'media_id' => null, 'media_mime' => null,
              'media_nombre' => null, 'contexto' => null, 'extra' => null, 'cuenta' => true];
        if (!empty($m['context']['id'])) $r['contexto'] = $this->corto($m['context']['id'], 128);

        $extra = null;
        switch ($tipo) {
            case 'text':
                $r['cuerpo'] = $this->corto($m['text']['body'] ?? '', 4096);
                $r['vista']  = $r['cuerpo'];
                break;

            case 'image': case 'video': case 'audio': case 'document': case 'sticker':
                $x = is_array($m[$tipo] ?? null) ? $m[$tipo] : [];
                $r['media_id']     = $this->corto($x['id'] ?? null, 100);
                $r['media_mime']   = $this->corto($x['mime_type'] ?? null, 100);
                $r['media_nombre'] = $this->corto($x['filename'] ?? null, 255);
                $r['cuerpo']       = $this->corto($x['caption'] ?? null, 4096);
                if ($tipo === 'audio' && !empty($x['voice'])) $extra = ['voice' => true];
                $etq = ['image' => 'Foto', 'video' => 'Video', 'audio' => 'Audio', 'document' => 'Documento', 'sticker' => 'Sticker'][$tipo];
                $r['vista'] = $etq . ($r['cuerpo'] ? ': ' . $r['cuerpo'] : '');
                break;

            case 'interactive':
                $i = is_array($m['interactive'] ?? null) ? $m['interactive'] : [];
                $sub = (string)($i['type'] ?? '');
                $resp = is_array($i[$sub] ?? null) ? $i[$sub] : [];
                $r['cuerpo'] = $this->corto($resp['title'] ?? '', 1000);
                $r['vista']  = $r['cuerpo'];
                $extra = ['respuesta' => $sub, 'id' => $resp['id'] ?? null, 'descripcion' => $resp['description'] ?? null];
                break;

            case 'button': // respuesta a un botón de plantilla
                $b = is_array($m['button'] ?? null) ? $m['button'] : [];
                $r['cuerpo'] = $this->corto($b['text'] ?? '', 1000);
                $r['vista']  = $r['cuerpo'];
                $extra = ['payload' => $b['payload'] ?? null];
                break;

            case 'location':
                $l = is_array($m['location'] ?? null) ? $m['location'] : [];
                $r['cuerpo'] = $this->corto(($l['name'] ?? '') !== '' ? ($l['name'] . (!empty($l['address']) ? ' — ' . $l['address'] : '')) : ($l['address'] ?? ''), 1000);
                $r['vista']  = 'Ubicación' . ($r['cuerpo'] ? ': ' . $r['cuerpo'] : '');
                $extra = ['lat' => $l['latitude'] ?? null, 'lng' => $l['longitude'] ?? null];
                break;

            case 'contacts':
                $nombres = [];
                foreach (($m['contacts'] ?? []) as $c) $nombres[] = (string)($c['name']['formatted_name'] ?? '');
                $r['cuerpo'] = $this->corto(implode(', ', array_filter($nombres)), 1000);
                $r['vista']  = 'Contacto: ' . $r['cuerpo'];
                $extra = ['contactos' => $m['contacts'] ?? []];
                break;

            case 'reaction': // no es un mensaje nuevo: no suma sin leer, no cambia la vista previa ni la ventana de 24 h
                $x = is_array($m['reaction'] ?? null) ? $m['reaction'] : [];
                $r['cuerpo']   = $this->corto($x['emoji'] ?? '', 20);
                $r['contexto'] = $this->corto($x['message_id'] ?? null, 128);
                $r['cuenta']   = false;
                break;

            default: // order, system, unsupported, desconocidos: se guarda lo que llegó, sin romper nada
                $r['vista'] = $tipo === 'unsupported' ? 'Mensaje que WhatsApp no deja ver aquí' : 'Mensaje de tipo «' . $tipo . '»';
                $x = $m;
                unset($x['id'], $x['from'], $x['timestamp'], $x['type']);
                $extra = $x;
        }
        if ($extra !== null) {
            $j = json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $r['extra'] = ($j !== false && strlen($j) <= 8000) ? $j : null;
        }
        $r['vista'] = mb_substr((string)$r['vista'], 0, 255);
        return $r;
    }

    private function corto($v, int $max): ?string
    {
        if ($v === null) return null;
        $s = trim((string)$v);
        return $s === '' ? null : mb_substr($s, 0, $max);
    }
}
