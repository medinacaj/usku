<?php
/* Pruebas de la certeza de una publicación: php tests/publicacion.php
   Con una base DESECHABLE ya instalada (USKU_DSN, USKU_USER, USKU_PASS) prueba también las respuestas completas.
   Las direcciones son reales (vistas en buscadores el 2026-12-23); no se visita ninguna. */
declare(strict_types=1);
define('USKU_ROOT', dirname(__DIR__)); define('USKU_AUTOMATICO', true);
date_default_timezone_set('America/Santiago'); mb_internal_encoding('UTF-8');
foreach (['helpers', 'catalogo', 'identidad', 'publicacion', 'migrar'] as $f) require USKU_ROOT . "/inc/$f.php";
$ok = 0; $mal = 0;
function prueba(string $n, $esp, $real): void { global $ok, $mal; if ($esp === $real) $ok++; else { $mal++; echo "FALLA $n: esperaba " . json_encode($esp, JSON_UNESCAPED_UNICODE) . ', dio ' . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n"; } }
foreach ([
    ['https://super.lider.cl/ip/variedad/00780223007001', 'Lider', 'producto', '', '7802230070012'],
    ['https://www.lider.cl/ip/Leche-Entera-Sin-Lactosa-con-Tapa-1-L/00780292000739?utm=x', 'Lider', 'producto', 'Leche Entera Sin Lactosa con Tapa 1 L', '7802920007397'],
    ['https://www.lider.cl/v/leche-condensada-nestle', 'Lider', 'lista', '', ''],
    ['https://www.lider.cl/supermercado/product/sku/299105/Nestl%C3%A9-Crema-de-Leche-Caja', 'Lider', 'producto', 'Nestlé Crema de Leche Caja', ''],
    ['https://www.tottus.cl/tottus-cl/articulo/113134858/PACK%20NESCAFE%20TRADICION%20170%20GRS/113134859', 'Tottus', 'producto', 'PACK NESCAFE TRADICION 170 GRS', ''],
    ['https://www.mercadolibre.cl/leche-semi-descremada-sin-lactosa--1-lt-colun-sabroso/up/MLCU29016709', 'Mercado Libre', 'producto', 'leche semi descremada sin lactosa 1 lt colun sabroso', ''],
    ['https://listado.mercadolibre.cl/leche-colun', 'Mercado Libre', 'lista', '', ''],
    ['www.jumbo.cl/pack-leche-semidescremada-sin-lactosa-12-un-1-l-c-u/p', 'Jumbo', 'producto', 'pack leche semidescremada sin lactosa 12 un 1 l', ''],
    ['https://meli.la/2abCdE', 'meli.la', 'ilegible', '', ''], ['https://www.jumbo.cl/', 'Jumbo', 'lista', '', ''],
] as list($u, $t, $tipo, $tit, $ean)) { $e = leer_enlace($u); prueba($u, [$t, $tipo, $tit, $ean], [$e['tienda'], $e['tipo'], $e['titulo'], $e['ean']]); }
prueba('un texto sin enlace', null, leer_enlace('Leche Colun 1.5 L descremada'));
prueba('repone la coma', 'bebida cola 1.5 l', titulo_de_direccion('bebida-cola-1-5-l')); prueba('no inventa 6.1 L', 'pack leche 6 1 l', titulo_de_direccion('pack-leche-6-1-l'));
prueba('texto compartido', 'Galleta Boldo 80 g', leer_enlace('Mira este producto: Galleta Boldo 80 g https://meli.la/2ab')['texto']);

if (getenv('USKU_DSN')) {
    $pdo = new PDO(getenv('USKU_DSN'), getenv('USKU_USER'), getenv('USKU_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    // La búsqueda por texto solo ve lo ya guardado: se guarda, se prueba y se borra
    $borrar = function () use ($pdo) { $pdo->exec("DELETE FROM ofertas WHERE tienda = 'Tienda de prueba'"); $pdo->exec("DELETE FROM productos WHERE id LIKE 'PB-%'"); $pdo->exec("DELETE FROM comercios WHERE nombre = 'Tienda de prueba'"); };
    $borrar();
    $nuevo = function (string $id, string $n, ?string $ean, int $c, string $u, int $un = 1) use ($pdo) {
        $p = ['id' => $id, 'marca' => 'Quillayes', 'nombre' => $n, 'categoria' => 'x', 'contenido' => $c, 'unidad' => $u, 'ean' => $ean];
        $pdo->prepare("INSERT INTO productos (id, rubro, categoria, marca, nombre, ean, contenido, unidad, unidades, origen, busqueda, actualizado) VALUES (?,'Despensa','x','Quillayes',?,?,?,?,?,'tienda',?,NOW())")->execute([$id, $n, $ean, $c, $u, $un, texto_busqueda($p)]);
        asignar_canonicos($pdo, [$id]);
    };
    $cod = function (int $n): string { $x = '780999000' . sprintf('%03d', $n); return $x . digito_control($x); };
    $nuevo('PB-1', 'Zumbo Fideos Rizados 400 g', $cod(1), 400, 'g'); $nuevo('PB-2', 'Zumbo Fideos Rizados 800 g', $cod(2), 800, 'g'); $nuevo('PB-3', 'Zumbo Bebida Entera 1 L', $cod(3), 1000, 'ml'); $nuevo('PB-4', 'Zumbo Bebida Descremada 1 L', null, 1000, 'ml');
    $com = comercio_id($pdo, 'Tienda de prueba', 'https://www.tienda.example/');
    $oferta = function (string $dir, string $t, string $id, string $ident, ?string $ean) use ($pdo, $com) {
        $pdo->prepare("INSERT INTO ofertas (tienda, grupo, comercio_id, identidad, ean, titulo, marca, url, sku_comercio, actualizado) VALUES ('Tienda de prueba','x',?,?,?,?,'Quillayes',?,?,NOW())")->execute([$com, $ident, $ean, $t, "https://www.tienda.example/$dir/p", substr(sha1($dir), 0, 12)]);
        $pdo->prepare('INSERT INTO oferta_productos VALUES (?,?)')->execute([$pdo->lastInsertId(), $id]);
    };
    $oferta('fideos-rizados-400', 'Zumbo Fideos Rizados 400 g', 'PB-1', 'mismo_ean', $cod(1)); $oferta('fideos-rizados-800', 'Zumbo Fideos Rizados 800 g', 'PB-2', 'automatica', null); $oferta('fideos-mal', 'Zumbo Fideos Rizados 5 kg', 'PB-1', 'mismo_ean', $cod(1));
    $fila = function (string $id) use ($pdo) { $s = $pdo->prepare('SELECT * FROM productos WHERE id = ?'); $s->execute([$id]); return $s->fetch(); };
    $id = function (string $t, array $x = []) use ($pdo) { $r = identificar_publicacion($pdo, ['titulo' => $t] + $x); return [$r['certeza'], $r['producto']['id'] ?? null]; };
    $es = function (string $t, string $p, array $x = []) use ($pdo, $fila) { $r = comprobar_publicacion($pdo, ['titulo' => $t] + $x, $fila($p)); return [$r['mismo'], $r['certeza']]; };
    prueba('enlace conocido con código', ['confirmada', 'PB-1'], $id('https://www.tienda.example/fideos-rizados-400/p'));
    prueba('la misma ficha con otra dirección', ['confirmada', 'PB-1'], $id('https://tienda.example/product/fideos-rizados-400?x=1'));
    prueba('enlace conocido sin código', ['coincide', 'PB-2'], $id('https://www.tienda.example/fideos-rizados-800/p'));
    prueba('mismo código, otro tamaño: avisa', ['falta_dato', 'PB-1'], $id('https://www.tienda.example/fideos-mal/p'));
    prueba('código dentro del enlace de Lider', ['confirmada', 'PB-1'], $id('https://super.lider.cl/ip/pastas/00' . substr($cod(1), 0, 12)));
    prueba('código en el enlace, pero el nombre dice pack', ['falta_dato', null], $id('https://www.lider.cl/ip/pack-6-un-zumbo-fideos-rizados-400-g/00' . substr($cod(1), 0, 12)));
    prueba('título completo, sin código', ['coincide', 'PB-1'], $id('Fideos rizados Zumbo Quillayes 400 grs'));
    prueba('falta el tamaño', ['falta_dato', null], $id('Quillayes Zumbo Fideos Rizados'));
    prueba('tamaño que no existe', ['sin_ficha', null], $id('Quillayes Zumbo Fideos Rizados 5 kg'));
    prueba('es el mismo', [true, 'confirmada'], $es('https://www.tienda.example/fideos-rizados-400/p', 'PB-1')); prueba('es otro tamaño', [false, 'distinto'], $es('https://www.tienda.example/fideos-rizados-800/p', 'PB-1'));
    prueba('otro código', [false, 'distinto'], $es('Zumbo Fideos Rizados 400 g', 'PB-1', ['ean' => $cod(9)])); prueba('entera no es descremada', [false, 'distinto'], $es('Zumbo Bebida Descremada Quillayes 1 L', 'PB-3'));
    prueba('sin tamaño no se afirma', [null, 'falta_dato'], $es('Zumbo Fideos Rizados Quillayes', 'PB-1')); prueba('enlace sin nombre', [null, 'ilegible'], $es('https://meli.la/2ab', 'PB-1'));
    prueba('calza todo, sin código', [true, 'coincide'], $es('Zumbo Fideos Rizados Quillayes 400 g', 'PB-1'));
    prueba('evidencia', ['Código de barras' => 'falta', 'Marca' => 'igual', 'Nombre' => 'igual', 'Contenido' => 'distinto'], array_column(evidencia('Zumbo Fideos Rizados Quillayes 800 g', $fila('PB-1')), 'estado', 'atributo'));
    $borrar();
}
echo "$ok bien, $mal mal\n"; exit($mal ? 1 : 0);
