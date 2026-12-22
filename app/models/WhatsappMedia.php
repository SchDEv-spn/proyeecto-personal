<?php

/**
 * Fotos, audios, videos y documentos que mandan los clientes por WhatsApp.
 *
 * Se descargan la PRIMERA vez que alguien los abre en la bandeja (Meta conserva el archivo ~30 días
 * por su media_id) y se guardan en una carpeta PRIVADA:
 *  - Hostinger: ~/wa_media (hermana de ~/uploads, que serve-upload.php sí publica: ahí NO van).
 *  - Local: storage/wa_media del proyecto, con un .htaccess que niega todo acceso directo.
 * Solo se entregan por AdminBandejaController::media(), que exige sesión.
 */
class WhatsappMedia extends Model
{
    /** Tope de descarga: WhatsApp permite documentos de hasta 100 MB; en la bandeja no hacen falta tan grandes. */
    public const MAX_BYTES = 26214400;

    private const EXT = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr',
        'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
        'application/pdf' => 'pdf', 'text/plain' => 'txt',
        'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt', 'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];
    /** Lo que el navegador puede mostrar dentro de la página sin riesgo; lo demás se descarga. */
    private const EN_LINEA = ['image/jpeg', 'image/png', 'image/webp', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/aac',
                              'video/mp4', 'video/3gpp', 'application/pdf'];

    /** Carpeta privada donde viven los archivos. */
    public static function carpeta(): string
    {
        $doc = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        if ($doc !== '') {
            $casa = dirname($doc, 3);
            if (is_dir($casa . '/uploads')) return $casa . '/wa_media'; // Hostinger (misma regla que serve-upload.php)
        }
        $local = dirname(__DIR__, 2) . '/storage/wa_media';
        if (!is_dir($local)) @mkdir($local, 0750, true);
        $ht = dirname($local) . '/.htaccess';
        if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
        return $local;
    }

    /** Mensaje con multimedia de la bandeja, o null. */
    public function mensaje(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT m.id, m.media_id, m.media_mime, m.media_nombre, m.media_ruta, m.tipo
               FROM wa_mensajes m JOIN wa_conversaciones c ON c.id = m.conversacion_id
              WHERE m.id = :id AND c.negocio_id = :neg AND m.media_id IS NOT NULL"
        );
        $st->execute([':id' => $id, ':neg' => WhatsappInbox::NEGOCIO]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        return $m ?: null;
    }

    /**
     * Ruta del archivo en disco; lo descarga de Meta si todavía no está.
     * @return array{ok:bool, ruta?:string, mime?:string, error?:string}
     */
    public function asegurar(array $m): array
    {
        $base = self::carpeta();
        if (!empty($m['media_ruta'])) {
            $ruta = $base . '/' . $m['media_ruta'];
            if (is_file($ruta)) return ['ok' => true, 'ruta' => $ruta, 'mime' => (string)$m['media_mime']];
        }

        $cfg = new WhatsappConfig();
        // 1) Meta da una dirección temporal (vence en minutos) para ese media_id.
        [$cod, $d, $err] = $cfg->api('GET', (string)$m['media_id']);
        $url = (string)($d['url'] ?? '');
        if ($cod !== 200 || $url === '') {
            return ['ok' => false, 'error' => $cod === 404 || (int)($d['error']['code'] ?? 0) === 100
                ? 'Meta ya no tiene este archivo (los guarda unos 30 días).' : $cfg->textoError($cod, $d, $err)];
        }
        if (!$this->urlDeMeta($url)) return ['ok' => false, 'error' => 'Meta devolvió una dirección inesperada.'];
        if (!empty($d['file_size']) && (int)$d['file_size'] > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'El archivo es muy grande para la bandeja (más de 25 MB).'];
        }
        $mime = $this->mimeLimpio((string)($d['mime_type'] ?? $m['media_mime'] ?? ''));

        // 2) Descargar con el token (la dirección sola no basta) a un archivo temporal.
        $rel = date('Y/m') . '/' . (int)$m['id'] . '_' . bin2hex(random_bytes(6)) . '.' . (self::EXT[$mime] ?? 'bin');
        $dest = $base . '/' . $rel;
        if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0750, true)) {
            return ['ok' => false, 'error' => 'No se pudo crear la carpeta privada de archivos.'];
        }
        $tmp = $dest . '.part';
        $res = $this->descargar($url, $tmp);
        if (!$res['ok']) { @unlink($tmp); return $res; }
        if (!@rename($tmp, $dest)) { @unlink($tmp); return ['ok' => false, 'error' => 'No se pudo guardar el archivo.']; }

        $this->db->prepare('UPDATE wa_mensajes SET media_ruta = :r, media_mime = :m WHERE id = :id')
            ->execute([':r' => $rel, ':m' => $mime, ':id' => (int)$m['id']]);
        return ['ok' => true, 'ruta' => $dest, 'mime' => $mime];
    }

    /** Entrega el archivo al navegador (con rangos, para que el audio y el video se puedan adelantar). */
    public static function servir(string $ruta, string $mime, ?string $nombre): void
    {
        $mime = in_array($mime, self::EN_LINEA, true) ? $mime : 'application/octet-stream';
        $tam = (int)filesize($ruta);
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        // El visor de PDF de Chrome no funciona con «sandbox»; el resto se abre aislado por si acaso.
        if ($mime !== 'application/pdf') {
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
        }
        header('Cache-Control: private, max-age=86400');
        header('Accept-Ranges: bytes');
        $nom = preg_replace('/[^\w.\- ]+/u', '_', (string)($nombre ?: basename($ruta)));
        header('Content-Disposition: ' . ($mime === 'application/octet-stream' ? 'attachment' : 'inline')
            . '; filename="' . str_replace('"', '', $nom) . '"');

        $ini = 0; $fin = $tam - 1;
        if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $r) && $tam > 0) {
            if ($r[1] === '' && $r[2] !== '') { $ini = max(0, $tam - (int)$r[2]); }
            else { $ini = (int)$r[1]; if ($r[2] !== '') $fin = min($fin, (int)$r[2]); }
            if ($ini > $fin || $ini >= $tam) { http_response_code(416); header("Content-Range: bytes */$tam"); return; }
            http_response_code(206);
            header("Content-Range: bytes $ini-$fin/$tam");
        }
        header('Content-Length: ' . ($fin - $ini + 1));
        $f = fopen($ruta, 'rb');
        if ($f === false) return;
        fseek($f, $ini);
        $falta = $fin - $ini + 1;
        while ($falta > 0 && !feof($f)) {
            $trozo = fread($f, (int)min(65536, $falta));
            if ($trozo === false) break;
            echo $trozo;
            $falta -= strlen($trozo);
        }
        fclose($f);
    }

    /** @return array{ok:bool, error?:string} */
    private function descargar(string $url, string $destino): array
    {
        $token = (new WhatsappConfig())->credenciales()['token'];
        $fh = @fopen($destino, 'wb');
        if ($fh === false) return ['ok' => false, 'error' => 'No se pudo escribir el archivo.'];
        $ch = curl_init($url);
        $bytes = 0;
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_WRITEFUNCTION  => function ($ch, $datos) use ($fh, &$bytes) {
                $bytes += strlen($datos);
                if ($bytes > self::MAX_BYTES) return 0; // corta la descarga
                return fwrite($fh, $datos);
            },
        ]);
        $ok = curl_exec($ch);
        $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        fclose($fh);
        if ($bytes > self::MAX_BYTES) return ['ok' => false, 'error' => 'El archivo es muy grande para la bandeja (más de 25 MB).'];
        if ($ok === false || $cod !== 200 || $bytes === 0) return ['ok' => false, 'error' => 'No se pudo descargar el archivo de Meta (código ' . $cod . ').'];
        return ['ok' => true];
    }

    /** Solo se descarga de servidores de Meta (o del Meta falso de las pruebas). */
    private function urlDeMeta(string $url): bool
    {
        $p = parse_url($url);
        $host = strtolower((string)($p['host'] ?? ''));
        if (WhatsappConfig::$graphBase !== null) {
            $prueba = strtolower((string)parse_url(WhatsappConfig::$graphBase, PHP_URL_HOST));
            if ($host === $prueba) return true;
        }
        if (($p['scheme'] ?? '') !== 'https') return false;
        foreach (['fbsbx.com', 'facebook.com', 'fbcdn.net', 'whatsapp.net'] as $dom) {
            if ($host === $dom || substr($host, -strlen('.' . $dom)) === '.' . $dom) return true;
        }
        return false;
    }

    private function mimeLimpio(string $mime): string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        return preg_match('#^[a-z0-9.+\-]+/[a-z0-9.+\-]+$#', $mime) ? $mime : 'application/octet-stream';
    }
}
