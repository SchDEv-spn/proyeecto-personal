<?php

/**
 * Celulares (navegadores) que activaron los avisos de pedidos nuevos.
 * Una fila por navegador: la dirección de entrega que da el servicio de avisos del
 * navegador (endpoint) y las dos claves con las que se cifra cada aviso.
 */
class PushSuscripcion extends Model
{
    private static bool $tablaLista = false;

    public function __construct()
    {
        parent::__construct();
        $this->asegurarTabla();
    }

    private function asegurarTabla(): void
    {
        if (self::$tablaLista) return;
        self::$tablaLista = true;

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS push_suscripciones (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                usuario_id    INT NULL,
                endpoint      TEXT NOT NULL,
                endpoint_hash CHAR(64) NOT NULL,
                p256dh        VARCHAR(200) NOT NULL,
                auth          VARCHAR(100) NOT NULL,
                user_agent    VARCHAR(255) NOT NULL DEFAULT '',
                created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                ultimo_ok_at  TIMESTAMP NULL,
                UNIQUE KEY uq_push_endpoint (endpoint_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** Crea o actualiza (si el navegador renovó sus claves, la dirección es la misma). */
    public function guardar(?int $usuarioId, string $endpoint, string $p256dh, string $auth, string $userAgent = ''): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO push_suscripciones (usuario_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
            VALUES (:u, :e, :h, :p, :a, :ua)
            ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id), p256dh = VALUES(p256dh),
                                    auth = VALUES(auth), user_agent = VALUES(user_agent)
        ");
        return $stmt->execute([
            ':u'  => $usuarioId,
            ':e'  => $endpoint,
            ':h'  => self::hashEndpoint($endpoint),
            ':p'  => $p256dh,
            ':a'  => $auth,
            ':ua' => mb_substr($userAgent, 0, 255),
        ]);
    }

    public function eliminarPorEndpoint(string $endpoint): void
    {
        $stmt = $this->db->prepare('DELETE FROM push_suscripciones WHERE endpoint_hash = ?');
        $stmt->execute([self::hashEndpoint($endpoint)]);
    }

    public function eliminarPorId(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM push_suscripciones WHERE id = ?');
        $stmt->execute([$id]);
    }

    public function existe(string $endpoint): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM push_suscripciones WHERE endpoint_hash = ? LIMIT 1');
        $stmt->execute([self::hashEndpoint($endpoint)]);
        return (bool)$stmt->fetchColumn();
    }

    public function porEndpoint(string $endpoint): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM push_suscripciones WHERE endpoint_hash = ? LIMIT 1');
        $stmt->execute([self::hashEndpoint($endpoint)]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public function todas(): array
    {
        return $this->db->query('SELECT id, endpoint, p256dh, auth FROM push_suscripciones ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM push_suscripciones')->fetchColumn();
    }

    public function marcarOk(array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return;
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("UPDATE push_suscripciones SET ultimo_ok_at = NOW() WHERE id IN ($in)");
        $stmt->execute($ids);
    }
}
