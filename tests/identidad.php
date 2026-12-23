<?php
/* Pruebas del motor de identidad: php tests/identidad.php
   Con una base DESECHABLE ya instalada también revisa el catálogo completo:
   USKU_DSN='mysql:host=127.0.0.1;port=3307;dbname=usku;charset=utf8mb4' USKU_USER=u USKU_PASS=p php tests/identidad.php */
declare(strict_types=1);
define('USKU_ROOT', dirname(__DIR__));
mb_internal_encoding('UTF-8');
foreach (['helpers', 'catalogo', 'identidad', 'publicacion', 'migrar'] as $f) require USKU_ROOT . "/inc/$f.php";
$ok = 0; $mal = 0;
function prueba(string $n, $esperado, $real): void { global $ok, $mal; if ($esperado === $real) $ok++; else { $mal++; echo "FALLA $n: esperaba " . json_encode($esperado, JSON_UNESCAPED_UNICODE) . ', dio ' . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n"; } }
$base = ['id' => 'X', 'categoria' => 'x', 'marca' => 'Marca A', 'nombre' => null, 'variedad' => null, 'grasa' => null, 'linea' => null, 'sabor' => null, 'modelo' => null, 'color' => null, 'capacidad' => null, 'contenido' => null, 'unidad' => null, 'unidades' => 1, 'envase' => null, 'ean' => null];
$audio = ['categoria' => 'audífonos', 'marca' => 'Sony', 'nombre' => 'Audífonos Inalámbricos Noise Cancelling', 'modelo' => 'WH-1000XM5', 'color' => 'Negro', 'contenido' => 1, 'unidad' => 'un'] + $base;
$cel = ['categoria' => 'celulares', 'marca' => 'Apple', 'nombre' => 'iPhone 15', 'modelo' => 'iPhone 15', 'color' => 'Negro', 'capacidad' => '128GB'] + $base;
$leche = ['categoria' => 'leche', 'marca' => 'Colun', 'grasa' => 'descremada', 'linea' => 'sin lactosa', 'contenido' => 1000, 'unidad' => 'ml'] + $base;
$fideo = ['categoria' => 'pastas', 'marca' => 'Marca A', 'nombre' => 'Spaghetti N°5', 'contenido' => 400, 'unidad' => 'g'] + $base;
$panal = ['categoria' => 'pañales', 'marca' => 'Marca B', 'nombre' => 'Pañales Talla G', 'contenido' => 48, 'unidad' => 'un'] + $base;
foreach ([
    ['Sony WH1000XM5 Black Audifonos', $audio, true, 'exacta'], ['Audífonos Inalámbricos Sony WH-1000XM5 Negro', $audio, true, 'exacta'], ['SONY WH 1000 XM5 negro oferta', $audio, true, 'exacta'],
    ['Sony WH-1000XM5', $audio, true, 'incompleta'], ['Sony WH-1000XM5 Plateado', $audio, true, 'distinta'], ['Sony WH-1000XM4 Negro', $audio, false, 'incompleta'],
    ['Funda para Sony WH-1000XM5 Negro', $audio, false, 'distinta'], ['Sony WH-1000XM5 Negro Reacondicionado', $audio, false, 'distinta'], ['Pack 2 Sony WH-1000XM5 Negro', $audio, true, 'distinta'],
    ['Apple iPhone 15 128GB Negro', $cel, true, 'exacta'], ['Apple iPhone 15 128 GB Black', $cel, true, 'exacta'], ['Apple iPhone 15 256GB Negro', $cel, true, 'distinta'], ['Apple iPhone 15 Pro 128GB Negro', $cel, false, 'distinta'],
    ['Apple iPhone 15 Negro', $cel, true, 'incompleta'],
    ['Leche Colun Descremada Sin Lactosa 1 L', $leche, true, 'exacta'], ['Leche descremada s/lactosa Colun 1000 cc', $leche, true, 'exacta'], ['Leche Colun Descremada 1 L', $leche, false, 'incompleta'],
    ['Leche Colun Semidescremada Sin Lactosa 1 L', $leche, false, 'incompleta'], ['Leche Colun Descremada Sin Lactosa 200 ml', $leche, true, 'distinta'], ['Leche Colun Descremada Sin Lactosa 6 x 1 L', $leche, true, 'distinta'],
    ['Marca A Spaghetti N°5 400 g', $fideo, true, 'exacta'], ['Marca A Spaghetti N°5 0,4 kg', $fideo, true, 'exacta'], ['Marca A Spaghetti N°6 400 g', $fideo, false, 'incompleta'], ['Marca C Spaghetti N°5 400 g', $fideo, false, 'incompleta'], ['Marca A Spaghetti N°5', $fideo, true, 'incompleta'],
    ['Pañales Marca B Talla G 48 unidades', $panal, true, 'exacta'], ['Pañales Marca B Talla G 60 un', $panal, true, 'distinta'], ['Pañales Marca B Talla M 48 un', $panal, false, 'incompleta'],
] as list($t, $p, $fam, $var)) { $c = comparar(extraer($t), $p); prueba("$t", [$fam, $var], [$c['familia'], $c['variante']]); }
$orig = ['categoria' => 'leche', 'marca' => 'Marca A', 'nombre' => 'Leche Chocolate Original', 'contenido' => 1000, 'unidad' => 'ml'] + $base;
prueba('original distingue', ['incompleta', 'exacta'], [comparar(extraer('Leche Marca A Chocolate 1 L'), $orig)['variante'], comparar(extraer('Leche Marca A Chocolate Original 1 L'), $orig)['variante']]);
prueba('miles', [1500, 'ml'], extraer('Bebida 1.500 ml')['medida']);
prueba('decimal', [1500, 'ml'], extraer('Bebida 1,5 L')['medida']);
prueba('pack', [350, 6], [extraer('Cerveza lata 6x350cc')['medida'][0], extraer('Cerveza lata 6x350cc')['unidades']]);
prueba('canónico ignora color y capacidad', clave_canonica($cel), clave_canonica(['color' => 'Azul', 'capacidad' => '256GB', 'id' => 'Y'] + $cel));
prueba('canónico separa sin lactosa', false, clave_canonica($leche) === clave_canonica(['linea' => 'natural'] + $leche));

if (getenv('USKU_DSN')) {
    $pdo = new PDO(getenv('USKU_DSN'), getenv('USKU_USER'), getenv('USKU_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $n = ['variante' => 0, 'familia' => 0, 'dudoso' => 0, 'ninguno' => 0]; $otra = 0; $falsas = 0; $t0 = microtime(true); $k = 0;
    foreach ($pdo->query("SELECT * FROM productos WHERE activo = 1 AND contenido IS NOT NULL ORDER BY SHA1(id) LIMIT 1000")->fetchAll() as $p) {
        $k++; $nom = $p['nombre'] ?: nombre_canonico($p); $med = fn($c) => ((int)$p['unidades'] > 1 ? $p['unidades'] . ' x ' : '') . "$c {$p['unidad']}";
        $r = resolver($pdo, ['titulo' => "$nom " . $med($p['contenido']), 'marca' => $p['marca']]); $n[$r['nivel']]++; if ($r['nivel'] === 'ninguno' && getenv('VER')) echo "NADA {$p['id']} {$p['marca']} | $nom | {$p['contenido']}{$p['unidad']} · {$r['motivo']}\n";
        if ($r['nivel'] === 'variante' && $r['producto']['id'] !== $p['id']) { $otra++; echo "OTRA {$p['id']} $nom → {$r['producto']['id']} {$r['producto']['nombre']}\n"; }
        // Un tamaño que no existe nunca debe confirmarse
        $r = resolver($pdo, ['titulo' => "$nom " . $med($p['contenido'] + 7), 'marca' => $p['marca']]);
        if ($r['nivel'] === 'variante' && (int)$r['producto']['contenido'] !== $p['contenido'] + 7) { $falsas++; echo "FALSA {$p['id']} $nom\n"; }
    }
    echo "Catálogo: $k títulos sin código · " . json_encode($n) . ' · ' . round((microtime(true) - $t0) / $k / 2 * 1000, 1) . " ms por consulta\n";
    prueba('ninguna apunta a otra ficha', 0, $otra); prueba('ningún tamaño falso confirmado', 0, $falsas);
}
echo "$ok bien, $mal mal\n"; exit($mal ? 1 : 0);
