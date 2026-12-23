<?php
/* USKU · consultas del sitio al catálogo completo (solo lectura)
   ?q=&rubro=&categoria=&marca=&pagina=  lista · ?ids=a,b  fichas con tiendas · ?eans=…  fichas por código · ?parecidos=id */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=30');

$g = function (string $k): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim(mb_substr($_GET[$k], 0, 2000)) : ''; };
$salir = function (array $b, int $c = 200): void { http_response_code($c); echo json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$lista = function (string $s): array { return array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', $s))))), 0, 100); };
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $salir(['error' => 'Solo lectura: usa GET.'], 405);

if ($g('ids') !== '' || $g('eans') !== '') {
    if ($g('ids') !== '') { $campo = 'id'; $v = $lista($g('ids')); }
    else { $campo = 'ean'; $v = []; foreach ($lista($g('eans')) as $e) foreach (variantes_ean($e) as $x) $v[] = $x; }
    if (!$v) $salir(['productos' => [], 'observaciones' => []]);
    $st = db()->prepare("SELECT * FROM productos WHERE activo = 1 AND $campo IN (" . implode(',', array_fill(0, count($v), '?')) . ')');
    $st->execute($v);
    $filas = $st->fetchAll();
    // En una ficha se explica en qué se basa cada coincidencia; en listas largas no hace falta
    $salir(['productos' => productos_js($filas), 'observaciones' => observaciones_js(array_column($filas, 'id'), count($filas) <= 10)]);
}
if ($g('parecidos') !== '') {
    $p = producto($g('parecidos'));
    if (!$p) $salir(['productos' => []]);
    $st = db()->prepare('SELECT * FROM productos WHERE activo = 1 AND marca = ? AND categoria = ? AND id <> ? ORDER BY MATCH(busqueda) AGAINST (?) DESC, id LIMIT 6');
    $st->execute([$p['marca'], $p['categoria'], $p['id'], normalizar($p['nombre'] ?: nombre_producto($p))]);
    $filas = $st->fetchAll();
    $salir(['productos' => productos_js($filas), 'observaciones' => observaciones_js(array_column($filas, 'id'))]);
}
$pag = max(1, min(5000, (int)$g('pagina')));
$f = ['q' => mb_substr($g('q'), 0, 200), 'rubro' => $g('rubro'), 'categoria' => $g('categoria'), 'marca' => $g('marca')];
list($total, $filas) = buscar_productos($f, $pag);
$cats = [];
if ($f['rubro'] !== '' && $f['q'] === '') {
    $st = db()->prepare('SELECT categoria, COUNT(*) total FROM productos WHERE activo = 1 AND rubro = ? GROUP BY categoria ORDER BY total DESC');
    $st->execute([$f['rubro']]);
    foreach ($st as $c) $cats[] = ['categoria' => $c['categoria'], 'total' => (int)$c['total']];
}
$salir(['total' => $total, 'pagina' => $pag, 'paginas' => (int)ceil($total / POR_PAGINA), 'categorias' => $cats, 'productos' => productos_js($filas), 'observaciones' => observaciones_js(array_column($filas, 'id'))]);
