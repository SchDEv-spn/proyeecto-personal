<?php

class AdminProductosController extends Controller
{
    private function requireLogin()
    {
        if (empty($_SESSION['usuario_id'])) {
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }
    }

    /** Genera un slug básico a partir del nombre */
    private function generarSlug(string $texto): string
    {
        if (function_exists('iconv')) {
            $texto = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);
        }

        $texto = strtolower($texto);
        $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
        $texto = trim($texto, '-');

        if ($texto === '') {
            $texto = 'producto-' . time();
        }

        return $texto;
    }

    /** Normaliza colores recibidos del form */
    private function normalizarColores($input): array
    {
        $colores = $input ?? [];
        if (!is_array($colores)) $colores = [];

        $colores = array_map(fn($c) => trim((string)$c), $colores);
        $colores = array_filter($colores, fn($c) => $c !== '');
        $colores = array_values(array_unique($colores));

        if (count($colores) > 30) {
            $colores = array_slice($colores, 0, 30);
        }

        return $colores;
    }

    /**
     * $coloresDropi: filas [color, dropi_variation_id] tal como están en BD.
     * $postVariaciones: lo que el admin acaba de escribir en el form
     * ($_POST['dropi_variation'][color] = id). Se usa para re-renderizar el
     * form tras un error de validación sin perder lo que ya había tipeado.
     */
    private function overlayVariacionesDropi(array $coloresDropi, array $postVariaciones): array
    {
        foreach ($coloresDropi as &$c) {
            if (array_key_exists($c['color'], $postVariaciones)) {
                $v = trim((string)$postVariaciones[$c['color']]);
                $c['dropi_variation_id'] = $v !== '' ? (int)$v : null;
            }
        }
        unset($c);
        return $coloresDropi;
    }

    /** Limpia y acota descuento 0..100 */
    private function clampDescuento($v, int $default): int
    {
        if ($v === null || $v === '') return $default;
        $v = (int)$v;
        return max(0, min(100, $v));
    }

    /**
     * Coherencia económica del producto. Antes, un descuento del 300% se
     * recortaba a 100% en silencio y un precio de proveedor mayor al de venta
     * se guardaba tal cual, dejando márgenes negativos en el listado.
     */
    private function validarEconomia($d2Raw, $d3Raw, float $precioVenta, float $precioProveedor, array &$errores): void
    {
        foreach ([['2da', $d2Raw], ['3ra+', $d3Raw]] as [$etiqueta, $raw]) {
            if ($raw === null || $raw === '') continue;
            $n = (int)$raw;
            if ($n < 0 || $n > 90) {
                $errores[] = "El descuento de {$etiqueta} unidad debe estar entre 0% y 90%.";
            }
        }

        if ($precioVenta > 0 && $precioProveedor >= $precioVenta) {
            $errores[] = "El precio del proveedor ($" . number_format($precioProveedor, 0, ',', '.')
                . ") es mayor o igual al de venta ($" . number_format($precioVenta, 0, ',', '.')
                . "). Cada venta daría pérdida.";
        }
    }

    /** Valida imagen subida (mínimo) */
    private function validarImagenUpload(array $file, array &$errores): bool
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return false;

        $origName = $file['name'] ?? '';
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $permitidas, true)) {
            $errores[] = "La imagen debe ser JPG, PNG o WEBP.";
            return false;
        }

        $info = @getimagesize($file['tmp_name']);
        if ($info === false) {
            $errores[] = "El archivo subido no parece ser una imagen válida.";
            return false;
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo    = new finfo(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo->file($file['tmp_name']);
        if (!in_array($mimeReal, $allowedMimes, true)) {
            $errores[] = "El contenido del archivo no coincide con una imagen JPG, PNG o WEBP válida.";
            return false;
        }

        return true;
    }

    /** Carpeta de fotos de producto: la misma regla que la imagen principal (persistente fuera del webroot si existe). */
    private function dirSubidasProductos(): string
    {
        $persistentBase = dirname(dirname(dirname($_SERVER['DOCUMENT_ROOT']))) . '/uploads';
        $dir = is_dir($persistentBase)
            ? $persistentBase . '/productos/'
            : dirname(__DIR__, 2) . '/public/uploads/productos/';
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        return $dir;
    }

    /**
     * Colores del formulario con su foto. Tres listas van alineadas por fila:
     * colores[] (el nombre), color_foto_actual[] (la foto que ya tenía) y
     * color_foto_file[] (una foto nueva). Una foto nueva gana; si no hay, se
     * conserva la anterior (solo si es de nuestras subidas, no una URL cualquiera
     * puesta a mano en el POST). Un nombre vacío o repetido descarta la fila
     * entera. Los problemas con una foto se avisan en $errores y esa fila se
     * queda con la que tenía.
     *
     * La foto se guarda reducida (guardar_foto_subida): una foto de celular de
     * 4 MB se descargaría completa para mostrarse en una tarjeta de 48px.
     *
     * @return array<int, array{color: string, foto: string}>
     */
    private function leerColoresConFoto(array &$errores): array
    {
        $nombres  = $_POST['colores'] ?? [];
        $actuales = $_POST['color_foto_actual'] ?? [];
        if (!is_array($nombres))  $nombres  = [];
        if (!is_array($actuales)) $actuales = [];
        $archivos = (isset($_FILES['color_foto_file']) && is_array($_FILES['color_foto_file']['error'] ?? null))
            ? $_FILES['color_foto_file']
            : null;

        $prefijoUrl = BASE_URL . '/public/uploads/productos/';
        $dir    = null;   // solo se prepara si hay algo que guardar
        $vistos = [];
        $out    = [];

        foreach ($nombres as $i => $nombre) {
            $nombre = trim((string)$nombre);
            if ($nombre === '' || isset($vistos[$nombre])) continue;
            if (count($out) >= 30) break;
            $vistos[$nombre] = true;

            $foto = trim((string)($actuales[$i] ?? ''));
            if ($foto !== '' && strpos($foto, $prefijoUrl) !== 0) $foto = '';

            $codigo = $archivos !== null ? ($archivos['error'][$i] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

            if ($codigo === UPLOAD_ERR_OK) {
                $archivo = [
                    'name'     => $archivos['name'][$i]     ?? '',
                    'tmp_name' => $archivos['tmp_name'][$i] ?? '',
                    'size'     => $archivos['size'][$i]     ?? 0,
                ];
                $erroresFoto = [];
                if ((int)$archivo['size'] > 5 * 1024 * 1024) {
                    $errores[] = "La foto del color «{$nombre}» pesa más de 5 MB. Comprímela o usa una más pequeña.";
                } elseif ($this->validarImagenUpload($archivo, $erroresFoto)) {
                    $dir = $dir ?? $this->dirSubidasProductos();
                    $guardada = guardar_foto_subida($archivo['tmp_name'], $dir, 'col', pathinfo((string)$archivo['name'], PATHINFO_EXTENSION));
                    if ($guardada !== null) {
                        $foto = $prefijoUrl . $guardada;
                    } else {
                        $errores[] = "No se pudo guardar la foto del color «{$nombre}». Intenta nuevamente.";
                    }
                } else {
                    foreach ($erroresFoto as $e) $errores[] = "Color «{$nombre}»: " . $e;
                }
            } elseif ($codigo !== UPLOAD_ERR_NO_FILE) {
                $errores[] = "No se pudo subir la foto del color «{$nombre}» (código {$codigo}). Prueba con una más pequeña.";
            }

            $out[] = ['color' => mb_substr($nombre, 0, 50), 'foto' => $foto];
        }

        return $out;
    }

    public function index()
    {
        $this->requireLogin();

        $productoModel = new Producto();
        $productos     = $productoModel->obtenerTodos();

        $success = '';
        if (!empty($_SESSION['admin_productos_success'])) {
            $success = $_SESSION['admin_productos_success'];
            unset($_SESSION['admin_productos_success']);
        }

        $this->view('admin/productos/index', [
            'productos' => $productos,
            'success'   => $success,
            'pedidos30' => (new Pedido())->contarUltimos30Dias(),
        ]);
    }

    public function crear()
    {
        $this->requireLogin();

        $old = [
            'nombre'           => '',
            'slug'             => '',
            'precio_venta'     => '',
            'precio_regular'   => '',
            'precio_proveedor' => '',
            'costo_envio'      => 0,
            'activo'           => 1,
            'colores'          => [''],
            'descripcion'      => '',

            // ✅ Descuentos multicantidad (defaults)
            'descuento_2da' => 15,
            'descuento_3ra' => 20,
            'descuento_multicantidad_activo' => 1,
        ];

        $this->view('admin/productos/crear', [
            'errores' => [],
            'old'     => $old,
        ]);
    }

    /** Formulario para pegar el ID del producto en Dropi */
    /**
     * Importar de Dropi: busca por nombre en el catálogo a través del MCP de
     * Dropi (la misma conexión de Seguimiento). Buscar solo lee: va por GET.
     */
    public function importarDropi()
    {
        $this->requireLogin();
        $cat = new DropiCatalogo();
        $q   = trim((string)($_GET['q'] ?? ''));
        $errores = [];
        $resultados = null;

        if ($q !== '' && $cat->conectado()) {
            $r = $cat->buscar($q);
            if ($r['ok']) $resultados = $r['productos'];
            else $errores[] = $r['error'];
        }

        $this->view('admin/productos/importar_dropi', [
            'errores'    => $errores,
            'q'          => $q,
            'resultados' => $resultados,
            'conectado'  => $cat->conectado(),
        ]);
    }

    /** Guarda el token de integración de Dropi en app_settings */
    public function guardarDropiToken()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }

        $token = trim((string)($_POST['dropi_api_token'] ?? ''));
        if ($token === '') {
            echo json_encode(['ok' => false, 'error' => 'Ingresa un token válido.']);
            return;
        }

        (new AppSettings())->set('dropi_api_token', $token);
        echo json_encode(['ok' => true]);
    }

    /**
     * Trae el producto elegido y abre "Crear producto" ya lleno con su nombre,
     * descripción, foto, costo y colores/variantes. Nada se crea todavía: el
     * admin revisa y pone el precio de venta antes de guardar.
     */
    public function buscarDropi()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminProductos/importarDropi");
            exit;
        }

        // Acepta el número solo o el enlace de Dropi pegado entero (…/detail/48213).
        $dropiId = preg_match_all('/\\d+/', (string)($_POST['dropi_product_id'] ?? ''), $m) ? (int)end($m[0]) : 0;
        $q       = trim((string)($_POST['q'] ?? ''));
        $volver  = ($_POST['volver'] ?? '') === 'club' ? 'club' : '';
        $cat     = new DropiCatalogo();

        if ($cat->conectado()) {
            $resp = $cat->porId($dropiId, $q, $volver !== '' ? (new Club())->proveedor()['id'] : 0);
            $n = $resp['ok'] ? $resp['producto'] : null;
        } else {
            // Respaldo: la API de integración vieja, si alguien guardó su token.
            $dropi = new Dropi();
            if (!$dropi->configurado()) {
                $resp = ['ok' => false, 'error' => 'Conecta Dropi primero (botón "Conectar Dropi" en esta página).'];
            } else {
                $resp = $dropi->obtenerProducto($dropiId);
            }
            $n = $resp['ok'] ? DropiCatalogo::normalizar((array)$resp['producto']) : null;
        }

        if (!$n && $volver !== '') {
            $_SESSION['club_error'] = $resp['error'] ?? 'No se pudo traer el producto.';
            header('Location: ' . BASE_URL . '/AdminClub/index?tab=productos');
            exit;
        }
        if (!$n) {
            $this->view('admin/productos/importar_dropi', [
                'errores'    => [$resp['error'] ?? 'No se pudo traer el producto.'],
                'q'          => $q,
                'resultados' => null,
                'conectado'  => $cat->conectado(),
            ]);
            return;
        }

        // Colores/variantes: dos variaciones con la misma etiqueta no pueden
        // compartir clave, o se perdería el mapeo de una en silencio.
        $colores = [];
        $variacionesDropi = [];
        foreach ($n['variaciones'] as $v) {
            $etiqueta = $v['etiqueta'] !== '' ? $v['etiqueta'] : 'Variante ' . $v['id'];
            if (isset($variacionesDropi[$etiqueta])) $etiqueta .= ' (' . $v['id'] . ')';
            $colores[] = $etiqueta;
            $variacionesDropi[$etiqueta] = $v['id'];
        }
        if (empty($colores)) $colores = [''];

        $old = [
            'nombre'                 => $n['nombre'],
            'descripcion'            => $n['descripcion'],
            'slug'                   => '',
            'precio_venta'           => '',
            'precio_regular'         => '',
            // Costo: lo que Dropi te cobra a ti, no el precio sugerido al público.
            'precio_proveedor'       => $n['costo'] > 0 ? $n['costo'] : '',
            'costo_envio'            => 0,
            'activo'                 => $volver === 'club' ? 0 : 1, // traído desde el club: sin landing, salvo que el dueño la marque
            'colores'                => $colores,
            'dropi_product_id'       => (string)$n['id'],
            // Proveedor con el id al que pertenece: si el admin cambia el id, el proveedor ya no vale.
            'dropi_proveedor'        => $n['proveedor_id'] > 0 ? $n['id'] . ':' . $n['proveedor_id'] : '',
            'dropi_variation'        => $variacionesDropi,
            'imagen_principal_actual'=> $n['foto'],
            'volver'                 => $volver,

            'descuento_2da' => 15,
            'descuento_3ra' => 20,
            'descuento_multicantidad_activo' => 1,
        ];

        $this->view('admin/productos/crear', [
            'errores'          => [],
            'old'              => $old,
            'importadoDeDropi' => true,
            'dropiSuggested'   => $n['sugerido'],
        ]);
    }

    public function guardarNuevo()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $nombre    = trim($_POST['nombre'] ?? '');
        $slugInput = trim($_POST['slug'] ?? '');

        $precioVenta      = (float)($_POST['precio_venta'] ?? 0);
        $precioRegular    = (float)($_POST['precio_regular'] ?? 0);
        $precioProveedor  = (float)($_POST['precio_proveedor'] ?? 0);
        $costoEnvio       = (float)($_POST['costo_envio'] ?? 0);

        // ✅ Descuentos
        $descuento2 = $this->clampDescuento($_POST['descuento_2da'] ?? null, 15);
        $descuento3 = $this->clampDescuento($_POST['descuento_3ra'] ?? null, 20);
        // ✅ Si el campo no viene en el POST, asumimos ACTIVO por defecto
        $descActivo = isset($_POST['descuento_multicantidad_activo'])
            ? (($_POST['descuento_multicantidad_activo'] == '1') ? 1 : 0)
            : 1;



        $activo = (isset($_POST['activo']) && $_POST['activo'] == '1') ? 1 : 0;
        if ($costoEnvio < 0) $costoEnvio = 0;

        $dropiProductIdRaw = trim((string)($_POST['dropi_product_id'] ?? ''));
        $dropiProductId = $dropiProductIdRaw !== '' ? (int)$dropiProductIdRaw : null;
        $imagenUrlDropi = trim((string)($_POST['imagen_principal_actual'] ?? ''));
        $variacionesDropi = $_POST['dropi_variation'] ?? [];
        if (!is_array($variacionesDropi)) $variacionesDropi = [];

        // ✅ Si el admin escribe slug manual, lo sanitizamos
        $slug = $slugInput !== '' ? $this->generarSlug($slugInput) : $this->generarSlug($nombre);

        $errores = [];

        // Colores con su foto (las fotos nuevas se guardan aquí, antes de validar el resto:
        // si el formulario vuelve con errores, la foto ya subida regresa en color_foto_actual).
        $colores = $this->leerColoresConFoto($errores);

        if ($nombre === '') {
            $errores[] = "El nombre es obligatorio.";
        }
        if ($precioVenta <= 0) {
            $errores[] = "El precio de venta debe ser mayor a 0.";
        }
        if ($precioRegular <= 0) {
            $errores[] = "El precio regular (antes) es obligatorio.";
        }
        if ($precioRegular > 0 && $precioRegular < $precioVenta) {
            $errores[] = "El precio regular debe ser mayor o igual al precio de venta.";
        }
        if ($precioProveedor < 0) {
            $errores[] = "El precio del proveedor no puede ser negativo.";
        }
        if ($costoEnvio < 0) {
            $errores[] = "El costo de envío no puede ser negativo.";
        }

        // Opcional recomendado: coherencia
        if ($descuento3 < $descuento2) {
            $errores[] = "El descuento 3ra+ debería ser mayor o igual al de 2da unidad.";
        }

        $this->validarEconomia($_POST['descuento_2da'] ?? null, $_POST['descuento_3ra'] ?? null, $precioVenta, $precioProveedor, $errores);

        $old = [
            'nombre'           => $nombre,
            'descripcion'      => trim($_POST['descripcion'] ?? ''),
            'slug'             => $slugInput,
            'precio_venta'     => $precioVenta,
            'precio_regular'   => $precioRegular,
            'precio_proveedor' => $precioProveedor,
            'costo_envio'      => $costoEnvio,
            'activo'           => $activo,
            'colores'          => $colores,
            'dropi_product_id' => $dropiProductIdRaw,
            'dropi_proveedor'  => (string)($_POST['dropi_proveedor'] ?? ''),
            'imagen_principal_actual' => $imagenUrlDropi,
            'dropi_variation'  => $variacionesDropi,
            'volver'           => ($_POST['volver'] ?? '') === 'club' ? 'club' : '',

            'descuento_2da' => $descuento2,
            'descuento_3ra' => $descuento3,
            'descuento_multicantidad_activo' => $descActivo,
        ];

        // Manejo de imagen principal: un archivo nuevo siempre gana; si no
        // se sube nada pero se venía de "Importar de Dropi" con una URL de
        // foto, se usa esa (imagen_principal admite URL absoluta, igual
        // que en el editor).
        $imagenPrincipal = (preg_match('#^https?://#i', $imagenUrlDropi)) ? $imagenUrlDropi : null;

        $persistentBase = dirname(dirname(dirname($_SERVER['DOCUMENT_ROOT']))) . '/uploads';
        $uploadDir = is_dir($persistentBase)
            ? $persistentBase . '/productos/'
            : dirname(__DIR__, 2) . '/public/uploads/productos/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        if (
            isset($_FILES['imagen_principal_file']) &&
            $_FILES['imagen_principal_file']['error'] === UPLOAD_ERR_OK
        ) {
            if ($this->validarImagenUpload($_FILES['imagen_principal_file'], $errores)) {
                $tmpName  = $_FILES['imagen_principal_file']['tmp_name'];
                $origName = $_FILES['imagen_principal_file']['name'];

                $ext     = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $newName = 'prod_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;

                $destPath = $uploadDir . $newName;
                if (move_uploaded_file($tmpName, $destPath)) {
                    $imagenPrincipal = BASE_URL . '/public/uploads/productos/' . $newName;
                } else {
                    $errores[] = "No se pudo guardar la imagen. Intenta nuevamente.";
                }
            }
        }

        if (!empty($errores)) {
            $this->view('admin/productos/crear', [
                'errores' => $errores,
                'old'     => $old,
            ]);
            return;
        }

        $productoModel = new Producto();

        $productoId = $productoModel->crearConId([
            'nombre'           => $nombre,
            'slug'             => $slug,
            'precio_venta'     => $precioVenta,
            'precio_regular'   => $precioRegular,
            'precio_proveedor' => $precioProveedor,
            'costo_envio'      => $costoEnvio,
            'imagen_principal' => $imagenPrincipal,
            'activo'           => $activo,

            // ✅ descuentos
            'descuento_2da' => $descuento2,
            'descuento_3ra' => $descuento3,
            'descuento_multicantidad_activo' => $descActivo,
        ]);

        if ($productoId <= 0) {
            $this->view('admin/productos/crear', [
                'errores' => ["No se pudo crear el producto. Intenta nuevamente."],
                'old'     => $old,
            ]);
            return;
        }

        $productoModel->syncColoresProducto((int)$productoId, $colores);
        if (isset($_POST['descripcion'])) $productoModel->guardarDescripcion((int)$productoId, (string)$_POST['descripcion']);
        $provDropi = preg_match('/^(\d{1,10}):(\d{1,9})$/', (string)($_POST['dropi_proveedor'] ?? ''), $mp) && (int)$mp[1] === $dropiProductId ? (int)$mp[2] : null;
        $productoModel->guardarDropiProductId((int)$productoId, $dropiProductId, $provDropi);

        if (!empty($variacionesDropi)) {
            $productoModel->guardarVariacionesDropi((int)$productoId, $variacionesDropi);
        }

        if ($old['volver'] === 'club') {
            $_SESSION['club_ok'] = $provDropi !== null && $provDropi === (new Club())->proveedor()['id']
                ? 'Producto creado. Enciéndelo en «Qué se muestra» para que salga en el club.'
                : 'Producto creado. No quedó con el proveedor del club, así que no se puede mostrar.';
            header('Location: ' . BASE_URL . '/AdminClub/index?tab=productos');
            exit;
        }

        $_SESSION['admin_productos_success'] = "Producto creado correctamente.";
        header("Location: " . BASE_URL . "/AdminProductos/index");
        exit;
    }

    public function editar()
    {
        $this->requireLogin();

        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $productoModel = new Producto();
        $producto      = $productoModel->obtenerPorId($id);

        if (!$producto) {
            $_SESSION['admin_productos_success'] = "El producto no existe.";
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $colores = $productoModel->getColoresConFoto($id);
        $coloresDropi = $productoModel->obtenerColoresConVariacionDropi($id);

        $old = [
            'id'               => $producto['id'],
            'nombre'           => $producto['nombre'],
            'descripcion'      => $producto['descripcion'] ?? '',
            'slug'             => $producto['slug'] ?? '',
            'precio_venta'     => $producto['precio_venta'],
            'precio_regular'   => $producto['precio_regular'] ?? 0,
            'precio_proveedor' => $producto['precio_proveedor'],
            'costo_envio'      => $producto['costo_envio'] ?? 0,
            'activo'           => $producto['activo'] ?? 1,
            'imagen_principal' => $producto['imagen_principal'] ?? '',
            'colores'          => $colores,
            'dropi_product_id' => $producto['dropi_product_id'] ?? '',

            // ✅ descuentos
            'descuento_2da' => $producto['descuento_2da'] ?? 15,
            'descuento_3ra' => $producto['descuento_3ra'] ?? 20,
            'descuento_multicantidad_activo' => $producto['descuento_multicantidad_activo'] ?? 1,
        ];

        $this->view('admin/productos/editar', [
            'producto'     => $producto,
            'errores'      => [],
            'old'          => $old,
            'colores'      => $colores,
            'coloresDropi' => $coloresDropi,
        ]);
    }

    public function actualizar()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $productoModel     = new Producto();
        $productoExistente = $productoModel->obtenerPorId($id);

        if (!$productoExistente) {
            $_SESSION['admin_productos_success'] = "El producto no existe.";
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $nombre    = trim($_POST['nombre'] ?? '');
        $slugInput = trim($_POST['slug'] ?? '');

        $precioVenta      = (float)($_POST['precio_venta'] ?? 0);
        $precioRegular    = (float)($_POST['precio_regular'] ?? 0);
        $precioProveedor  = (float)($_POST['precio_proveedor'] ?? 0);
        $costoEnvio       = (float)($_POST['costo_envio'] ?? 0);

        // ✅ descuentos
        $descuento2 = $this->clampDescuento($_POST['descuento_2da'] ?? null, (int)($productoExistente['descuento_2da'] ?? 15));
        $descuento3 = $this->clampDescuento($_POST['descuento_3ra'] ?? null, (int)($productoExistente['descuento_3ra'] ?? 20));
        // ✅ Si el campo no viene, NO lo apagues; conserva el valor actual del producto
        $descActivo = isset($_POST['descuento_multicantidad_activo'])
            ? (($_POST['descuento_multicantidad_activo'] == '1') ? 1 : 0)
            : (int)($productoExistente['descuento_multicantidad_activo'] ?? 1);



        $activo          = (isset($_POST['activo']) && $_POST['activo'] == '1') ? 1 : 0;
        $imagenPrincipal = $_POST['imagen_principal_actual'] ?? ($productoExistente['imagen_principal'] ?? null);

        if ($costoEnvio < 0) $costoEnvio = 0;

        $dropiProductIdRaw = trim((string)($_POST['dropi_product_id'] ?? ''));
        $dropiProductId = $dropiProductIdRaw !== '' ? (int)$dropiProductIdRaw : null;
        $variacionesDropi = $_POST['dropi_variation'] ?? [];
        if (!is_array($variacionesDropi)) $variacionesDropi = [];

        // ✅ Sanitizar slug manual
        $slug = $slugInput !== '' ? $this->generarSlug($slugInput) : ($productoExistente['slug'] ?? $this->generarSlug($nombre));

        $errores = [];

        // Colores con su foto (ver guardarNuevo): la foto de un color viaja con su fila.
        $colores = $this->leerColoresConFoto($errores);

        if ($nombre === '') {
            $errores[] = "El nombre es obligatorio.";
        }
        if ($precioVenta <= 0) {
            $errores[] = "El precio de venta debe ser mayor a 0.";
        }
        if ($precioRegular <= 0) {
            $errores[] = "El precio regular (antes) es obligatorio.";
        }
        if ($precioRegular > 0 && $precioRegular < $precioVenta) {
            $errores[] = "El precio regular debe ser mayor o igual al precio de venta.";
        }
        if ($precioProveedor < 0) {
            $errores[] = "El precio del proveedor no puede ser negativo.";
        }
        if ($costoEnvio < 0) {
            $errores[] = "El costo de envío no puede ser negativo.";
        }

        if ($descuento3 < $descuento2) {
            $errores[] = "El descuento 3ra+ debería ser mayor o igual al de 2da unidad.";
        }

        $this->validarEconomia($_POST['descuento_2da'] ?? null, $_POST['descuento_3ra'] ?? null, $precioVenta, $precioProveedor, $errores);

        $old = [
            'id'               => $id,
            'nombre'           => $nombre,
            'descripcion'      => trim($_POST['descripcion'] ?? ''),
            'slug'             => $slugInput,
            'precio_venta'     => $precioVenta,
            'precio_regular'   => $precioRegular,
            'precio_proveedor' => $precioProveedor,
            'costo_envio'      => $costoEnvio,
            'activo'           => $activo,
            'imagen_principal' => $imagenPrincipal,
            'colores'          => $colores,
            'dropi_product_id' => $dropiProductIdRaw,

            'descuento_2da' => $descuento2,
            'descuento_3ra' => $descuento3,
            'descuento_multicantidad_activo' => $descActivo,
        ];

        // Manejo de imagen
        $persistentBase = dirname(dirname(dirname($_SERVER['DOCUMENT_ROOT']))) . '/uploads';
        $uploadDir = is_dir($persistentBase)
            ? $persistentBase . '/productos/'
            : dirname(__DIR__, 2) . '/public/uploads/productos/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        if (
            isset($_FILES['imagen_principal_file']) &&
            $_FILES['imagen_principal_file']['error'] === UPLOAD_ERR_OK
        ) {
            if ($this->validarImagenUpload($_FILES['imagen_principal_file'], $errores)) {
                $tmpName  = $_FILES['imagen_principal_file']['tmp_name'];
                $origName = $_FILES['imagen_principal_file']['name'];

                $ext     = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $newName = 'prod_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;

                $destPath = $uploadDir . $newName;
                if (move_uploaded_file($tmpName, $destPath)) {
                    $imagenPrincipal = BASE_URL . '/public/uploads/productos/' . $newName;
                } else {
                    $errores[] = "No se pudo guardar la imagen. Intenta nuevamente.";
                }
            }
        }

        if (!empty($errores)) {
            $this->view('admin/productos/editar', [
                'producto'     => $productoExistente,
                'errores'      => $errores,
                'old'          => $old,
                'colores'      => $colores,
                'coloresDropi' => $this->overlayVariacionesDropi(
                    $productoModel->obtenerColoresConVariacionDropi($id),
                    $variacionesDropi
                ),
            ]);
            return;
        }

        $ok = $productoModel->actualizar($id, [
            'nombre'           => $nombre,
            'slug'             => $slug,
            'precio_venta'     => $precioVenta,
            'precio_regular'   => $precioRegular,
            'precio_proveedor' => $precioProveedor,
            'costo_envio'      => $costoEnvio,
            'imagen_principal' => $imagenPrincipal,
            'activo'           => $activo,

            'descuento_2da' => $descuento2,
            'descuento_3ra' => $descuento3,
            'descuento_multicantidad_activo' => $descActivo,
        ]);

        if (!$ok) {
            $this->view('admin/productos/editar', [
                'producto'     => $productoExistente,
                'errores'      => ["No se pudo actualizar el producto. Intenta nuevamente."],
                'old'          => $old,
                'colores'      => $colores,
                'coloresDropi' => $this->overlayVariacionesDropi(
                    $productoModel->obtenerColoresConVariacionDropi($id),
                    $variacionesDropi
                ),
            ]);
            return;
        }

        $productoModel->syncColoresProducto($id, $colores);
        if (isset($_POST['descripcion'])) $productoModel->guardarDescripcion($id, (string)$_POST['descripcion']);
        $productoModel->guardarDropiProductId($id, $dropiProductId);

        if (!empty($variacionesDropi)) {
            $productoModel->guardarVariacionesDropi($id, $variacionesDropi);
        }

        $_SESSION['admin_productos_success'] = "Producto actualizado correctamente.";
        header("Location: " . BASE_URL . "/AdminProductos/index");
        exit;
    }

    public function eliminar()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        $productoModel = new Producto();
        $producto      = $productoModel->obtenerPorId($id);

        if (!$producto) {
            $_SESSION['admin_productos_success'] = "El producto no existe.";
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        // La FK fk_pedidos_producto es RESTRICT: si el producto ya tiene
        // pedidos, el DELETE fallaría igual. Se avisa antes con un mensaje
        // claro y se sugiere desactivar en vez de borrar, para no perder
        // el historial de ventas.
        $totalPedidos = (new Pedido())->contarPorProducto($id);
        if ($totalPedidos > 0) {
            $_SESSION['admin_productos_success'] = "No se puede eliminar \"{$producto['nombre']}\": tiene {$totalPedidos} pedido(s) registrados. Desactívalo en su lugar (edítalo y desmarca \"Activo\").";
            header("Location: " . BASE_URL . "/AdminProductos/index");
            exit;
        }

        try {
            $productoModel->eliminar($id);
            $_SESSION['admin_productos_success'] = "Producto \"{$producto['nombre']}\" y su landing eliminados correctamente.";
        } catch (PDOException $e) {
            error_log("Error al eliminar producto {$id}: " . $e->getMessage());
            $_SESSION['admin_productos_success'] = "No se pudo eliminar el producto. Intenta nuevamente.";
        }

        header("Location: " . BASE_URL . "/AdminProductos/index");
        exit;
    }
}
