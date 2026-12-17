<?php

/**
 * Avisos al celular (Web Push) sin librerías: VAPID (RFC 8292) + cifrado del
 * contenido aes128gcm (RFC 8291), todo con la extensión openssl de PHP.
 *
 * El aviso viaja CIFRADO de punta a punta hacia el celular: ni Google ni
 * Apple ven el nombre del cliente. El navegador lo descifra con las claves que
 * generó al activar los avisos (p256dh + auth, guardadas en push_suscripciones).
 *
 * Las claves VAPID (la firma que dice «este servidor puede avisar a este
 * celular») se crean una sola vez y se guardan en app_settings, jamás en el repo.
 */
class WebPush
{
    /** Cuánto vive un aviso si el celular está apagado o sin datos (segundos). */
    private const TTL = 86400;

    /** Prefijo DER de una clave pública EC P-256 (SubjectPublicKeyInfo) — se le pega el punto de 65 bytes. */
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    // ---------------------------------------------------------------- utilidades

    public static function b64uEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $txt): string
    {
        $txt = strtr(trim($txt), '-_', '+/');
        $pad = strlen($txt) % 4;
        if ($pad) $txt .= str_repeat('=', 4 - $pad);
        $bin = base64_decode($txt, true);
        return $bin === false ? '' : $bin;
    }

    public static function disponible(): bool
    {
        return function_exists('openssl_pkey_new')
            && function_exists('openssl_pkey_derive')
            && function_exists('openssl_sign')
            && function_exists('hash_hkdf')
            && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

    // ---------------------------------------------------------------- claves

    /**
     * Clave EC P-256 nueva. En un Windows sin openssl.cnf en la ruta de fábrica (XAMPP local)
     * openssl_pkey_new falla, así que se reintenta con los openssl.cnf que suelen existir.
     * @return array{0:\OpenSSLAsymmetricKey,1:array}|null  [clave, opciones extra para openssl_pkey_export]
     */
    private static function nuevaClaveEc(): ?array
    {
        $base = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $k = openssl_pkey_new($base);
        if ($k) return [$k, []];
        foreach ([getenv('OPENSSL_CONF') ?: '', 'C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf', '/etc/ssl/openssl.cnf'] as $cnf) {
            if ($cnf === '' || !is_file($cnf)) continue;
            while (openssl_error_string() !== false) { /* vaciar la cola de errores */ }
            $k = openssl_pkey_new($base + ['config' => $cnf]);
            if ($k) return [$k, ['config' => $cnf]];
        }
        return null;
    }

    /**
     * Par de claves EC P-256 nuevo.
     * @return array{publica:string, privada_pem:string}|null  publica = punto de 65 bytes en base64url
     */
    public static function generarClaves(): ?array
    {
        $par = self::nuevaClaveEc();
        if (!$par) return null;
        [$k, $extra] = $par;
        $det = openssl_pkey_get_details($k);
        if (empty($det['ec']['x']) || empty($det['ec']['y'])) return null;
        if (!openssl_pkey_export($k, $pem, null, $extra)) return null;
        return [
            'publica'     => self::b64uEncode("\x04" . str_pad($det['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($det['ec']['y'], 32, "\0", STR_PAD_LEFT)),
            'privada_pem' => $pem,
        ];
    }

    /**
     * Claves VAPID del sitio. Se generan la primera vez que se piden y se guardan.
     * INSERT IGNORE: si dos peticiones llegan a la vez, gana una sola y las dos leen la misma.
     * @return array{publica:string, privada_pem:string}|null
     */
    public static function clavesVapid(): ?array
    {
        if (!self::disponible()) return null;
        $s = new AppSettings();
        $pub  = (string)$s->get('vapid_publica', '');
        $priv = (string)$s->get('vapid_privada', '');
        if ($pub !== '' && $priv !== '') return ['publica' => $pub, 'privada_pem' => $priv];

        $nuevas = self::generarClaves();
        if (!$nuevas) return null;
        try {
            $db = (new Database())->conn;
            $ins = $db->prepare('INSERT IGNORE INTO app_settings (`key`, `value`) VALUES (?, ?)');
            $ins->execute(['vapid_privada', $nuevas['privada_pem']]);
            $ins->execute(['vapid_publica', $nuevas['publica']]);
        } catch (\Throwable $e) {
            error_log('[WebPush] no se pudieron guardar las claves VAPID: ' . $e->getMessage());
            return null;
        }
        $pub  = (string)$s->get('vapid_publica', '');
        $priv = (string)$s->get('vapid_privada', '');
        return ($pub !== '' && $priv !== '') ? ['publica' => $pub, 'privada_pem' => $priv] : null;
    }

    // ---------------------------------------------------------------- VAPID (RFC 8292)

    /** JWT ES256 firmado con la clave VAPID. $audiencia = origen del servicio de avisos (https://fcm.googleapis.com). */
    public static function jwtVapid(string $audiencia, string $contacto, string $privadaPem, ?int $expira = null): ?string
    {
        $cab  = self::b64uEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $cuer = self::b64uEncode(json_encode(['aud' => $audiencia, 'exp' => $expira ?? (time() + 12 * 3600), 'sub' => $contacto]));
        $firma = '';
        if (!openssl_sign($cab . '.' . $cuer, $firma, $privadaPem, OPENSSL_ALGO_SHA256)) return null;
        $raw = self::derARaw($firma);
        return $raw === null ? null : $cab . '.' . $cuer . '.' . self::b64uEncode($raw);
    }

    /** Firma ECDSA en DER → R||S de 64 bytes (lo que pide JWT). */
    private static function derARaw(string $der): ?string
    {
        if (strlen($der) < 8 || $der[0] !== "\x30") return null;
        $i = 2;
        if (ord($der[1]) & 0x80) $i += ord($der[1]) & 0x7f;
        $partes = [];
        for ($n = 0; $n < 2; $n++) {
            if (!isset($der[$i + 1]) || $der[$i] !== "\x02") return null;
            $len = ord($der[$i + 1]);
            $v = substr($der, $i + 2, $len);
            $i += 2 + $len;
            $v = ltrim($v, "\0");
            if (strlen($v) > 32) return null;
            $partes[] = str_pad($v, 32, "\0", STR_PAD_LEFT);
        }
        return $partes[0] . $partes[1];
    }

    // ---------------------------------------------------------------- cifrado (RFC 8291)

    /** Clave pública P-256 (punto de 65 bytes) → recurso openssl. */
    private static function clavePublicaDesdePunto(string $punto)
    {
        if (strlen($punto) !== 65 || $punto[0] !== "\x04") return false;
        $der = hex2bin(self::SPKI_P256) . $punto;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return openssl_pkey_get_public($pem);
    }

    /**
     * Cuerpo cifrado listo para enviar (encabezado aes128gcm + datos).
     * @param string $p256dh  clave pública del celular, base64url (65 bytes)
     * @param string $auth    secreto de autenticación del celular, base64url (16 bytes)
     * @param string|null $saltFijo / $efimeraPem  solo para pruebas con valores conocidos
     */
    public static function cifrar(string $mensaje, string $p256dh, string $auth, ?string $saltFijo = null, ?string $efimeraPem = null): ?string
    {
        $uaPub  = self::b64uDecode($p256dh);
        $secAut = self::b64uDecode($auth);
        if (strlen($uaPub) !== 65 || strlen($secAut) < 8) return null;
        $uaKey = self::clavePublicaDesdePunto($uaPub);
        if (!$uaKey) return null;

        // Clave efímera de este mensaje
        if ($efimeraPem !== null) {
            $efi = openssl_pkey_get_private($efimeraPem);
        } else {
            $efi = (self::nuevaClaveEc() ?? [false])[0];
        }
        if (!$efi) return null;
        $det = openssl_pkey_get_details($efi);
        if (empty($det['ec']['x']) || empty($det['ec']['y'])) return null;
        $asPub = "\x04" . str_pad($det['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($det['ec']['y'], 32, "\0", STR_PAD_LEFT);

        $compartido = openssl_pkey_derive($uaKey, $efi, 32);
        if ($compartido === false) return null;

        $salt = $saltFijo ?? random_bytes(16);
        $ikm  = hash_hkdf('sha256', $compartido, 32, "WebPush: info\0" . $uaPub . $asPub, $secAut);
        $cek  = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $rs = 4096;
        if (strlen($mensaje) > $rs - 17 - 86) return null; // un solo registro; los avisos son cortos
        $tag = '';
        $cifrado = openssl_encrypt($mensaje . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cifrado === false) return null;

        return $salt . pack('N', $rs) . chr(65) . $asPub . $cifrado . $tag;
    }

    // ---------------------------------------------------------------- envío

    /**
     * Envía el mismo aviso a varios celulares a la vez.
     * @param array<int,array{id?:int,endpoint:string,p256dh:string,auth:string}> $subs
     * @return array<int|string,array{estado:string,http:int,detalle:string}> por clave de $subs;
     *         estado: 'ok' | 'caducada' (404/410: borrar) | 'error'
     */
    public static function enviar(array $subs, string $mensaje, int $ttl = self::TTL): array
    {
        $res = [];
        $claves = self::clavesVapid();
        if (!$claves) {
            foreach ($subs as $k => $_) $res[$k] = ['estado' => 'error', 'http' => 0, 'detalle' => 'sin claves VAPID / openssl'];
            return $res;
        }
        $contacto = self::contacto();
        $jwts = []; // un JWT por origen
        $mh = curl_multi_init();
        $hs = [];
        foreach ($subs as $k => $s) {
            $endpoint = (string)($s['endpoint'] ?? '');
            $partes = parse_url($endpoint);
            if (empty($partes['scheme']) || empty($partes['host'])) {
                $res[$k] = ['estado' => 'error', 'http' => 0, 'detalle' => 'dirección inválida'];
                continue;
            }
            $origen = $partes['scheme'] . '://' . $partes['host'] . (isset($partes['port']) ? ':' . $partes['port'] : '');
            if (!isset($jwts[$origen])) $jwts[$origen] = self::jwtVapid($origen, $contacto, $claves['privada_pem']);
            $cuerpo = self::cifrar($mensaje, (string)($s['p256dh'] ?? ''), (string)($s['auth'] ?? ''));
            if ($jwts[$origen] === null || $cuerpo === null) {
                $res[$k] = ['estado' => 'error', 'http' => 0, 'detalle' => 'no se pudo firmar o cifrar'];
                continue;
            }
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $cuerpo,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: vapid t=' . $jwts[$origen] . ', k=' . $claves['publica'],
                    'Content-Encoding: aes128gcm',
                    'Content-Type: application/octet-stream',
                    'Content-Length: ' . strlen($cuerpo),
                    'TTL: ' . $ttl,
                    'Urgency: high',
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            curl_multi_add_handle($mh, $ch);
            $hs[$k] = $ch;
        }

        if ($hs) {
            do {
                $estado = curl_multi_exec($mh, $activos);
                if ($activos) curl_multi_select($mh, 1.0);
            } while ($activos && $estado === CURLM_OK);

            foreach ($hs as $k => $ch) {
                $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $err  = curl_error($ch);
                $txt  = (string)curl_multi_getcontent($ch);
                if ($http >= 200 && $http < 300) {
                    $res[$k] = ['estado' => 'ok', 'http' => $http, 'detalle' => ''];
                } elseif ($http === 404 || $http === 410) {
                    $res[$k] = ['estado' => 'caducada', 'http' => $http, 'detalle' => ''];
                } else {
                    $res[$k] = ['estado' => 'error', 'http' => $http, 'detalle' => $err !== '' ? $err : mb_substr($txt, 0, 200)];
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
        }
        curl_multi_close($mh);
        return $res;
    }

    /** Quién firma los avisos (VAPID lo pide): la dirección https del propio sitio, nunca un correo personal. */
    private static function contacto(): string
    {
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:]+$/', $host)) $host = 'localhost';
        return 'https://' . $host;
    }
}
