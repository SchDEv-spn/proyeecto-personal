<?php

/**
 * Datos de conexión con la API oficial de WhatsApp (Meta) — fase 2 del CRM.
 *
 * Todo vive en app_settings (mismo lugar que los tokens de Facebook y Telegram),
 * nunca en el código ni en el chat. Este modelo SOLO guarda, lee y comprueba la
 * conexión; enviar y recibir mensajes se programa en la fase 2.
 *
 *  - Visibles (no son secretos, se muestran completos): wa_phone_number_id,
 *    wa_waba_id, wa_app_id.
 *  - Secretos (nunca se devuelven a la pantalla, solo «termina en …»):
 *    wa_token (token permanente del usuario del sistema) y wa_app_secret
 *    (firma del webhook).
 *  - wa_verify_token: texto que Meta devuelve al registrar el webhook. Lo genera
 *    el sistema (no hay que inventarlo) y se copia a Meta.
 */
class WhatsappConfig
{
    /** Versión de la API Graph de Meta. Revisar de vez en cuando: Meta retira versiones viejas. */
    public const GRAPH_VERSION = 'v23.0';
    private const GRAPH = 'https://graph.facebook.com/';
    /** Solo para las pruebas automáticas (apuntan a un Meta falso). En producción siempre null. */
    public static ?string $graphBase = null;

    public const VISIBLES  = ['wa_phone_number_id', 'wa_waba_id', 'wa_app_id'];
    public const SECRETAS  = ['wa_token', 'wa_app_secret'];
    private const VERIFY   = 'wa_verify_token';

    private AppSettings $s;

    public function __construct(?AppSettings $s = null)
    {
        $this->s = $s ?? new AppSettings();
    }

    // ── Lectura ───────────────────────────────────────────────────────────

    /** Para la pantalla: ids completos, secretos solo como «termina en …». */
    public function estado(): array
    {
        $out = [];
        foreach (self::VISIBLES as $k) {
            $v = (string)$this->s->get($k, '');
            $out[$k] = ['puesto' => $v !== '', 'valor' => $v];
        }
        foreach (self::SECRETAS as $k) {
            $v = (string)$this->s->get($k, '');
            $out[$k] = ['puesto' => $v !== '', 'termina' => $v !== '' ? substr($v, -4) : ''];
        }
        return $out;
    }

    /** Lo mínimo para enviar y recibir: número, cuenta, token y secreto. */
    public function completo(): bool
    {
        foreach (['wa_phone_number_id', 'wa_waba_id', 'wa_token', 'wa_app_secret'] as $k) {
            if (!$this->s->hasKey($k)) return false;
        }
        return true;
    }

    /** Qué datos faltan, en palabras del dueño. */
    public function faltan(): array
    {
        $nombres = [
            'wa_phone_number_id' => 'ID del número de teléfono',
            'wa_waba_id'         => 'ID de la cuenta de WhatsApp Business',
            'wa_token'           => 'Token permanente',
            'wa_app_secret'      => 'App Secret',
        ];
        $f = [];
        foreach ($nombres as $k => $n) {
            if (!$this->s->hasKey($k)) $f[] = $n;
        }
        return $f;
    }

    /** Credenciales completas para las fases siguientes (envío y webhook). Nunca a una vista. */
    public function credenciales(): array
    {
        return [
            'phone_number_id' => (string)$this->s->get('wa_phone_number_id', ''),
            'waba_id'         => (string)$this->s->get('wa_waba_id', ''),
            'app_id'          => (string)$this->s->get('wa_app_id', ''),
            'token'           => (string)$this->s->get('wa_token', ''),
            'app_secret'      => (string)$this->s->get('wa_app_secret', ''),
        ];
    }

    /** Texto de verificación del webhook; se crea la primera vez que se pide. */
    public function verifyToken(): string
    {
        $v = (string)$this->s->get(self::VERIFY, '');
        if ($v === '') {
            $v = bin2hex(random_bytes(16));
            $this->s->set(self::VERIFY, $v);
        }
        return $v;
    }

    public function regenerarVerifyToken(): string
    {
        $v = bin2hex(random_bytes(16));
        $this->s->set(self::VERIFY, $v);
        return $v;
    }

    // ── Escritura ─────────────────────────────────────────────────────────

    /**
     * Guarda solo lo que llegó con texto: un campo vacío NO borra lo ya guardado
     * (así el dueño cambia un dato sin tener que volver a pegar los demás).
     * @return array{guardados:string[], errores:string[]}
     */
    public function guardar(array $in): array
    {
        $reglas = [
            'wa_phone_number_id' => ['/^\d{5,25}$/',            'El ID del número de teléfono son solo dígitos (15 más o menos).'],
            'wa_waba_id'         => ['/^\d{5,25}$/',            'El ID de la cuenta de WhatsApp Business son solo dígitos.'],
            'wa_app_id'          => ['/^\d{5,25}$/',            'El ID de la app son solo dígitos.'],
            'wa_token'           => ['/^[A-Za-z0-9_\-\.]{30,600}$/', 'El token no parece completo: pégalo entero, sin espacios.'],
            'wa_app_secret'      => ['/^[A-Za-z0-9]{16,64}$/',  'El App Secret son letras y números (32 caracteres), sin espacios.'],
        ];
        $nombres = [
            'wa_phone_number_id' => 'ID del número de teléfono',
            'wa_waba_id'         => 'ID de la cuenta',
            'wa_app_id'          => 'ID de la app',
            'wa_token'           => 'Token',
            'wa_app_secret'      => 'App Secret',
        ];

        $guardados = [];
        $errores = [];
        foreach ($reglas as $k => [$patron, $msg]) {
            // Quita espacios y saltos de línea que se cuelan al copiar y pegar.
            $v = preg_replace('/\s+/', '', (string)($in[$k] ?? ''));
            if ($v === '') continue;
            if (!preg_match($patron, $v)) {
                $errores[] = $nombres[$k] . ': ' . $msg;
                continue;
            }
            $this->s->set($k, $v);
            // AppSettings::set falla en silencio si la tabla no existe: confirmar que quedó escrito.
            if ($this->s->get($k, '') !== $v) {
                $errores[] = $nombres[$k] . ': no se pudo guardar en la base de datos.';
                continue;
            }
            $guardados[] = $nombres[$k];
        }
        return ['guardados' => $guardados, 'errores' => $errores];
    }

    // ── Prueba de conexión ────────────────────────────────────────────────

    /**
     * Comprueba contra Meta lo que hay guardado. No envía ningún mensaje.
     * Cada comprobación: ['estado' => ok|error|aviso, 'titulo' => …, 'detalle' => …]
     */
    public function probar(): array
    {
        $c = $this->credenciales();
        $r = [];

        // 1) Token + número de teléfono
        if ($c['phone_number_id'] === '' || $c['token'] === '') {
            $r[] = ['estado' => 'aviso', 'titulo' => 'Número y token',
                    'detalle' => 'Faltan el ID del número o el token: guárdalos y vuelve a probar.'];
        } else {
            [$cod, $d, $err] = $this->graph($c['phone_number_id'], $c['token'],
                ['fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status']);
            if ($cod === 200 && isset($d['id'])) {
                $partes = [];
                if (!empty($d['display_phone_number'])) $partes[] = $d['display_phone_number'];
                if (!empty($d['verified_name']))        $partes[] = '«' . $d['verified_name'] . '»';
                if (!empty($d['quality_rating']))       $partes[] = 'calidad ' . $d['quality_rating'];
                $r[] = ['estado' => 'ok', 'titulo' => 'Número y token',
                        'detalle' => 'Meta los reconoce: ' . implode(' · ', $partes) . '.'];
            } else {
                $r[] = ['estado' => 'error', 'titulo' => 'Número y token',
                        'detalle' => $this->explicarError($cod, $d, $err, 'el token o el ID del número')];
            }
        }

        // 2) Cuenta de WhatsApp Business
        if ($c['waba_id'] === '' || $c['token'] === '') {
            $r[] = ['estado' => 'aviso', 'titulo' => 'Cuenta de WhatsApp Business',
                    'detalle' => 'Faltan el ID de la cuenta o el token.'];
        } else {
            [$cod, $d, $err] = $this->graph($c['waba_id'], $c['token'], ['fields' => 'name,currency']);
            if ($cod === 200 && isset($d['id'])) {
                $extra = !empty($d['currency']) ? ' · moneda ' . $d['currency'] : '';
                $r[] = ['estado' => 'ok', 'titulo' => 'Cuenta de WhatsApp Business',
                        'detalle' => 'Se puede leer la cuenta «' . ($d['name'] ?? $d['id']) . '»' . $extra . '.'];
            } else {
                $r[] = ['estado' => 'error', 'titulo' => 'Cuenta de WhatsApp Business',
                        'detalle' => $this->explicarError($cod, $d, $err, 'el ID de la cuenta o los permisos del token')];
            }
        }

        // 3) App Secret (se comprueba con el ID de la app)
        if ($c['app_secret'] === '') {
            $r[] = ['estado' => 'aviso', 'titulo' => 'App Secret',
                    'detalle' => 'Falta el App Secret. Sin él no se puede confirmar que los avisos vengan de Meta.'];
        } elseif ($c['app_id'] === '') {
            $r[] = ['estado' => 'aviso', 'titulo' => 'App Secret',
                    'detalle' => 'Guardado, pero sin el ID de la app no lo puedo comprobar. Pon el ID de la app y vuelve a probar.'];
        } else {
            [$cod, $d, $err] = $this->graph($c['app_id'], $c['app_id'] . '|' . $c['app_secret'], ['fields' => 'name']);
            if ($cod === 200 && isset($d['id'])) {
                $r[] = ['estado' => 'ok', 'titulo' => 'App Secret',
                        'detalle' => 'Correcto: coincide con la app «' . ($d['name'] ?? $d['id']) . '».'];
            } else {
                $r[] = ['estado' => 'error', 'titulo' => 'App Secret',
                        'detalle' => $this->explicarError($cod, $d, $err, 'el ID de la app o el App Secret')];
            }
        }

        // 4) ¿La app está suscrita a la cuenta? Sin esto Meta verifica el webhook pero no manda ningún mensaje.
        if ($c['waba_id'] === '' || $c['token'] === '') {
            $r[] = ['estado' => 'aviso', 'titulo' => 'Suscripción de la app a la cuenta',
                    'detalle' => 'Faltan el ID de la cuenta o el token.'];
        } else {
            [$cod, $d, $err] = $this->graph($c['waba_id'], $c['token'], [], 'GET', 'subscribed_apps');
            if ($cod === 200 && is_array($d) && isset($d['data'])) {
                $ids = [];
                foreach ($d['data'] as $x) $ids[] = (string)($x['whatsapp_business_api_data']['id'] ?? '');
                $ids = array_filter($ids);
                $suscrita = $c['app_id'] !== '' ? in_array($c['app_id'], $ids, true) : count($ids) > 0;
                $r[] = $suscrita
                    ? ['estado' => 'ok', 'titulo' => 'Suscripción de la app a la cuenta',
                       'detalle' => 'La app recibe los mensajes de esta cuenta.']
                    : ['estado' => 'aviso', 'titulo' => 'Suscripción de la app a la cuenta',
                       'detalle' => 'La app todavía NO está suscrita a la cuenta: pulsa «Suscribir la app» (si no, no llegará ningún mensaje).'];
            } else {
                $r[] = ['estado' => 'error', 'titulo' => 'Suscripción de la app a la cuenta',
                        'detalle' => $this->explicarError($cod, $d, $err, 'el ID de la cuenta o los permisos del token')];
            }
        }

        return $r;
    }

    /** Suscribe la app a la cuenta de WhatsApp Business para que Meta le mande los mensajes. @return array{ok:bool, error?:string} */
    public function suscribirApp(): array
    {
        $c = $this->credenciales();
        if ($c['waba_id'] === '' || $c['token'] === '') {
            return ['ok' => false, 'error' => 'Guarda primero el ID de la cuenta y el token.'];
        }
        [$cod, $d, $err] = $this->graph($c['waba_id'], $c['token'], [], 'POST', 'subscribed_apps');
        if ($cod === 200 && !empty($d['success'])) return ['ok' => true];
        return ['ok' => false, 'error' => $this->explicarError($cod, $d, $err, 'el ID de la cuenta o los permisos del token')];
    }

    /**
     * Llamada a la API con el token guardado, para el envío y la multimedia (fases 2 en adelante).
     * @return array{0:int,1:?array,2:string} [código HTTP, respuesta, error de red]
     */
    public function api(string $metodo, string $id, string $sub = '', ?array $json = null, array $query = []): array
    {
        $token = (string)$this->s->get('wa_token', '');
        if ($token === '') return [0, null, 'Falta el token de WhatsApp en Configuración.'];
        return $this->graph($id, $token, $query, $metodo, $sub, $json);
    }

    /** Mensaje entendible de un error de la API (nunca incluye el token). */
    public function textoError(int $cod, ?array $d, string $curlErr, string $causa = 'los datos de WhatsApp en Configuración'): string
    {
        return $this->explicarError($cod, $d, $curlErr, $causa);
    }

    /** Llamada a la API Graph con el token en la cabecera (nunca en la dirección). @return array{0:int,1:?array,2:string} */
    private function graph(string $id, string $token, array $query, string $metodo = 'GET', string $sub = '', ?array $json = null): array
    {
        if (!function_exists('curl_init')) return [0, null, 'Este servidor no tiene curl.'];
        $url = (self::$graphBase ?? self::GRAPH) . self::GRAPH_VERSION . '/' . rawurlencode($id)
             . ($sub !== '' ? '/' . rawurlencode($sub) : '') . ($query ? '?' . http_build_query($query) : '');
        $ch = curl_init($url);
        $cab = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($json !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $cab[] = 'Content-Type: application/json';
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, '');
            }
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $cab,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $resp = curl_exec($ch);
        $cod  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        unset($ch);
        $d = is_string($resp) ? json_decode($resp, true) : null;
        return [$cod, is_array($d) ? $d : null, (string)$err];
    }

    /** Mensaje entendible; nunca incluye el token. */
    private function explicarError(int $cod, ?array $d, string $curlErr, string $causa): string
    {
        if ($cod === 0) {
            return 'No pude hablar con Meta' . ($curlErr !== '' ? ' (' . $curlErr . ')' : '') . '. Intenta de nuevo en un momento.';
        }
        $e    = $d['error'] ?? [];
        $meta = trim((string)($e['message'] ?? ''));
        $code = (int)($e['code'] ?? 0);
        if ($code === 190) {
            return 'Meta rechazó el token (vencido o mal copiado). Genera uno nuevo en el paso 6 de la guía.';
        }
        if ($code === 100 || $code === 803) {
            return 'Meta no encuentra ese ID o no tiene permiso para verlo. Revisa ' . $causa . '.';
        }
        if ($code === 10 || $code === 200) {
            return 'El token no tiene permiso para esto: en el usuario del sistema asigna la cuenta de WhatsApp y marca los dos permisos.';
        }
        $meta = preg_replace('/(EAA|[A-Za-z0-9]{40,})[A-Za-z0-9_\-\.]*/', '…', $meta);
        return 'Meta respondió con un error' . ($meta !== '' ? ': ' . mb_substr($meta, 0, 160) : ' (código ' . $cod . ')') . '. Revisa ' . $causa . '.';
    }
}
