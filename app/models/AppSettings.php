<?php

class AppSettings extends Model
{
    public function get(string $key, ?string $default = null): ?string
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT value FROM app_settings WHERE `key` = ? LIMIT 1'
            );
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return ($row !== false) ? $row['value'] : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function set(string $key, ?string $value): void
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO app_settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = NOW()'
            );
            $stmt->execute([$key, $value]);
        } catch (\Throwable $e) {
            // tabla no existe aún — silencioso hasta que se corra la migración
        }
    }

    /** Cuándo se guardó por última vez (updated_at), o null si no hay dato. */
    public function fecha(string $key): ?string
    {
        try {
            $stmt = $this->db->prepare('SELECT updated_at FROM app_settings WHERE `key` = ? AND value IS NOT NULL AND value != "" LIMIT 1');
            $stmt->execute([$key]);
            $f = $stmt->fetchColumn();
            return $f ? (string)$f : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** ¿La base contesta? */
    public function responde(): bool
    {
        try {
            return (bool)$this->db->query('SELECT 1')->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function hasKey(string $key): bool
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM app_settings WHERE `key` = ? AND value IS NOT NULL AND value != "" LIMIT 1'
            );
            $stmt->execute([$key]);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
