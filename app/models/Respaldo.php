<?php

/**
 * Copia de seguridad de la base de datos, en un archivo .sql.gz que se descarga.
 *
 * Hecha en PHP puro (sin mysqldump ni exec, que el hosting puede bloquear) y en streaming: va escribiendo
 * mientras lee, así que no carga la base entera en memoria. El archivo trae, por cada tabla, DROP + CREATE +
 * los INSERT, y termina con la línea «-- Fin del respaldo»: si falta, la descarga se cortó y no sirve.
 *
 * ¡Ojo! El archivo incluye las claves y los tokens guardados en app_settings (hace falta para poder restaurar
 * todo): quien lo tenga puede usarlos. Se avisa en pantalla.
 */
class Respaldo extends Model
{
    private const FILAS_POR_INSERT = 200;

    /** Descarga el respaldo. No devuelve: escribe la respuesta HTTP y termina. */
    public function descargar(): void
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $nombre = 'respaldo-tienda-' . date('Ymd-His') . '.sql.gz';
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');

        $z = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $salida = function (string $texto, bool $fin = false) use ($z): void {
            $b = deflate_add($z, $texto, $fin ? ZLIB_FINISH : ZLIB_NO_FLUSH);
            if ($b !== '' && $b !== false) { echo $b; flush(); }
        };

        $buffered = $this->db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $completo = false;
        try {
            $salida($this->cabecera());
            $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            foreach ($this->tablas() as $t) {
                $this->volcarTabla($t, $salida);
            }
            $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $salida("SET FOREIGN_KEY_CHECKS=1;\n-- Fin del respaldo\n", true);
            $completo = true;
        } catch (\Throwable $e) {
            error_log('[Respaldo] ' . $e->getMessage());
            $salida("\n-- ERROR: el respaldo quedó incompleto.\n", true);
        } finally {
            $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
        if ($completo) {
            (new AppSettings())->set('respaldo_ultimo', date('Y-m-d H:i:s'));
        }
        exit;
    }

    private function cabecera(): string
    {
        $base = (string)$this->db->query('SELECT DATABASE()')->fetchColumn();
        return "-- Respaldo de la tienda\n-- Base: {$base}\n-- Fecha: " . date('Y-m-d H:i:s') . " (hora de Colombia)\n"
             . "-- Se restaura importando este archivo (descomprimido) en phpMyAdmin.\n\n"
             . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";
    }

    /** @return string[] */
    private function tablas(): array
    {
        $t = [];
        foreach ($this->db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $r) {
            $t[] = $r[0];
        }
        return $t;
    }

    private function volcarTabla(string $tabla, callable $salida): void
    {
        $q = '`' . str_replace('`', '``', $tabla) . '`';
        $crear = $this->db->query("SHOW CREATE TABLE {$q}")->fetch(PDO::FETCH_NUM);
        $salida("-- Tabla {$q}\nDROP TABLE IF EXISTS {$q};\n" . $crear[1] . ";\n\n");

        $res = $this->db->query("SELECT * FROM {$q}");
        $cols = null;
        $lote = [];
        while (($fila = $res->fetch(PDO::FETCH_NUM)) !== false) {
            if ($cols === null) {
                $nombres = [];
                for ($i = 0, $n = $res->columnCount(); $i < $n; $i++) {
                    $nombres[] = '`' . str_replace('`', '``', $res->getColumnMeta($i)['name']) . '`';
                }
                $cols = implode(',', $nombres);
            }
            $lote[] = '(' . implode(',', array_map([$this, 'valor'], $fila)) . ')';
            if (count($lote) >= self::FILAS_POR_INSERT) {
                $salida("INSERT INTO {$q} ({$cols}) VALUES\n" . implode(",\n", $lote) . ";\n");
                $lote = [];
            }
        }
        $res->closeCursor();
        if ($lote) {
            $salida("INSERT INTO {$q} ({$cols}) VALUES\n" . implode(",\n", $lote) . ";\n");
        }
        $salida("\n");
    }

    /** @param mixed $v */
    private function valor($v): string
    {
        if ($v === null) return 'NULL';
        if (is_int($v) || is_float($v)) return (string)$v;
        $v = (string)$v;
        if ($v !== '' && !mb_check_encoding($v, 'UTF-8')) return '0x' . bin2hex($v); // binarios (blob)
        return $this->db->quote($v);
    }
}
