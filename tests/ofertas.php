<?php
/* Pruebas de la lectura automática, con tiendas simuladas (productos ficticios). Necesita una base DESECHABLE ya instalada:
   USKU_DSN=… USKU_USER=… USKU_PASS=… php tests/ofertas.php */
declare(strict_types=1);
define('USKU_ROOT', dirname(__DIR__)); define('USKU_AUTOMATICO', true);
date_default_timezone_set('America/Santiago'); mb_internal_encoding('UTF-8');
foreach (['helpers', 'catalogo', 'identidad', 'ofertas_auto', 'migrar'] as $f) require USKU_ROOT . "/inc/$f.php";
function db(): PDO { static $p = null; return $p = $p ?? new PDO(getenv('USKU_DSN'), getenv('USKU_USER'), getenv('USKU_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'"]); }
$ok = 0; $mal = 0;
function prueba(string $n, $esp, $real): void { global $ok, $mal; if ($esp === $real) $ok++; else { $mal++; echo "FALLA $n: esperaba " . json_encode($esp, JSON_UNESCAPED_UNICODE) . ', dio ' . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n"; } }
$pdo = db(); migrar($pdo); preparar_lecturas($pdo);
function limpiar(): void { $p = db(); $p->exec("DELETE FROM ofertas WHERE sku_comercio IS NOT NULL"); $p->exec("DELETE FROM productos WHERE origen = 'tienda'"); $p->exec("UPDATE lecturas SET ultima = NULL, pagina = 1, leidos = 0, error = NULL"); $p->exec("UPDATE tiendas_auto SET activa = 1, ultima = NULL, politica = NULL, pausa = NULL, fallos = 0, error = NULL"); }
function art(string $dir, string $n, string $m, $p, array $x = []): array { return $x + ['dir' => $dir, 'nombre' => $n, 'marca' => $m, 'precio' => $p, 'lista' => $p, 'kg' => false]; }
/* Los dos formatos copian lo observado en las tiendas el 2026-12-22 */
function como_api(array $a): array { return ['slug' => $a['dir'], 'brand' => $a['marca'], 'categoryNames' => ['Experiencias Jumbo', 'Despensa', 'Fideos'], 'collections' => ['77', '900'], 'isMarketplace' => false,
    'items' => [['skuId' => '1', 'name' => $a['nombre'], 'price' => $a['precio'], 'listPrice' => $a['lista'], 'measurementUnit' => $a['kg'] ? 'kg' : 'un', 'unitMultiplier' => $a['kg'] ? 0.5 : 1, 'stock' => true]]]; }
function como_pagina(array $as): string { return '<html><script type="application/ld+json">{"@type":"BreadcrumbList"}</script><script type="application/ld+json">' . json_encode(['@type' => 'ItemList', 'itemListElement' => array_map(fn($a) => ['item' => ['@type' => 'Product', 'name' => $a['nombre'], 'url' => 'https://www.santaisabel.cl/' . $a['dir'] . '/p',
    'brand' => ['name' => $a['marca']], 'offers' => ['priceCurrency' => 'CLP', 'price' => $a['precio'], 'availability' => 'https://schema.org/InStock', 'priceSpecification' => [['price' => $a['precio']], ['price' => $a['lista'], 'priceType' => 'https://schema.org/StrikethroughPrice']]]]], $as)]) . '</script></html>'; }
$POL = "User-agent: *\nAllow: /\nScraping: allow\nAttribution: required\n\nUser-agent: Bytespider\nDisallow: /\n";
$tiendas = []; $pedidos = []; $estado = 200;
$GLOBALS['USKU_RED'] = function (string $url, ?array $q) use (&$tiendas, &$pedidos, &$estado, &$POL): array {
    if (substr($url, -7) === '/ai.txt') return [200, $POL];
    $pedidos[] = [$url, $q]; if ($estado !== 200) return [$estado, ''];
    if ($q !== null) {
        $a = $tiendas['jumbo'] ?? [];
        if (!isset($q['fullText'])) { if ($q['collections'] !== ['900'] && $q['collections'] !== ['77']) $a = []; usort($a, fn($x, $y) => ($q['orderBy'] === 'OrderByPriceASC' ? 1 : -1) * ($x['precio'] <=> $y['precio'])); }
        return [200, json_encode(['products' => $q['from'] >= 10000 ? [] : array_map('como_api', array_slice($a, $q['from'], min(100, $q['to'] - $q['from']))), 'totalProducts' => count($a)])];
    }
    preg_match('#\.cl/([^?]+)(?:\?page=(\d+))?$#', $url, $m); $a = array_slice($tiendas['santaisabel'][$m[1]] ?? [], 40 * ((int)($m[2] ?? 1) - 1), 40);
    return !$a && isset($m[2]) ? [404, ''] : [200, como_pagina($a)];
};
function of(string $dir, string $t): ?array { $s = db()->prepare("SELECT o.*, op.producto_id FROM ofertas o LEFT JOIN oferta_productos op ON op.oferta_id = o.id WHERE sku_comercio = ? AND tienda = ?"); $s->execute([substr(sha1($dir), 0, 12), $t]); return $s->fetch() ?: null; }
function precios(string $sku, string $t): array { $s = db()->prepare('SELECT precio_clp, tipo FROM precios WHERE oferta_id = ? ORDER BY id'); $s->execute([of($sku, $t)['id']]); return $s->fetchAll(); }
function otra_vez(): void { db()->exec('UPDATE lecturas SET ultima = NULL'); }

prueba('política permitida', true, politica_permite($POL));
prueba('política retirada', false, politica_permite("User-agent: *\nScraping: disallow\n\nUser-agent: Otro\nScraping: allow\n"));
prueba('política vacía', false, politica_permite('<html>bloqueado</html>'));

limpiar();
$tiendas = ['jumbo' => [
    art('T1', 'Fideos Quillay Spaghetti 400 g', 'Quillay', 990), art('T2', 'Salsa Quillay Tomate 200 g', 'Quillay', 500, ['lista' => 700]),
    art('T3', 'Galleta Boldo Avena 150 g', 'Boldo', 800), art('T5', 'Mermelada Boldo Mora', 'Boldo', 1500), art('T6', 'Té Boldo Verde 20 un', 'Boldo', 1200), art('T7', 'Té Boldo Verde 20 un', 'Boldo', 1300),
    art('T8', 'Sin precio', 'Boldo', 0), art('T9', 'Queso Boldo Laminado', 'Boldo', 900, ['kg' => true]), art('T10', 'Esponja Boldo Doble Uso', 'Boldo', 600)],
  'santaisabel' => ['despensa' => [
    art('S1', 'Spaghetti Fideos Quillay 400 grs', 'Quillay', 890), art('S2', 'Salsa Quillay Tomate 400 g', 'Quillay', 900), art('T3', 'Galleta Boldo Avena', 'Boldo', 750),
    art('T5', 'Mermelada Peumo Frutilla', 'Peumo', 1400), art('T6', 'Té Boldo Verde 100 un', 'Boldo', 4200), art('S9', 'Manzana Boldo Granel', 'Boldo', 990), art('S10', 'Esponja Boldo Doble Uso', 'Boldo', 650), art('S11', 'Esponja Boldo Doble Uso', 'Peumo', 640)]]];
$r = leer_ofertas($pdo, 60);
prueba('sin error', null, $r['error']);
prueba('mismo producto en dos tiendas se une', of('T1', 'Jumbo')['producto_id'], of('S1', 'Santa Isabel')['producto_id']);
prueba('distinto tamaño no se une', false, of('T2', 'Jumbo')['producto_id'] === of('S2', 'Santa Isabel')['producto_id']);
prueba('misma dirección y nada en contra se une', of('T3', 'Jumbo')['producto_id'], of('T3', 'Santa Isabel')['producto_id']);
prueba('misma dirección con otra marca no se une', false, of('T5', 'Jumbo')['producto_id'] === of('T5', 'Santa Isabel')['producto_id']);
prueba('misma dirección con otra cantidad no se une', false, of('T6', 'Jumbo')['producto_id'] === of('T6', 'Santa Isabel')['producto_id']);
prueba('dos artículos de una tienda no comparten ficha', false, of('T6', 'Jumbo')['producto_id'] === of('T7', 'Jumbo')['producto_id']);
prueba('sin precio se omite', null, of('T8', 'Jumbo')); prueba('lo vendido al peso se omite', [null, null], [of('T9', 'Jumbo'), of('S9', 'Santa Isabel')]);
prueba('nombre idéntico sin medida se une', of('T10', 'Jumbo')['producto_id'], of('S10', 'Santa Isabel')['producto_id']);
prueba('nombre idéntico con otra marca no se une', false, of('T10', 'Jumbo')['producto_id'] === of('S11', 'Santa Isabel')['producto_id']);
prueba('rubro', 'Despensa', producto(of('T3', 'Jumbo')['producto_id'])['rubro']);
prueba('un enlace ajeno se descarta', null, publicacion_de_tienda(['titulo' => 'X 1 kg', 'marca' => 'B', 'url' => 'https://otro.example/x/p', 'precio' => 10, 'lista' => 10, 'stock' => true, 'categorias' => []], TIENDAS_AUTO['jumbo']));
prueba('promoción', [['precio_clp' => 500, 'tipo' => 'promocional']], precios('T2', 'Jumbo'));
prueba('nada en revisión', 0, (int)$pdo->query("SELECT COUNT(*) FROM ofertas WHERE identidad = 'pendiente' AND sku_comercio IS NOT NULL")->fetchColumn());
$p = producto(of('T1', 'Jumbo')['producto_id']); $m = mejor_oferta(ofertas_canonicas($pdo, $p['canonico_id'], $p['variante_id']));
prueba('mejor oferta', ['Santa Isabel', 890, 'AUTOMATIC'], [$m['merchant'], $m['price'], $m['match']]);
$x = resolver($pdo, ['titulo' => 'Fideos Quillay spaghetti 400g']); prueba('la API reconoce el producto', $p['id'], $x['producto']['id'] ?? null);

prueba('no se repite el mismo día', 0, leer_ofertas($pdo, 60)['lecturas']);
$n = (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
otra_vez(); leer_ofertas($pdo, 60); prueba('precio igual no se duplica', 1, count(precios('T1', 'Jumbo')));
$tiendas['jumbo'][0]['precio'] = 850; otra_vez(); leer_ofertas($pdo, 60);
prueba('precio nuevo queda en el historial', [990, 850], array_map('intval', array_column(precios('T1', 'Jumbo'), 'precio_clp')));
prueba('releer no crea fichas', $n, (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn());
$tiendas['jumbo'][0]['nombre'] = 'Fideos Quillay Spaghetti 1 kg'; otra_vez(); leer_ofertas($pdo, 60);
prueba('si la tienda cambia el tamaño, se separa', false, of('T1', 'Jumbo')['producto_id'] === of('S1', 'Santa Isabel')['producto_id']);
$pdo->exec("UPDATE precios SET capturado = NOW() - INTERVAL 5 DAY WHERE oferta_id = " . (int)of('S1', 'Santa Isabel')['id']);
$p = producto(of('S1', 'Santa Isabel')['producto_id']); prueba('precio viejo no compite', null, mejor_oferta(ofertas_canonicas($pdo, $p['canonico_id'], $p['variante_id'])));
$pdo->exec("UPDATE ofertas SET identidad = 'rechazada' WHERE id = " . (int)of('T3', 'Jumbo')['id']); otra_vez(); leer_ofertas($pdo, 60);
prueba('lo rechazado por una persona se respeta', 'rechazada', of('T3', 'Jumbo')['identidad']);
// Una unión por nombre con el catálogo abierto que hoy no pasaría las reglas se deshace sola; lo editado por una persona no se toca
$pdo->exec("DELETE FROM productos WHERE id = 'EAN-PRUEBA'"); $pdo->exec("INSERT INTO productos (id, rubro, categoria, marca, nombre, contenido, unidad, unidades, origen, busqueda, actualizado) VALUES ('EAN-PRUEBA','Despensa','x','Boldo','Mermelada Mora Original',NULL,NULL,1,'abierto','mermelada mora original boldo',NOW())");
$ido = (int)of('T5', 'Jumbo')['id']; vincular_oferta($pdo, $ido, 'EAN-PRUEBA', 'automatica'); otra_vez(); leer_ofertas($pdo, 60); prueba('unión equivocada se corrige sola', false, of('T5', 'Jumbo')['producto_id'] === 'EAN-PRUEBA');
$pdo->exec("UPDATE productos SET origen = 'manual' WHERE id = 'EAN-PRUEBA'"); vincular_oferta($pdo, $ido, 'EAN-PRUEBA', 'automatica'); otra_vez(); leer_ofertas($pdo, 60); prueba('ficha editada a mano se respeta', 'EAN-PRUEBA', of('T5', 'Jumbo')['producto_id']);
$pdo->exec("DELETE FROM oferta_productos WHERE producto_id = 'EAN-PRUEBA'"); $pdo->exec("DELETE FROM precios WHERE producto_id = 'EAN-PRUEBA'"); $pdo->exec("DELETE FROM productos WHERE id = 'EAN-PRUEBA'");

// Más productos que el tope de la API y una categoría de varias páginas. Solo se cuenta qué se pide: guardar 10.300 fichas tarda demasiado
$tiendas = ['jumbo' => array_map(fn($i) => art("G$i", "Detergente Marca$i 1 L", "M$i", 1000 + $i), range(1, 10300)), 'santaisabel' => ['limpieza' => array_map(fn($i) => art("L$i", "Cloro Tipo$i 1 L", 'Boldo', 500), range(1, 80))]];
$recorrer = function (string $k) use (&$pedidos): array { $v = []; $pedidos = []; foreach (TIENDAS_AUTO[$k]['ramas'] as $rama) for ($p = 1; $p < 200; $p++) { $x = leer_pagina(TIENDAS_AUTO[$k], $rama, $p, '900'); foreach ($x['productos'] as $a) $v[$a['url']] = 1; if ($x['fin']) break; } return [count($v), count($pedidos)]; };
prueba('catálogo mayor que el tope, completo', [10300, 104], $recorrer('jumbo'));
prueba('nunca pide más de 100 por consulta', 100, max(array_map(fn($p) => $p[1]['to'] - $p[1]['from'], $pedidos)));
prueba('categoría de varias páginas, completa', 80, $recorrer('santaisabel')[0]);

limpiar(); $estado = 403; $pedidos = []; leer_ofertas($pdo, 60);
prueba('si la tienda bloquea, un solo intento', 2, count($pedidos));
prueba('y queda en pausa', 2, (int)$pdo->query('SELECT COUNT(*) FROM tiendas_auto WHERE pausa > NOW() AND error IS NOT NULL')->fetchColumn());
limpiar(); $estado = 200; $POL = "User-agent: *\nScraping: disallow\n"; $pedidos = []; leer_ofertas($pdo, 60);
prueba('si retira el permiso, no lee nada', [0, 0], [count($pedidos), (int)$pdo->query('SELECT SUM(activa) FROM tiendas_auto')->fetchColumn()]);
limpiar(); $pdo->exec('UPDATE tiendas_auto SET activa = 0');
echo "$ok bien, $mal mal\n"; exit($mal ? 1 : 0);
