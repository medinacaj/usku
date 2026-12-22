<?php
declare(strict_types=1);

const GRASAS = ['entera' => 'Entera', 'semidescremada' => 'Semidescremada', 'descremada' => 'Descremada'];
const LINEAS = ['natural' => 'Natural', 'sin lactosa' => 'Sin lactosa', 'zerolacto' => 'Zerolacto', 'cremosa' => 'Cremosa'];
const ENVASES = ['Mid', 'Edge', 'Leaf'];
const CATEGORIAS = ['leche' => 'Leche', 'aceite' => 'Aceite', 'arroz' => 'Arroz', 'pañales' => 'Pañales'];
const UNIDADES_MEDIDA = ['ml' => 'ml (líquidos)', 'g' => 'g (sólidos)', 'un' => 'unidades (por ejemplo, pañales)'];
const ESTADOS_EAN = ['documentado' => 'Documentado (ficha legible del fabricante)', 'candidato' => 'Candidato (falta confirmar con la etiqueta)'];
const IDENTIDADES = ['mismo_ean' => 'Mismo EAN (identidad confirmada)', 'candidato' => 'Candidato (sin código que lo confirme)', 'ambigua' => 'Ambigua (puede ser más de una presentación)'];
const TIPOS_PRECIO = ['normal' => 'Normal', 'promocional' => 'Promocional'];
const STOCKS = ['disponible' => 'Disponible', 'sin_stock' => 'Sin stock', 'sin_dato' => 'Sin dato'];

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function ahora(): string { return date('Y-m-d H:i:s'); }
function post(string $k, string $def = ''): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : $def; }

function base_path(): string {
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return preg_replace('#/(admin|api/v1)$#', '', $dir);
}

/* GTIN-8/12/13/14, dígito de control módulo 10 */
function ean_valido(string $code): bool {
    if (!preg_match('/^(\d{8}|\d{12,14})$/', $code)) return false;
    $d = array_map('intval', str_split($code));
    $check = array_pop($d);
    $d = array_reverse($d);
    $sum = 0;
    foreach ($d as $i => $n) $sum += $n * ($i % 2 === 0 ? 3 : 1);
    return (10 - ($sum % 10)) % 10 === $check;
}

/* ---------- Sesión, CSRF y acceso ---------- */
function iniciar_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('usku_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => base_path() . '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function csrf_token(): string {
    iniciar_sesion();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_verificar(): void {
    iniciar_sesion();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']))) {
        http_response_code(400);
        exit('La sesión expiró. Vuelve atrás, recarga la página e inténtalo de nuevo.');
    }
}
function usuario_actual(): ?array {
    iniciar_sesion();
    if (empty($_SESSION['uid'])) return null;
    static $u = null;
    if ($u === null) {
        $st = db()->prepare('SELECT id, email, nombre FROM usuarios WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $u = $st->fetch() ?: null;
    }
    return $u;
}
function requerir_sesion(): array {
    $u = usuario_actual();
    if (!$u) { header('Location: login.php'); exit; }
    csrf_verificar();
    return $u;
}
function aviso(string $texto, string $tipo = 'ok'): void { iniciar_sesion(); $_SESSION['aviso'] = [$tipo, $texto]; }
function tomar_aviso(): ?array { iniciar_sesion(); $a = $_SESSION['aviso'] ?? null; unset($_SESSION['aviso']); return $a; }
function redirigir(string $url): void { header('Location: ' . $url); exit; }

/* ---------- Historial ---------- */
function registrar(string $entidad, string $id, string $accion, string $motivo, $antes = null, $despues = null): void {
    $u = usuario_actual();
    $st = db()->prepare('INSERT INTO historial (usuario_id, usuario_nombre, entidad, entidad_id, accion, motivo, antes, despues, fecha) VALUES (?,?,?,?,?,?,?,?,?)');
    $st->execute([
        $u['id'] ?? null, $u['nombre'] ?? 'Instalador', $entidad, $id, $accion, $motivo,
        $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        $despues === null ? null : json_encode($despues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ahora(),
    ]);
}

/* ---------- Lectura ---------- */
function producto(string $id): ?array {
    $st = db()->prepare('SELECT * FROM productos WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return null;
    $f = db()->prepare('SELECT nombre, url FROM fuentes WHERE producto_id = ? ORDER BY orden, id');
    $f->execute([$id]);
    $p['fuentes'] = $f->fetchAll();
    return $p;
}
function oferta(int $id): ?array {
    $st = db()->prepare('SELECT * FROM ofertas WHERE id = ?');
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o) return null;
    $p = db()->prepare('SELECT producto_id FROM oferta_productos WHERE oferta_id = ? ORDER BY producto_id');
    $p->execute([$id]);
    $o['para'] = $p->fetchAll(PDO::FETCH_COLUMN);
    return $o;
}
function es_leche(array $p): bool { return ($p['categoria'] ?? 'leche') === 'leche'; }
function medida_producto(array $p): string {
    $c = (int)$p['contenido']; $u = $p['unidad'] ?? 'ml';
    if ($u === 'un') return $c . ' un';
    if ($c >= 1000) return str_replace('.', ',', (string)($c / 1000)) . ($u === 'g' ? ' kg' : ' L');
    return $c . ' ' . $u;
}
function nombre_producto(array $p): string {
    if (es_leche($p)) {
        $n = 'Leche ' . $p['grasa'];
        if ($p['linea'] !== 'natural') $n .= ' ' . ($p['linea'] === 'zerolacto' ? 'Zerolacto' : ($p['linea'] === 'cremosa' ? 'Cremosa' : $p['linea']));
    } else {
        $n = mb_strtoupper(mb_substr($p['categoria'], 0, 1)) . mb_substr($p['categoria'], 1) . ($p['variedad'] ? ' ' . $p['variedad'] : '');
    }
    if (!empty($p['sabor'])) $n .= ' ' . $p['sabor'];
    $v = medida_producto($p);
    return $p['marca'] . ' · ' . $n . ' · ' . ((int)$p['unidades'] > 1 ? $p['unidades'] . ' × ' . $v : $v) . ($p['envase'] ? ' · ' . $p['envase'] : '');
}

/* Datos en el formato que usa el motor del sitio público (assets/js/engine.js) */
function datos_publicos(): array {
    $pdo = db();
    $fuentes = [];
    foreach ($pdo->query('SELECT producto_id, nombre, url FROM fuentes ORDER BY orden, id') as $f) {
        $fuentes[$f['producto_id']][] = ['nombre' => $f['nombre'], 'url' => $f['url']];
    }
    $catalogo = [];
    foreach ($pdo->query('SELECT * FROM productos WHERE activo = 1 ORDER BY id') as $p) {
        $catalogo[] = [
            'id' => $p['id'], 'categoria' => $p['categoria'], 'marca' => $p['marca'], 'variedad' => $p['variedad'] ?: null,
            'grasa' => $p['grasa'] ?: null, 'lactosa' => $p['lactosa'] === null ? null : (bool)$p['lactosa'], 'linea' => $p['linea'] ?: null,
            'sabor' => $p['sabor'] ?: null, 'unidades' => (int)$p['unidades'],
            'ml' => $p['unidad'] === 'ml' ? (int)$p['contenido'] : null, 'g' => $p['unidad'] === 'g' ? (int)$p['contenido'] : null, 'cuenta' => $p['unidad'] === 'un' ? (int)$p['contenido'] : null,
            'envase' => $p['envase'] ?: null, 'envaseCandidato' => $p['envase_candidato'] ?: null,
            'ean' => $p['ean'] ?: null, 'estadoEan' => $p['estado_ean'] ?: null, 'packTienda' => (bool)$p['pack_tienda'],
            'fuentes' => $fuentes[$p['id']] ?? [],
        ];
    }
    $activos = array_flip(array_column($catalogo, 'id'));
    $para = [];
    foreach ($pdo->query('SELECT oferta_id, producto_id FROM oferta_productos') as $r) {
        if (isset($activos[$r['producto_id']])) $para[$r['oferta_id']][] = $r['producto_id'];
    }
    // Último precio por oferta y producto, solo para ofertas con identidad confirmada
    $precios = [];
    $sql = 'SELECT pr.* FROM precios pr JOIN ofertas o ON o.id = pr.oferta_id AND o.identidad = "mismo_ean"
            JOIN (SELECT oferta_id, producto_id, MAX(capturado) m FROM precios GROUP BY oferta_id, producto_id) ult
              ON ult.oferta_id = pr.oferta_id AND ult.producto_id = pr.producto_id AND ult.m = pr.capturado
            ORDER BY pr.id DESC';
    foreach ($pdo->query($sql) as $pr) {
        $k = $pr['oferta_id'] . '|' . $pr['producto_id'];
        if (isset($precios[$k])) continue;
        $precios[$k] = ['producto' => $pr['producto_id'], 'precio' => (int)$pr['precio_clp'], 'tipo' => $pr['tipo'], 'stock' => $pr['stock'],
            'comuna' => $pr['comuna'], 'capturado' => $pr['capturado'], 'fuente' => $pr['fuente_url'], 'despacho' => $pr['despacho']];
    }
    $observaciones = [];
    foreach ($pdo->query('SELECT * FROM ofertas ORDER BY id') as $o) {
        if (empty($para[$o['id']])) continue;
        $ps = [];
        foreach ($para[$o['id']] as $pid) if (isset($precios[$o['id'] . '|' . $pid])) $ps[] = $precios[$o['id'] . '|' . $pid];
        $observaciones[] = ['id' => (int)$o['id'], 'tienda' => $o['tienda'], 'grupo' => $o['grupo'], 'para' => $para[$o['id']], 'identidad' => $o['identidad'],
            'ean' => $o['ean'] ?: null, 'titulo' => $o['titulo'], 'url' => $o['url'], 'nota' => $o['nota'] ?: null, 'precios' => $ps];
    }
    $fuera = $pdo->query('SELECT ean, descripcion, url FROM referencias_externas ORDER BY ean')->fetchAll();
    $corte = $pdo->query('SELECT MAX(fecha) FROM historial')->fetchColumn();
    return ['corte' => $corte ? substr((string)$corte, 0, 10) : date('Y-m-d'), 'catalogo' => $catalogo, 'observaciones' => $observaciones, 'fueraDeRecuento' => $fuera];
}
