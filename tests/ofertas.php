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
function limpiar(): void { $p = db(); $p->exec("DELETE FROM ofertas WHERE sku_comercio IS NOT NULL"); $p->exec("DELETE FROM productos WHERE origen = 'tienda'"); $p->exec("DELETE FROM lecturas WHERE marca <> ''"); $p->exec("UPDATE lecturas SET ultima = NULL, total = NULL, error = NULL"); $p->exec("UPDATE tiendas_auto SET activa = 1, ultima = NULL, politica = NULL, pausa = NULL, fallos = 0, error = NULL"); }
function art(string $sku, string $n, string $m, int $p, array $x = []): array { return $x + ['productId' => $sku, 'sku' => $sku, 'productName' => $n, 'brand' => $m, 'price' => $p, 'listPrice' => $p, 'link' => "/x-$sku/p", 'available' => true]; }
$POL = "User-agent: *\nAllow: /\nScraping: allow\nAttribution: required\n\nUser-agent: Bytespider\nDisallow: /\nScraping: disallow\n";
$tiendas = []; $pedidos = []; $estado = 200;
$GLOBALS['USKU_RED'] = function (string $url, ?array $q) use (&$tiendas, &$pedidos, &$estado, &$POL): array {
    if ($q === null) return [200, $POL];
    $pedidos[] = $q; if ($estado !== 200) return [$estado, ''];
    $h = strpos($url, 'jumbo') ? 'jumbo' : 'santaisabel'; $a = $tiendas[$h][$q['collections'][0]] ?? [];
    if (!empty($q['brands'])) $a = array_values(array_filter($a, fn($x) => in_array($x['brand'], $q['brands'], true)));
    if ($q['orderBy'] === 'OrderByNameASC') $a = array_reverse($a);
    return [200, json_encode(['products' => array_slice($a, $q['from'], min(100, $q['to'])), 'totalProducts' => count($a)])];
};
function of(string $sku, string $t): ?array { $s = db()->prepare("SELECT o.*, op.producto_id FROM ofertas o LEFT JOIN oferta_productos op ON op.oferta_id = o.id WHERE sku_comercio = ? AND tienda = ?"); $s->execute([$sku, $t]); return $s->fetch() ?: null; }
function precios(string $sku, string $t): array { $s = db()->prepare('SELECT precio_clp, tipo FROM precios WHERE oferta_id = ? ORDER BY id'); $s->execute([of($sku, $t)['id']]); return $s->fetchAll(); }
function otra_vez(): void { db()->exec('UPDATE lecturas SET ultima = NULL'); }

prueba('política permitida', true, politica_permite($POL));
prueba('política retirada', false, politica_permite("User-agent: *\nScraping: disallow\n\nUser-agent: Otro\nScraping: allow\n"));
prueba('política vacía', false, politica_permite('<html>bloqueado</html>'));

limpiar();
$tiendas = ['jumbo' => ['despensa' => [
    art('T1', 'Fideos Quillay Spaghetti 400 g', 'Quillay', 990), art('T2', 'Salsa Quillay Tomate 200 g', 'Quillay', 500, ['listPrice' => 700]),
    art('T3', 'Galleta Boldo Avena 150 g', 'Boldo', 800), art('T5', 'Mermelada Boldo Mora', 'Boldo', 1500), art('T6', 'Té Boldo Verde 20 un', 'Boldo', 1200), art('T7', 'Té Boldo Verde 20 un', 'Boldo', 1300),
    art('T8', 'Sin precio', 'Boldo', 0), art('T9', 'Enlace ajeno 1 kg', 'Boldo', 900, ['link' => 'https://otro.example/p'])]],
  'santaisabel' => ['despensa' => [
    art('S1', 'Spaghetti Fideos Quillay 400 grs', 'Quillay', 890), art('S2', 'Salsa Quillay Tomate 400 g', 'Quillay', 900), art('T3', 'Galleta Boldo Avena', 'Boldo', 750),
    art('T5', 'Mermelada Peumo Frutilla', 'Peumo', 1400), art('T6', 'Té Boldo Verde 100 un', 'Boldo', 4200)]]];
$r = leer_ofertas($pdo, 60);
prueba('sin error', null, $r['error']);
prueba('mismo producto en dos tiendas se une', of('T1', 'Jumbo')['producto_id'], of('S1', 'Santa Isabel')['producto_id']);
prueba('distinto tamaño no se une', false, of('T2', 'Jumbo')['producto_id'] === of('S2', 'Santa Isabel')['producto_id']);
prueba('mismo código interno y nada en contra se une', of('T3', 'Jumbo')['producto_id'], of('T3', 'Santa Isabel')['producto_id']);
prueba('mismo código interno con otra marca no se une', false, of('T5', 'Jumbo')['producto_id'] === of('T5', 'Santa Isabel')['producto_id']);
prueba('mismo código interno con otra cantidad no se une', false, of('T6', 'Jumbo')['producto_id'] === of('T6', 'Santa Isabel')['producto_id']);
prueba('dos artículos de una tienda no comparten ficha', false, of('T6', 'Jumbo')['producto_id'] === of('T7', 'Jumbo')['producto_id']);
prueba('sin precio se omite', null, of('T8', 'Jumbo')); prueba('enlace ajeno se omite', null, of('T9', 'Jumbo'));
prueba('promoción', [['precio_clp' => 500, 'tipo' => 'promocional']], precios('T2', 'Jumbo'));
prueba('nada en revisión', 0, (int)$pdo->query("SELECT COUNT(*) FROM ofertas WHERE identidad = 'pendiente' AND sku_comercio IS NOT NULL")->fetchColumn());
$p = producto(of('T1', 'Jumbo')['producto_id']); $m = mejor_oferta(ofertas_canonicas($pdo, $p['canonico_id'], $p['variante_id']));
prueba('mejor oferta', ['Santa Isabel', 890, 'AUTOMATIC'], [$m['merchant'], $m['price'], $m['match']]);
$x = resolver($pdo, ['titulo' => 'Fideos Quillay spaghetti 400g']); prueba('la API reconoce el producto', $p['id'], $x['producto']['id'] ?? null);

prueba('no se repite el mismo día', 0, leer_ofertas($pdo, 60)['lecturas']);
$n = (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
otra_vez(); leer_ofertas($pdo, 60); prueba('precio igual no se duplica', 1, count(precios('T1', 'Jumbo')));
$tiendas['jumbo']['despensa'][0]['price'] = 850; otra_vez(); leer_ofertas($pdo, 60);
prueba('precio nuevo queda en el historial', [990, 850], array_map('intval', array_column(precios('T1', 'Jumbo'), 'precio_clp')));
prueba('releer no crea fichas', $n, (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn());
$tiendas['jumbo']['despensa'][0]['productName'] = 'Fideos Quillay Spaghetti 1 kg'; otra_vez(); leer_ofertas($pdo, 60);
prueba('si la tienda cambia el tamaño, se separa', false, of('T1', 'Jumbo')['producto_id'] === of('S1', 'Santa Isabel')['producto_id']);
$pdo->exec("UPDATE precios SET capturado = NOW() - INTERVAL 5 DAY WHERE oferta_id = " . (int)of('S1', 'Santa Isabel')['id']);
$p = producto(of('S1', 'Santa Isabel')['producto_id']); prueba('precio viejo no compite', null, mejor_oferta(ofertas_canonicas($pdo, $p['canonico_id'], $p['variante_id'])));
$pdo->exec("UPDATE ofertas SET identidad = 'rechazada' WHERE id = " . (int)of('T3', 'Jumbo')['id']); otra_vez(); leer_ofertas($pdo, 60);
prueba('lo rechazado por una persona se respeta', 'rechazada', of('T3', 'Jumbo')['identidad']);

limpiar(); $tiendas = ['jumbo' => ['limpieza' => array_map(fn($i) => art("G$i", "Detergente Marca" . ($i % 6) . " Tipo$i 1 L", 'Marca' . ($i % 6), 1000 + $i), range(1, 420))]]; $pedidos = [];
leer_ofertas($pdo, 60);
prueba('categoría grande completa', 420, (int)$pdo->query("SELECT COUNT(*) FROM ofertas WHERE sku_comercio LIKE 'G%'")->fetchColumn());
prueba('nunca pide más de 100', true, max(array_column($pedidos, 'to')) <= 100 && max(array_column($pedidos, 'from')) === 0);

limpiar(); $estado = 403; $pedidos = []; leer_ofertas($pdo, 60);
prueba('si la tienda bloquea, un solo intento', 2, count($pedidos));
prueba('y queda en pausa', 2, (int)$pdo->query('SELECT COUNT(*) FROM tiendas_auto WHERE pausa > NOW() AND error IS NOT NULL')->fetchColumn());
limpiar(); $estado = 200; $POL = "User-agent: *\nScraping: disallow\n"; $pedidos = []; leer_ofertas($pdo, 60);
prueba('si retira el permiso, no lee nada', [0, 0], [count($pedidos), (int)$pdo->query('SELECT SUM(activa) FROM tiendas_auto')->fetchColumn()]);
limpiar(); $pdo->exec('UPDATE tiendas_auto SET activa = 0');
echo "$ok bien, $mal mal\n"; exit($mal ? 1 : 0);
