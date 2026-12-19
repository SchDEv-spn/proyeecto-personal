<?php

/**
 * Las fotos y el video que el dueño le agrega a cada producto del club, además de la foto principal.
 * Cada puesto es una fila: 1 a 3 son fotos y 4 es el video (con su portada y su duración).
 */
class ClubMedios extends Model
{
    public const FOTOS = 3;
    public const VIDEO = 4;
    private const TOPE_VIDEO = 20 * 1024 * 1024;
    private const TOPE_FOTO  = 10 * 1024 * 1024;
    private const TIPOS_FOTO  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const TIPOS_VIDEO = ['video/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'];

    private static bool $listo = false;

    public function __construct()
    {
        parent::__construct();
        if (self::$listo) return;
        self::$listo = true;
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS club_medios (
                producto_id INT NOT NULL,
                puesto      TINYINT NOT NULL,
                archivo     VARCHAR(120) NOT NULL,
                portada     VARCHAR(120) NOT NULL DEFAULT '',
                segundos    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (producto_id, puesto)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /** Lo que puede pesar un archivo aquí: nuestro tope, o el del servidor si es menor. */
    public static function tope(bool $video): int
    {
        $tope = $video ? self::TOPE_VIDEO : self::TOPE_FOTO;
        $l = limites_subida();
        if ($l['archivo'] > 0) $tope = min($tope, $l['archivo']);
        if ($l['envio'] > 0)   $tope = min($tope, max(1048576, $l['envio'] - 524288)); // la portada viaja en el mismo envío
        return $tope;
    }

    /** @return array<int, array{url: string, portada: string, segundos: int}>  por puesto */
    public function de(int $producto): array
    {
        $stmt = $this->db->prepare('SELECT * FROM club_medios WHERE producto_id = ? ORDER BY puesto');
        $stmt->execute([$producto]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $out[(int)$m['puesto']] = ['url' => self::url($m['archivo']), 'portada' => self::url($m['portada']), 'segundos' => (int)$m['segundos']];
        }
        return $out;
    }

    /** @return array<int, array{fotos: string[], video: ?string}>  por producto, solo los que tienen algo; video = su portada ('' si no tiene) */
    public function resumen(): array
    {
        $out = [];
        foreach ($this->db->query('SELECT producto_id, puesto, archivo, portada FROM club_medios ORDER BY producto_id, puesto')->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $id = (int)$f['producto_id'];
            $out[$id] ??= ['fotos' => [], 'video' => null];
            if ((int)$f['puesto'] === self::VIDEO) $out[$id]['video'] = self::url($f['portada']);
            else $out[$id]['fotos'][] = self::url($f['archivo']);
        }
        return $out;
    }

    /**
     * Pone (o cambia) lo de un puesto.
     * @param array $archivo       entrada de $_FILES
     * @param array|null $portada  cuadro del video que sacó el navegador; si no llega, se usa la foto principal
     * @throws InvalidArgumentException con el mensaje para el dueño
     */
    public function poner(int $producto, int $puesto, array $archivo, ?array $portada = null, int $segundos = 0): void
    {
        if ($puesto < 1 || $puesto > self::VIDEO) throw new InvalidArgumentException('Ese espacio no existe.');
        $video  = $puesto === self::VIDEO;
        $cosa   = $video ? 'El video' : 'La foto';
        $tope   = self::tope($video);
        $codigo = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($codigo === UPLOAD_ERR_NO_FILE) throw new InvalidArgumentException($video ? 'Escoge un video.' : 'Escoge una foto.');
        if (in_array($codigo, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int)($archivo['size'] ?? 0) > $tope) {
            throw new InvalidArgumentException($cosa . ' pesa demasiado. Puede pesar hasta ' . tamano_legible($tope) . '.');
        }
        if ($codigo !== UPLOAD_ERR_OK) throw new InvalidArgumentException($cosa . ' no terminó de subir. Intenta otra vez.');

        $tmp = (string)$archivo['tmp_name'];
        $ext = self::extension($tmp, $video);
        if ($ext === '') throw new InvalidArgumentException($video ? 'El video debe ser MP4, MOV o WEBM.' : 'La foto debe ser JPG, PNG o WEBP.');

        $dir    = dir_subidas('productos');
        $nombre = 'club_' . $producto . '_' . $puesto;
        $poster = '';
        if ($video) {
            $nuevo = $nombre . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
            if (!move_uploaded_file($tmp, $dir . $nuevo)) $nuevo = null;
            if ($nuevo && $portada && ($portada['error'] ?? 1) === UPLOAD_ERR_OK && (int)$portada['size'] <= 2097152
                && self::extension((string)$portada['tmp_name'], false) === 'jpg') {
                $poster = (string)guardar_foto_subida($portada['tmp_name'], $dir, $nombre, 'jpg', 1000);
            }
        } else {
            $nuevo = guardar_foto_subida($tmp, $dir, $nombre, $ext, 1200);
        }
        if (!$nuevo) throw new InvalidArgumentException($cosa . ' no se pudo guardar. Intenta otra vez.');

        $antes = $this->archivos($producto, $puesto);
        $this->db->prepare('REPLACE INTO club_medios (producto_id, puesto, archivo, portada, segundos) VALUES (?, ?, ?, ?, ?)')
            ->execute([$producto, $puesto, $nuevo, $poster, $video ? max(0, min(36000, $segundos)) : 0]);
        self::borrar($antes);
    }

    public function quitar(int $producto, int $puesto): void
    {
        $antes = $this->archivos($producto, $puesto);
        $this->db->prepare('DELETE FROM club_medios WHERE producto_id = ? AND puesto = ?')->execute([$producto, $puesto]);
        self::borrar($antes);
    }

    private function archivos(int $producto, int $puesto): array
    {
        $stmt = $this->db->prepare('SELECT archivo, portada FROM club_medios WHERE producto_id = ? AND puesto = ?');
        $stmt->execute([$producto, $puesto]);
        return array_values($stmt->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    /** Los nombres los pone siempre poner(), así que solo se borran archivos de aquí. */
    private static function borrar(array $nombres): void
    {
        foreach ($nombres as $n) {
            if (preg_match('/^club_[0-9_]+\.[a-z0-9]+$/', (string)$n)) @unlink(dir_subidas('productos') . $n);
        }
    }

    /** La extensión según el contenido, no según el nombre; '' si no se admite. */
    private static function extension(string $tmp, bool $video): string
    {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($video) return self::TIPOS_VIDEO[$mime] ?? '';
        return @getimagesize($tmp) === false ? '' : (self::TIPOS_FOTO[$mime] ?? '');
    }

    private static function url(string $archivo): string
    {
        return $archivo === '' ? '' : BASE_URL . '/public/uploads/productos/' . $archivo;
    }
}
