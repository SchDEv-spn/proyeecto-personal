<?php

/**
 * Textos de la landing escritos por Claude con UN prompt maestro.
 *
 * Reemplaza a las cinco entradas sueltas del editor (brief, ángulos, landing en
 * tres lotes, sección, notas) por dos llamadas:
 *   1. estrategia(): público, dolor y 3 ángulos en una sola respuesta.
 *   2. landing():    todos los campos de una vez, con el mapa de venta.
 *
 * Tres reglas que el sistema viejo no tenía (decisión del dueño, 2026-12-14):
 *   - La prueba social NO se inventa: testimonios, chats y cifras salen solo de
 *     material real (lo que pega el dueño, o las entregas reales de Dropi). Sin
 *     material, la sección se apaga; la landing pública rellena los vacíos con
 *     textos de fábrica inventados, así que dejarlos vacíos no basta.
 *   - Cada sección tiene UNA tarea y cada argumento UNA casa (MAPA): el viejo
 *     escribía en lotes sin ver el resto y repetía "pagas al recibir" 6 veces.
 *   - Lo que se promete sale de la ficha del negocio. Un dato vacío no se
 *     menciona: antes el prompt traía "3-7 días" y "devoluciones" escritos a mano.
 *
 * Llamadas HTTP directas, como el resto del proyecto: no hay Composer y Hostinger
 * despliega con git push.
 */
class CopyLanding
{
    public const MODELO = 'claude-opus-5-5';

    private const API_URL     = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2026-10-21';

    /**
     * Mapa de venta: el recorrido del comprador que llega desde un anuncio de
     * Facebook o TikTok, y la única tarea de cada sección en ese recorrido.
     */
    public const MAPA = [
        'anuncios'        => 'Barra que corre arriba: hechos verificables de la ficha (envío, pago al recibir, oficina, cambios). Nada de escasez inventada.',
        'heroe'           => 'Primera pantalla: el dolor o su alivio en pocas palabras. Que el cliente piense "esto es lo que me pasa". No describe el producto.',
        'beneficios'      => 'Qué cambia en su vida cuando lo tiene. Consecuencias concretas, no características.',
        'galeria'         => 'Invitar a mirar de cerca: lo que ve es lo que llega.',
        'caracteristicas' => 'Por qué funciona: cada característica física unida al alivio que produce.',
        'como_funciona'   => 'Lo fácil que es: pide, le llega, paga al recibir. Tal cual la operación real de la ficha.',
        'porque'          => 'El párrafo que convence: problema, lo que le cuesta seguir así, la solución.',
        'comparativa'     => 'El antes y el después en escenas de su vida, no en datos técnicos.',
        'para_quien'      => 'Que se reconozca: a quién sí le sirve y a quién no.',
        'testimonios'     => 'Prueba de otros clientes. SOLO material real.',
        'whatsapp'        => 'Chats reales de clientes. SOLO material real.',
        'faq'             => 'Las dudas de quien nunca ha comprado por internet a una marca nueva, respondidas con los datos de la ficha.',
        'garantia'        => 'Riesgo cero, con la política real de la ficha.',
        'regalo'          => 'Nombrar el regalo que viene incluido.',
        'formulario'      => 'Quitar el último freno a quien ya decidió. Calma, sin urgencia.',
        'barra_fija'      => 'El botón fijo del celular: dos o tres palabras.',
    ];

    /**
     * Tabla de campos: clave => [sección, tarea, máximo de caracteres].
     * Es la única fuente: arma el molde que recibe Claude, valida y recorta su
     * respuesta. Solo están los campos que la landing pública pinta.
     */
    public const CAMPOS = [
        'announcement_item_1' => ['anuncios', 'Un hecho de la ficha. Puede abrir con UN emoji y un espacio (única zona con emoji).', 40],
        'announcement_item_2' => ['anuncios', 'Otro hecho distinto de la ficha.', 40],
        'announcement_item_3' => ['anuncios', 'Otro hecho distinto de la ficha.', 40],
        'announcement_item_4' => ['anuncios', 'Otro hecho distinto, o vacío si ya no hay más hechos reales.', 40],
        'announcement_item_5' => ['anuncios', 'Vacío, salvo que quede otro hecho real distinto.', 40],
        'announcement_item_6' => ['anuncios', 'Vacío, salvo que quede otro hecho real distinto.', 40],

        'hero_title'       => ['heroe', 'Titular: el dolor o su alivio. Máximo 8 palabras.', 60],
        'hero_subtitle'    => ['heroe', 'Una o dos frases que agitan ese dolor y prometen el alivio.', 150],
        'hero_button_text' => ['heroe', 'Botón: verbo + deseo, primera persona. Sin emoji ni flecha.', 30],
        'hero_note'        => ['heroe', 'Línea bajo el botón con la forma de pago real.', 60],
        'hero_trust_1'     => ['heroe', 'Sello corto 1: pago de la ficha.', 24],
        'hero_trust_2'     => ['heroe', 'Sello corto 2: envío de la ficha.', 24],
        'hero_trust_3'     => ['heroe', 'Sello corto 3: cambios o garantía de la ficha; si la ficha no los trae, la entrega en oficina.', 24],

        'benefits_eyebrow' => ['beneficios', 'Antetítulo: 2 a 4 palabras, sin punto.', 34],
        'benefits_title'   => ['beneficios', 'Título de la sección.', 60],
        'benefit_1'        => ['beneficios', 'Beneficio 1: una consecuencia concreta en su día.', 90],
        'benefit_2'        => ['beneficios', 'Beneficio 2, distinto.', 90],
        'benefit_3'        => ['beneficios', 'Beneficio 3, distinto.', 90],
        'benefit_4'        => ['beneficios', 'Beneficio 4, distinto.', 90],

        'gallery_eyebrow'    => ['galeria', 'Antetítulo: 2 a 4 palabras.', 34],
        'gallery_title'      => ['galeria', 'Invita a mirar de cerca. Nunca la palabra "Galería" sola.', 50],
        'cta_gallery_text'   => ['galeria', 'Una frase corta que empuja a pedir después de ver las fotos.', 90],
        'cta_gallery_button' => ['galeria', 'Botón: verbo + deseo. Sin emoji ni flecha.', 30],

        'caract_eyebrow'       => ['caracteristicas', 'Antetítulo: 2 a 4 palabras.', 34],
        'caract_section_title' => ['caracteristicas', 'Título de la sección.', 60],
        'caract1_title'        => ['caracteristicas', 'Característica 1 en pocas palabras.', 40],
        'caract1_text'         => ['caracteristicas', 'Qué alivio le da esa característica.', 140],
        'caract2_title'        => ['caracteristicas', 'Característica 2.', 40],
        'caract2_text'         => ['caracteristicas', 'Qué alivio le da.', 140],
        'caract3_title'        => ['caracteristicas', 'Característica 3.', 40],
        'caract3_text'         => ['caracteristicas', 'Qué alivio le da.', 140],
        'caract4_title'        => ['caracteristicas', 'Característica 4.', 40],
        'caract4_text'         => ['caracteristicas', 'Qué alivio le da.', 140],

        'cf_eyebrow'     => ['como_funciona', 'Antetítulo: 2 a 4 palabras.', 34],
        'cf_title'       => ['como_funciona', 'Título: lo fácil que es.', 60],
        'cf_step1_title' => ['como_funciona', 'Paso 1 (pedir).', 30],
        'cf_step1_desc'  => ['como_funciona', 'Cómo se pide, tal cual el formulario.', 120],
        'cf_step2_title' => ['como_funciona', 'Paso 2 (envío).', 30],
        'cf_step2_desc'  => ['como_funciona', 'Cómo le llega: confirmación y envío según la ficha. Sin tiempos si la ficha no los trae.', 120],
        'cf_step3_title' => ['como_funciona', 'Paso 3 (recibir y pagar).', 30],
        'cf_step3_desc'  => ['como_funciona', 'Recibe en casa u oficina y paga al recibir, según la ficha.', 120],

        'porque_eyebrow'    => ['porque', 'Antetítulo: 2 a 4 palabras.', 34],
        'porque_title'      => ['porque', 'Título de la sección.', 60],
        'porque_text'       => ['porque', 'Problema, lo que le cuesta seguir así, solución. El texto más persuasivo de la página.', 420],
        'porque_bullet1'    => ['porque', 'Razón corta 1.', 80],
        'porque_bullet2'    => ['porque', 'Razón corta 2.', 80],
        'porque_bullet3'    => ['porque', 'Razón corta 3.', 80],
        'cta_porque_text'   => ['porque', 'Una frase corta que empuja a pedir.', 90],
        'cta_porque_button' => ['porque', 'Botón: verbo + deseo.', 30],

        'comparison_eyebrow'       => ['comparativa', 'Antetítulo: 2 a 4 palabras.', 34],
        'comparison_title'         => ['comparativa', 'Título de la comparación.', 60],
        'comparison_label_without' => ['comparativa', 'Encabezado de la columna sin el producto.', 24],
        'comparison_label_with'    => ['comparativa', 'Encabezado de la columna con el producto.', 24],
        'comparison_1_without'     => ['comparativa', 'Escena 1 hoy, sin el producto.', 70],
        'comparison_1_with'        => ['comparativa', 'La misma escena 1 resuelta.', 70],
        'comparison_2_without'     => ['comparativa', 'Escena 2 sin el producto.', 70],
        'comparison_2_with'        => ['comparativa', 'Escena 2 resuelta.', 70],
        'comparison_3_without'     => ['comparativa', 'Escena 3 sin el producto.', 70],
        'comparison_3_with'        => ['comparativa', 'Escena 3 resuelta.', 70],
        'comparison_4_without'     => ['comparativa', 'Escena 4 sin el producto.', 70],
        'comparison_4_with'        => ['comparativa', 'Escena 4 resuelta.', 70],
        'comparison_5_without'     => ['comparativa', 'Escena 5 sin el producto.', 70],
        'comparison_5_with'        => ['comparativa', 'Escena 5 resuelta.', 70],

        'para_quien_eyebrow' => ['para_quien', 'Antetítulo: 2 a 4 palabras.', 34],
        'para_quien_title'   => ['para_quien', 'Título de la sección.', 50],
        'para_quien_si_1'    => ['para_quien', 'Es para ti si… (1).', 80],
        'para_quien_si_2'    => ['para_quien', 'Es para ti si… (2).', 80],
        'para_quien_si_3'    => ['para_quien', 'Es para ti si… (3).', 80],
        'para_quien_si_4'    => ['para_quien', 'Es para ti si… (4).', 80],
        'para_quien_no_1'    => ['para_quien', 'No es para ti si… (1).', 80],
        'para_quien_no_2'    => ['para_quien', 'No es para ti si… (2).', 80],
        'para_quien_no_3'    => ['para_quien', 'No es para ti si… (3).', 80],

        'testimonios_eyebrow' => ['testimonios', 'Antetítulo: 2 a 4 palabras.', 34],
        'testimonios_title'   => ['testimonios', 'Título de la sección.', 50],
        'test1_name'          => ['testimonios', 'Nombre como lo dio el cliente: nombre e inicial del apellido.', 30],
        'test1_city'          => ['testimonios', 'Municipio que dio el cliente, o vacío.', 30],
        'test1_text'          => ['testimonios', 'Lo que dijo el cliente: acortado y con ortografía corregida, sin cambiar lo que dice.', 170],
        'test2_name'          => ['testimonios', 'Igual que test1, o vacío si no hay un segundo testimonio real.', 30],
        'test2_city'          => ['testimonios', 'Municipio, o vacío.', 30],
        'test2_text'          => ['testimonios', 'Testimonio real 2, o vacío.', 170],
        'test3_name'          => ['testimonios', 'Nombre, o vacío si no hay un tercer testimonio real.', 30],
        'test3_city'          => ['testimonios', 'Municipio, o vacío.', 30],
        'test3_text'          => ['testimonios', 'Testimonio real 3, o vacío.', 170],

        'wa_eyebrow'     => ['whatsapp', 'Antetítulo: 2 a 4 palabras.', 34],
        'wa_title'       => ['whatsapp', 'Título de la sección de chats.', 60],
        'wa_subtitle'    => ['whatsapp', 'Una frase bajo el título.', 110],
        'wa_footer_note' => ['whatsapp', 'Nota al pie de los chats.', 90],
        'wa1_name'       => ['whatsapp', 'Nombre del contacto tal como sale en el chat real.', 30],
        'wa1_time'       => ['whatsapp', 'Hora del mensaje real (ej. 3:42 p. m.).', 12],
        'wa1_text'       => ['whatsapp', 'Mensaje real, tal cual (solo se corrige lo ilegible).', 200],
        'wa2_name'       => ['whatsapp', 'Chat real 2, o vacío.', 30],
        'wa2_time'       => ['whatsapp', 'Hora, o vacío.', 12],
        'wa2_text'       => ['whatsapp', 'Mensaje real 2, o vacío.', 200],
        'wa3_name'       => ['whatsapp', 'Chat real 3, o vacío.', 30],
        'wa3_time'       => ['whatsapp', 'Hora, o vacío.', 12],
        'wa3_text'       => ['whatsapp', 'Mensaje real 3, o vacío.', 200],
        'wa4_name'       => ['whatsapp', 'Chat real 4, o vacío.', 30],
        'wa4_time'       => ['whatsapp', 'Hora, o vacío.', 12],
        'wa4_text'       => ['whatsapp', 'Mensaje real 4, o vacío.', 200],
        'wa5_name'       => ['whatsapp', 'Chat real 5, o vacío.', 30],
        'wa5_time'       => ['whatsapp', 'Hora, o vacío.', 12],
        'wa5_text'       => ['whatsapp', 'Mensaje real 5, o vacío.', 200],
        'cta_wa_testimonios_button' => ['whatsapp', 'Botón después de los chats: verbo + deseo.', 30],

        'faq_eyebrow' => ['faq', 'Antetítulo: 2 a 4 palabras.', 34],
        'faq_title'   => ['faq', 'Título de la sección de preguntas.', 50],
        'faq1_q'      => ['faq', 'Pregunta sobre el pago.', 90],
        'faq1_a'      => ['faq', 'Respuesta con la forma de pago de la ficha.', 260],
        'faq2_q'      => ['faq', 'Pregunta sobre el envío o la entrega.', 90],
        'faq2_a'      => ['faq', 'Respuesta con envío, oficina y tiempos SOLO si la ficha los trae.', 260],
        'faq3_q'      => ['faq', 'Pregunta sobre qué pasa si no le gusta o llega mal.', 90],
        'faq3_a'      => ['faq', 'Respuesta con la política real de cambios/garantía; si la ficha no la trae, que escriba por WhatsApp.', 260],
        'faq4_q'      => ['faq', 'Duda frecuente sobre el producto mismo (uso, tamaño, material).', 90],
        'faq4_a'      => ['faq', 'Respuesta con la descripción del producto.', 260],
        'faq5_q'      => ['faq', 'La objeción principal del cliente.', 90],
        'faq5_a'      => ['faq', 'Respuesta que baja esa objeción con hechos.', 260],
        'faq6_q'      => ['faq', 'Otra duda real de quien compra por primera vez.', 90],
        'faq6_a'      => ['faq', 'Respuesta.', 260],
        'cta_faq_text'   => ['faq', 'Una frase corta: ya no quedan dudas.', 90],
        'cta_faq_button' => ['faq', 'Botón: verbo + deseo.', 30],

        'garantia_title' => ['garantia', 'Título de la garantía.', 60],
        'garantia_desc'  => ['garantia', 'La política real de la ficha, en palabras simples.', 260],
        'garantia_item1' => ['garantia', 'Punto 1 de la garantía (pago al recibir).', 70],
        'garantia_item2' => ['garantia', 'Punto 2 (envío de la ficha).', 70],
        'garantia_item3' => ['garantia', 'Punto 3 (cambios o garantía de la ficha, o vacío si no hay).', 70],
        'garantia_item4' => ['garantia', 'Punto 4 (atención por WhatsApp).', 70],

        'regalo_label' => ['regalo', 'Nombre del regalo incluido, o vacío si la ficha no trae regalo.', 60],

        'form_kicker'   => ['formulario', 'Línea corta sobre el formulario; puede quedar vacía.', 45],
        'form_title'    => ['formulario', 'Título del formulario: pedir + pagar al recibir.', 50],
        'form_subtitle' => ['formulario', 'Una frase que quita el último miedo; puede quedar vacía.', 100],

        'cta_sticky_mobile_text' => ['barra_fija', 'Dos o tres palabras.', 20],
    ];

    /** Secciones que solo se escriben con material real. */
    private const SECCIONES_PRUEBA = ['testimonios', 'whatsapp'];

    /** Frases de plantilla que no puede usar (ni sus variantes). */
    private const FRASES_PROHIBIDAS = [
        'descubre el secreto', 'no esperes más', 'lleva tu rutina al siguiente nivel',
        'eleva tu experiencia', 'la solución definitiva', 'dale un giro a tu vida',
        'revoluciona tu día', 'no te quedes sin el tuyo', 'calidad premium',
        'diseñado pensando en ti', 'lo que estabas buscando', 'hecho con amor',
        'transforma tu día a día', 'vive la diferencia', 'la mejor decisión que tomarás',
    ];

    /** Campos de la ficha del negocio (uno por línea en el editor). */
    public const NEGOCIO_DEFAULT = [
        'publico'        => 'Gente del campo y de municipios pequeños de Colombia. Compran desde el celular, entrando por anuncios de Facebook y TikTok.',
        'pago'           => 'Contraentrega: se paga al recibir, no se adelanta nada.',
        'envio'          => 'Envío gratis a toda Colombia.',
        'entrega'        => 'A domicilio, o en la oficina de Interrapidísimo más cercana para quien prefiere recogerlo.',
        'transportadoras'=> 'Interrapidísimo, Envía, Coordinadora.',
        'confirmacion'   => 'Antes de enviar se confirma el pedido por WhatsApp.',
        'tiempos'        => 'Unos 2 días en ciudades principales y hasta 4 días en municipios.',
        'cambios'        => '',
        'garantia'       => '1 año de garantía si el producto llega dañado o diferente a lo que pediste.',
        'otros'          => '',
    ];

    private AppSettings $settings;

    public function __construct()
    {
        $this->settings = new AppSettings();
    }

    // ── Datos ────────────────────────────────────────────────────────────────

    /** Ficha del negocio: global, se llena una vez. Lo vacío no se promete. */
    public function negocio(): array
    {
        $raw = $this->settings->get('landing_negocio', '');
        $d   = $raw ? json_decode($raw, true) : [];
        return array_replace(self::NEGOCIO_DEFAULT, is_array($d) ? array_intersect_key($d, self::NEGOCIO_DEFAULT) : []);
    }

    public function guardarNegocio(array $datos): void
    {
        // Solo cambia lo que llega: guardar un dato no puede borrar los demás.
        $limpio = $this->negocio();
        foreach (array_keys(self::NEGOCIO_DEFAULT) as $k) {
            if (array_key_exists($k, $datos)) $limpio[$k] = mb_substr(trim((string)$datos[$k]), 0, 600);
        }
        $this->settings->set('landing_negocio', json_encode($limpio, JSON_UNESCAPED_UNICODE));
    }

    /** Material real de un producto: reseñas y chats que pegó el dueño, y el regalo. */
    public function material(int $productoId): array
    {
        $raw = $productoId > 0 ? $this->settings->get('landing_material_' . $productoId, '') : '';
        $d   = $raw ? json_decode($raw, true) : [];
        return array_replace(['resenas' => '', 'chats' => '', 'regalo' => ''], is_array($d) ? $d : []);
    }

    public function guardarMaterial(int $productoId, array $datos): void
    {
        if ($productoId <= 0 || !$datos) return;
        $actual = $this->material($productoId);
        foreach (['resenas' => 6000, 'chats' => 6000, 'regalo' => 200] as $k => $max) {
            if (array_key_exists($k, $datos)) $actual[$k] = mb_substr(trim((string)$datos[$k]), 0, $max);
        }
        $this->settings->set('landing_material_' . $productoId, json_encode($actual, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Cifras reales de la tienda: pedidos entregados según Dropi. Si la tabla no
     * existe o no hay suficientes, no hay cifra (nunca se redondea hacia arriba).
     */
    public function entregasReales(): int
    {
        try {
            $db = (new Database())->conn;
            return (int)$db->query("SELECT COUNT(*) FROM dropi_ordenes WHERE estado = 'entregado'")->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    // ── Llamadas ─────────────────────────────────────────────────────────────

    /**
     * Estrategia: público, dolor y tres ángulos en una sola respuesta.
     * @return array{ok: bool, estrategia?: array, error?: string}
     */
    public function estrategia(string $apiKey, array $producto): array
    {
        $esquema = $this->objeto([
            'publico'         => 'Público concreto en una frase: quién, edad aproximada, situación de vida, dentro del público de la ficha.',
            'avatar'          => 'Retrato en 1-2 frases: cómo es su día y cómo habla.',
            'escena'          => 'La escena cotidiana exacta en la que siente el dolor.',
            'dolor_principal' => 'El dolor que más empuja la compra, en una frase y en la voz del cliente.',
            'objecion'        => 'Lo que más lo frena para comprarle por internet a una marca nueva.',
            'alternativa'     => 'Qué usa o hace hoy en vez de esto, y por qué no le alcanza.',
        ] + ['angulos' => [
            'type'        => 'array',
            'description' => 'Exactamente 3 ángulos que atacan dolores DISTINTOS.',
            'items'       => $this->objeto([
                'dolor'     => 'La frustración concreta, en la voz del cliente.',
                'gran_idea' => 'El giro que vuelve a este producto LA solución a ese dolor.',
                'headline'  => 'Titular de ejemplo, máximo 10 palabras.',
                'a_quien'   => 'A qué persona le pega más fuerte.',
                'por_que'   => 'Por qué convertiría en un anuncio de Facebook o TikTok.',
            ]),
        ]]);

        $usuario = $this->bloqueProducto($producto) . "\n" . $this->bloqueNegocio()
            . "\nTAREA: arma el brief y propone 3 ángulos de venta para que el dueño elija uno. Un dolor que vende es una escena concreta y repetida, con consecuencia (vergüenza, plata o tiempo perdido, incomodidad), que lo que usa hoy no resuelve. Nada de \"quiere verse bien\" o \"busca calidad\".";

        $r = $this->llamar($apiKey, $this->sistema(), $usuario, $esquema, 8000);
        if (!$r['ok']) return $r;

        $e = $r['json'];
        $angulos = array_values(array_filter((array)($e['angulos'] ?? []), 'is_array'));
        if (!$angulos || empty($e['dolor_principal'])) {
            return ['ok' => false, 'error' => 'La IA no devolvió una estrategia completa. Intenta de nuevo.'];
        }
        $e['angulos'] = array_slice($angulos, 0, 3);
        return ['ok' => true, 'estrategia' => $e, 'uso' => $r['uso']];
    }

    /**
     * Landing completa en una sola llamada.
     *
     * @param array $estrategia público/escena/objeción/alternativa + 'angulo' elegido
     * @return array{ok: bool, campos?: array, notas?: array, error?: string}
     */
    public function landing(string $apiKey, array $producto, array $estrategia, string $notasMarca = '', array $ediciones = []): array
    {
        $material = $this->material((int)($producto['id'] ?? 0));
        $conPrueba = [
            'testimonios' => trim($material['resenas']) !== '',
            'whatsapp'    => trim($material['chats'])   !== '',
        ];

        $claves = [];
        foreach (self::CAMPOS as $k => [$sec]) {
            if (in_array($sec, self::SECCIONES_PRUEBA, true) && !$conPrueba[$sec]) continue;
            if ($sec === 'regalo' && trim($material['regalo']) === '') continue;
            $claves[] = $k;
        }

        $props = ['_dolor' => 'Nota para el dueño (no se publica): el dolor que atacas, en una frase.',
                  '_angulo' => 'Nota para el dueño (no se publica): la gran idea con la que lo resuelves.'];
        foreach ($claves as $k) {
            [$sec, $tarea, $max] = self::CAMPOS[$k];
            $props[$k] = "[{$sec}] {$tarea} Máximo {$max} caracteres.";
        }
        $esquema = $this->objeto($props);

        $usuario = $this->bloqueProducto($producto)
            . "\n" . $this->bloqueNegocio()
            . "\n" . $this->bloqueEstrategia($estrategia)
            . $this->bloqueMaterial($material, $conPrueba)
            . $this->bloqueMarca($notasMarca, $ediciones)
            . "\nTAREA: escribe todos los campos del molde, siguiendo el mapa de venta. Cada campo trae su sección, su tarea y su largo máximo.";

        $r = $this->llamar($apiKey, $this->sistema(), $usuario, $esquema, 32000);
        if (!$r['ok']) return $r;

        $json   = $r['json'];
        $campos = [];
        foreach ($claves as $k) {
            $campos[$k] = $this->limpiar($k, (string)($json[$k] ?? ''));
        }

        // Testimonios y chats de WhatsApp sin material: la IA no los toca y la
        // sección sigue como el dueño la dejó (él sube sus capturas a mano).

        // La cifra de clientes del héroe sale de las entregas reales o no sale.
        $entregas = $this->entregasReales();
        $campos['hero_badge_customers'] = $entregas >= 30
            ? number_format($entregas, 0, ',', '.') . ' pedidos entregados'
            : '';

        return [
            'ok'     => true,
            'campos' => $campos,
            'notas'  => ['dolor' => (string)($json['_dolor'] ?? ''), 'angulo' => (string)($json['_angulo'] ?? '')],
            'uso'    => $r['uso'],
        ];
    }

    // ── Prompt ───────────────────────────────────────────────────────────────

    /** Instrucciones fijas: rol, mapa de venta y reglas. */
    public function sistema(): string
    {
        $mapa = [];
        foreach (self::MAPA as $sec => $tarea) $mapa[] = "- {$sec}: {$tarea}";

        return "Eres el copywriter de una tienda colombiana que vende un producto por landing, con pago contraentrega. "
            . "No vendes el producto: vendes el alivio de un dolor concreto de una persona concreta.\n\n"
            . "A QUIÉN LE ESCRIBES: al público de la ficha del negocio. Si es gente del campo y de municipios pequeños, escribe como se habla allá: palabras de todos los días, frases cortas, nada de anglicismos ni de ciudad grande. "
            . "Tutea. Nunca \"usted\" en botones.\n\n"
            . "MAPA DE VENTA — el recorrido del comprador y la ÚNICA tarea de cada sección:\n" . implode("\n", $mapa) . "\n\n"
            . "CADA ARGUMENTO TIENE UNA SOLA CASA. \"Pagas al recibir\" va en anuncios, héroe, garantía y formulario; en ninguna otra sección. "
            . "El envío, en anuncios, héroe y garantía. Un beneficio no se repite en características ni en comparativa: cada sección dice algo nuevo. "
            . "Todo es el mismo dolor y el mismo ángulo, contado desde la tarea de cada sección.\n\n"
            . "REGLAS QUE NO SE ROMPEN:\n"
            . "1. Nada inventado. Lo que prometes (pago, envío, tiempos, cambios, garantía, regalo) sale de la ficha; si un dato está vacío, no lo menciones ni lo supongas. "
            . "Testimonios, chats, cifras de clientes, estrellas y años en el mercado: solo del material real que te den, nunca inventados.\n"
            . "2. Nada de urgencia falsa: ni \"quedan pocas\", ni \"solo por hoy\", ni contadores, salvo que la ficha diga que es real.\n"
            . "3. Sin emojis, salvo los anuncios (uno al inicio). Sin flechas al final de los botones.\n"
            . "4. Respeta el largo máximo de cada campo: es una tarjeta o una píldora de celular y un texto largo se ve roto.\n"
            . "5. Beneficio por delante, nunca una característica técnica suelta.\n"
            . "6. Prohibidas las frases de plantilla como: " . implode('; ', self::FRASES_PROHIBIDAS) . ". "
            . "Si una frase podría ir en la landing de cualquier otro producto, cámbiala por una que solo sirva para este.\n"
            . "7. Un campo que la tarea permite dejar vacío, déjalo como \"\" si no hay nada real que poner.";
    }

    private function bloqueProducto(array $p): string
    {
        $precio = (int)($p['precio_venta'] ?? 0);
        $reg    = (int)($p['precio_regular'] ?? 0);
        $l = "PRODUCTO:\n- Nombre: " . trim((string)($p['nombre'] ?? '')) . "\n";
        if (trim((string)($p['descripcion'] ?? '')) !== '') $l .= '- Descripción: ' . trim((string)$p['descripcion']) . "\n";
        if ($precio > 0) $l .= '- Precio: $' . number_format($precio, 0, ',', '.') . ' COP';
        if ($reg > $precio) $l .= ' (antes $' . number_format($reg, 0, ',', '.') . ')';
        if (!empty($p['colores'])) $l .= "\n- Colores: " . implode(', ', (array)$p['colores']);
        return $l . "\n";
    }

    private function bloqueNegocio(): string
    {
        $nombres = [
            'publico' => 'Público', 'pago' => 'Pago', 'envio' => 'Envío', 'entrega' => 'Entrega',
            'transportadoras' => 'Transportadoras', 'confirmacion' => 'Confirmación', 'tiempos' => 'Tiempos de entrega',
            'cambios' => 'Cambios y devoluciones', 'garantia' => 'Garantía', 'otros' => 'Otros datos',
        ];
        $l = "FICHA DEL NEGOCIO (lo único que se puede prometer; lo vacío NO existe):\n";
        foreach ($this->negocio() as $k => $v) {
            $l .= '- ' . ($nombres[$k] ?? $k) . ': ' . ($v !== '' ? $v : '(vacío: no lo menciones)') . "\n";
        }
        return $l;
    }

    private function bloqueEstrategia(array $e): string
    {
        $l = "ESTRATEGIA ELEGIDA (no la cambies ni la generalices):\n";
        foreach (['publico' => 'Público', 'avatar' => 'Cómo es', 'escena' => 'Escena del dolor',
                  'objecion' => 'Lo que lo frena', 'alternativa' => 'Lo que hace hoy'] as $k => $n) {
            if (trim((string)($e[$k] ?? '')) !== '') $l .= "- {$n}: " . trim((string)$e[$k]) . "\n";
        }
        $a = (array)($e['angulo'] ?? []);
        foreach (['dolor' => 'Dolor central', 'gran_idea' => 'Gran idea', 'headline' => 'Dirección del titular', 'a_quien' => 'Le habla a'] as $k => $n) {
            if (trim((string)($a[$k] ?? '')) !== '') $l .= "- {$n}: " . trim((string)$a[$k]) . "\n";
        }
        return $l;
    }

    private function bloqueMaterial(array $m, array $conPrueba): string
    {
        $l = '';
        if (trim($m['regalo']) !== '') $l .= "\nREGALO INCLUIDO: " . trim($m['regalo']) . "\n";
        if ($conPrueba['testimonios']) {
            $l .= "\nRESEÑAS REALES DE CLIENTES (úsalas tal cual: puedes acortar y corregir ortografía, nunca cambiar lo que dicen ni inventar más; si alcanzan para menos de 3 testimonios, deja vacíos los demás):\n<resenas>\n" . trim($m['resenas']) . "\n</resenas>\n";
        }
        if ($conPrueba['whatsapp']) {
            $l .= "\nCHATS REALES DE WHATSAPP (cópialos tal cual; deja vacíos los que sobren):\n<chats>\n" . trim($m['chats']) . "\n</chats>\n";
        }
        return $l;
    }

    private function bloqueMarca(string $notas, array $ediciones): string
    {
        $l = '';
        if (trim($notas) !== '') {
            $l .= "\nNOTAS DE LA MARCA (imita el tono, no copies):\n" . trim($notas) . "\n";
        }
        if ($ediciones) {
            $l .= "\nCÓMO CORRIGE EL DUEÑO (aprende el criterio, no el contenido):\n";
            foreach (array_slice($ediciones, -8) as $e) {
                $l .= '- En vez de «' . ($e['ia'] ?? '') . '» dejó «' . ($e['humano'] ?? '') . "»\n";
            }
        }
        return $l;
    }

    // ── Molde y limpieza ─────────────────────────────────────────────────────

    /** Objeto JSON Schema: todas las propiedades obligatorias, sin extras. */
    private function objeto(array $props): array
    {
        $p = [];
        foreach ($props as $k => $v) {
            $p[$k] = is_array($v) ? $v : ['type' => 'string', 'description' => $v];
        }
        return ['type' => 'object', 'properties' => $p, 'required' => array_keys($p), 'additionalProperties' => false];
    }

    /**
     * Ajusta un texto a su campo: sin emoji (salvo uno al inicio de los anuncios),
     * sin flecha final y recortado por palabra al largo de la tabla.
     */
    public function limpiar(string $clave, string $texto): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($t === '') return '';

        $emoji = '[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]';
        if (str_starts_with($clave, 'announcement_item_')) {
            // Se respeta un emoji al inicio; los del medio y del final se van.
            if (preg_match('/^(' . $emoji . '+)\s*(.*)$/u', $t, $m)) {
                $t = $m[1] . ' ' . trim(preg_replace('/' . $emoji . '/u', '', $m[2]));
            } else {
                $t = trim(preg_replace('/' . $emoji . '/u', '', $t));
            }
        } else {
            $t = trim(preg_replace('/' . $emoji . '/u', '', $t));
        }
        $t = trim(preg_replace('/[\s→➜➡»>\-–—]+$/u', '', $t));

        $max = self::CAMPOS[$clave][2] ?? 0;
        if ($max > 0 && mb_strlen($t) > $max) {
            $corte = mb_substr($t, 0, $max + 1);
            $esp   = mb_strrpos($corte, ' ');
            $t     = rtrim(mb_substr($corte, 0, $esp !== false && $esp > $max * 0.6 ? $esp : $max), " ,;:·-—");
        }
        return $t;
    }

    // ── HTTP ─────────────────────────────────────────────────────────────────

    /**
     * Una llamada a Claude con respuesta en molde fijo (structured outputs).
     * @return array{ok: bool, json?: array, uso?: array, error?: string}
     */
    private function llamar(string $apiKey, string $sistema, string $usuario, array $esquema, int $maxTokens): array
    {
        $cuerpo = [
            'model'         => self::MODELO,
            'max_tokens'    => $maxTokens,
            'system'        => $sistema,
            'messages'      => [['role' => 'user', 'content' => $usuario]],
            'output_config' => [
                'effort' => 'high',
                'format' => ['type' => 'json_schema', 'schema' => $esquema],
            ],
            // Si un filtro de seguridad rechaza la petición, el servidor la
            // repite con otro modelo dentro de la misma llamada.
            'fallbacks'     => 'default',
        ];

        @set_time_limit(320);
        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: ' . self::API_VERSION,
                'anthropic-beta: server-side-fallback-2026-07-01',
            ],
            CURLOPT_TIMEOUT        => 300,
        ]);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        unset($ch);

        if ($resp === false || $resp === '') {
            return ['ok' => false, 'error' => 'Sin conexión con Claude: ' . $err];
        }
        $data = json_decode($resp, true);
        if ($http !== 200) {
            return ['ok' => false, 'error' => (string)($data['error']['message'] ?? "Error {$http} de la API de Claude")];
        }

        $stop = (string)($data['stop_reason'] ?? '');
        if ($stop === 'refusal') {
            return ['ok' => false, 'error' => 'Claude no quiso escribir este texto. Revisa la descripción del producto.'];
        }
        if ($stop === 'max_tokens') {
            return ['ok' => false, 'error' => 'La respuesta salió incompleta. Intenta de nuevo.'];
        }

        $texto = '';
        foreach ((array)($data['content'] ?? []) as $bloque) {
            if (($bloque['type'] ?? '') === 'text') { $texto .= $bloque['text']; }
        }
        $json = json_decode($texto, true);
        if (!is_array($json)) {
            return ['ok' => false, 'error' => 'La respuesta de Claude no se pudo leer. Intenta de nuevo.'];
        }

        return ['ok' => true, 'json' => $json, 'uso' => (array)($data['usage'] ?? [])];
    }
}
