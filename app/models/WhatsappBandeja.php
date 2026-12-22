<?php

/**
 * Bandeja de WhatsApp (fase 2): lo que lee la pantalla /AdminBandeja.
 * Los datos los escribe WhatsappInbox (webhook) y WhatsappEnvio (respuestas desde el panel).
 *
 * El cliente se busca por TELÉFONO al leer (no por cliente_id), porque el cliente puede crearse
 * después de que empezó el chat.
 */
class WhatsappBandeja extends Model
{
    public const FILTROS = ['todas', 'sin_responder', 'cerradas'];
    private const MENSAJES_POR_CHAT = 120;

    public function __construct()
    {
        parent::__construct();
        new WhatsappInbox(); // crea las tablas si faltan (no abre transacciones)
    }

    /** Para el globito del menú: chats abiertos con mensajes sin leer. Nunca rompe la página. */
    public static function chatsSinLeer(): int
    {
        try {
            $db = (new Database())->conn;
            return (int)$db->query("SELECT COUNT(*) FROM wa_conversaciones WHERE negocio_id = 1 AND estado = 'abierta' AND no_leidos > 0")->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function contadores(): array
    {
        $r = $this->db->query(
            "SELECT SUM(estado = 'abierta') AS todas,
                    SUM(estado = 'abierta' AND ultimo_mensaje_dir = 'in') AS sin_responder,
                    SUM(estado = 'cerrada') AS cerradas
               FROM wa_conversaciones WHERE negocio_id = " . WhatsappInbox::NEGOCIO
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['todas' => (int)($r['todas'] ?? 0), 'sin_responder' => (int)($r['sin_responder'] ?? 0), 'cerradas' => (int)($r['cerradas'] ?? 0)];
    }

    /** @return array<int, array<string, mixed>> */
    public function listar(string $filtro, string $q, int $limite = 80): array
    {
        $where = ['c.negocio_id = :neg'];
        $par = [':neg' => WhatsappInbox::NEGOCIO];
        if ($filtro === 'cerradas') {
            $where[] = "c.estado = 'cerrada'";
        } else {
            $where[] = "c.estado = 'abierta'";
            if ($filtro === 'sin_responder') $where[] = "c.ultimo_mensaje_dir = 'in'";
        }
        $q = trim($q);
        if ($q !== '') {
            $digitos = preg_replace('/\D+/', '', $q);
            $w = '(c.nombre_perfil LIKE :q1 OR cl.nombre LIKE :q2';
            $par[':q1'] = '%' . $q . '%';
            $par[':q2'] = '%' . $q . '%';
            if (strlen($digitos) >= 3) {
                $w .= ' OR c.wa_id LIKE :q3';
                $par[':q3'] = '%' . $digitos . '%';
            }
            $where[] = $w . ')';
        }
        $st = $this->db->prepare(
            'SELECT c.*, cl.id AS cli_id, cl.nombre AS cli_nombre, cl.riesgo AS cli_riesgo, cl.municipio AS cli_municipio,
                    COALESCE(GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), c.ultimo_entrante_at + INTERVAL 1 DAY)), 0) AS ventana_seg
               FROM wa_conversaciones c
               LEFT JOIN clientes cl ON cl.negocio_id = c.negocio_id AND cl.telefono = c.telefono
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY (c.ultimo_mensaje_at IS NULL), c.ultimo_mensaje_at DESC, c.id DESC
              LIMIT ' . max(1, min(200, $limite))
        );
        $st->execute($par);
        return array_map([$this, 'completar'], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Un chat con sus últimos mensajes (en orden) y el cliente, o null si no existe. */
    public function conversacion(int $id): ?array
    {
        $st = $this->db->prepare(
            'SELECT c.*, cl.id AS cli_id, cl.nombre AS cli_nombre, cl.riesgo AS cli_riesgo, cl.municipio AS cli_municipio,
                    COALESCE(GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), c.ultimo_entrante_at + INTERVAL 1 DAY)), 0) AS ventana_seg
               FROM wa_conversaciones c
               LEFT JOIN clientes cl ON cl.negocio_id = c.negocio_id AND cl.telefono = c.telefono
              WHERE c.id = :id AND c.negocio_id = :neg'
        );
        $st->execute([':id' => $id, ':neg' => WhatsappInbox::NEGOCIO]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!$c) return null;
        $c = $this->completar($c);

        $m = $this->db->prepare(
            'SELECT * FROM (
                SELECT id, wamid, direccion, tipo, cuerpo, media_id, media_mime, media_nombre, contexto_wamid, extra,
                       estado, error, enviado_por, creado_at
                  FROM wa_mensajes WHERE conversacion_id = :c
                 ORDER BY creado_at DESC, id DESC LIMIT ' . self::MENSAJES_POR_CHAT . '
             ) t ORDER BY creado_at, id'
        );
        $m->execute([':c' => $id]);
        $c['mensajes'] = $m->fetchAll(PDO::FETCH_ASSOC);
        $c['cliente'] = $c['cli_id'] ? (new Cliente())->porId((int)$c['cli_id']) : null;
        return $c;
    }

    /**
     * Firma corta de lo que se ve, para que la pantalla sepa si debe repintar sin pedir todo.
     * Usa cosas que SIEMPRE cambian con cada novedad (no horas, que repiten dentro del mismo segundo):
     * el último mensaje, los sin leer, cuántos chats hay abiertos/cerrados y el reparto de estados del chat abierto.
     */
    public function firma(?int $convId): string
    {
        $a = $this->db->query(
            "SELECT (SELECT COALESCE(MAX(id), 0) FROM wa_mensajes),
                    COALESCE(SUM(no_leidos), 0), SUM(estado = 'abierta'), SUM(estado = 'cerrada'), COUNT(*),
                    SUM(ultimo_mensaje_dir = 'out')
               FROM wa_conversaciones WHERE negocio_id = " . WhatsappInbox::NEGOCIO
        )->fetch(PDO::FETCH_NUM);
        $b = [];
        if ($convId) {
            $st = $this->db->prepare(
                "SELECT COUNT(*), SUM(estado = 'sent'), SUM(estado = 'delivered'), SUM(estado = 'read'), SUM(estado = 'failed')
                   FROM wa_mensajes WHERE conversacion_id = :c"
            );
            $st->execute([':c' => $convId]);
            $b = $st->fetch(PDO::FETCH_NUM);
            $v = $this->db->prepare('SELECT ultimo_entrante_at, estado FROM wa_conversaciones WHERE id = :c');
            $v->execute([':c' => $convId]);
            $b[] = $v->fetch(PDO::FETCH_NUM);
        }
        return substr(sha1(json_encode([$a, $b])), 0, 16);
    }

    public function marcarLeida(int $id): void
    {
        $this->db->prepare('UPDATE wa_conversaciones SET no_leidos = 0 WHERE id = :id AND no_leidos > 0')->execute([':id' => $id]);
    }

    public function cambiarEstado(int $id, string $estado): bool
    {
        if (!in_array($estado, ['abierta', 'cerrada'], true)) return false;
        $st = $this->db->prepare('UPDATE wa_conversaciones SET estado = :e WHERE id = :id AND negocio_id = :neg');
        $st->execute([':e' => $estado, ':id' => $id, ':neg' => WhatsappInbox::NEGOCIO]);
        return $st->rowCount() > 0;
    }

    /** Nombre para mostrar y ventana, iguales en la lista y en el chat. */
    private function completar(array $c): array
    {
        $nombre = trim((string)($c['cli_nombre'] ?? ''));
        if ($nombre === '') $nombre = trim((string)$c['nombre_perfil']);
        $c['nombre_mostrar'] = $nombre;
        $c['telefono_mostrar'] = $c['telefono']
            ? substr($c['telefono'], 0, 3) . ' ' . substr($c['telefono'], 3, 3) . ' ' . substr($c['telefono'], 6)
            : '+' . $c['wa_id'];
        if ($nombre === '') $c['nombre_mostrar'] = $c['telefono_mostrar'];
        // Calculada en la base (NOW() y la hora guardada están en la misma zona): no depende de la zona de PHP.
        $c['ventana'] = (int)($c['ventana_seg'] ?? 0);
        return $c;
    }
}
