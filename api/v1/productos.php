<?php
/* USKU · API de solo consulta. GET ?ean=… | ?id=… | ?q=…&pagina=… */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=60');

function salir(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') salir(405, ['error' => 'Solo lectura: usa GET.']);

$ean = preg_replace('/\D/', '', (string)($_GET['ean'] ?? ''));
$id = strtoupper(trim((string)($_GET['id'] ?? '')));
$pdo = db();

if ($ean !== '') {
    if (!ean_valido($ean)) salir(200, ['estado' => 'no_confirmado', 'codigo' => $ean, 'motivo' => 'El código no supera el dígito de control. No se corrige automáticamente.', 'precio_clp' => null, 'stock' => null]);
    $id = (string)id_por_ean($ean);
    if ($id === '') {
        $r = $pdo->prepare('SELECT descripcion, url FROM referencias_externas WHERE ean = ?');
        $r->execute([$ean]);
        $ext = $r->fetch();
        salir(200, ['estado' => 'no_confirmado', 'codigo' => $ean, 'motivo' => $ext ? 'Corresponde a ' . $ext['descripcion'] . ', fuera del catálogo actual.' : 'Código válido, sin ficha en el catálogo.', 'precio_clp' => null, 'stock' => null]);
    }
} elseif ($id === '') {
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q === '') salir(400, ['error' => 'Indica ean, id o q.']);
    $pag = max(1, min(1000, (int)($_GET['pagina'] ?? 1)));
    list($total, $filas) = buscar_productos(['q' => mb_substr($q, 0, 200)], $pag);
    if (!$total) salir(404, ['estado' => 'sin_resultados']);
    salir(200, ['estado' => 'resultados', 'total' => $total, 'pagina' => $pag, 'productos' => array_map(function ($p) {
        return ['id_piloto' => $p['id'], 'ean' => $p['ean'], 'estado_ean' => $p['estado_ean'], 'marca' => $p['marca'], 'nombre' => nombre_producto($p), 'rubro' => $p['rubro']];
    }, $filas)]);
}

$p = producto($id);
if (!$p || !$p['activo']) salir(404, ['estado' => 'sin_resultados']);

$st = $pdo->prepare('SELECT o.* FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id WHERE op.producto_id = ? ORDER BY o.id');
$st->execute([$p['id']]);
$tiendas = [];
$pr = $pdo->prepare('SELECT precio_clp, tipo, stock, comuna, capturado, fuente_url, promos FROM precios WHERE oferta_id = ? AND producto_id = ? ORDER BY capturado DESC, id DESC LIMIT 1');
foreach ($st->fetchAll() as $o) {
    $precio = null;
    if (in_array($o['identidad'], ['mismo_ean', 'revisada', 'automatica'], true)) { $pr->execute([$o['id'], $p['id']]); $precio = $pr->fetch() ?: null; }
    $tiendas[] = [
        'tienda' => $o['tienda'], 'grupo' => $o['grupo'], 'identidad' => $o['identidad'], 'url' => $o['url'],
        'precio_clp' => $precio ? (int)$precio['precio_clp'] : null, 'tipo_precio' => $precio['tipo'] ?? null,
        'stock' => $precio['stock'] ?? null, 'comuna' => $precio['comuna'] ?? null, 'capturado' => $precio['capturado'] ?? null,
        'fuente_precio' => $precio['fuente_url'] ?? null, 'ofertas_con_condicion' => promos_de($precio['promos'] ?? null),
    ];
}
$confirmadas = array_values(array_filter($tiendas, function ($t) { return $t['identidad'] === 'mismo_ean'; }));
salir(200, [
    'id_piloto' => $p['id'], 'ean' => $p['ean'], 'estado_ean' => $p['estado_ean'], 'marca' => $p['marca'], 'nombre' => nombre_producto($p), 'variedad' => $p['variedad'] ?? null,
    'rubro' => $p['rubro'], 'categoria' => $p['categoria'], 'envase' => $p['envase'], 'contenido' => $p['contenido'] === null ? null : (int)$p['contenido'], 'unidad' => $p['unidad'], 'unidades' => (int)$p['unidades'],
    'estado' => $p['estado_ean'] === 'documentado' ? 'coincidencia_exacta' : ($p['estado_ean'] === 'sin_verificar' ? 'ean_sin_verificar' : ($p['ean'] ? 'ean_candidato' : 'sin_ean')),
    'tiendas_mismo_ean' => array_column($confirmadas, 'tienda'),
    'tiendas' => $tiendas,
    'fuentes' => array_column($p['fuentes'], 'url'),
    'ficha' => '/#/producto/' . $p['id'],
]);
