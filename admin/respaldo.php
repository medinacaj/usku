<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
session_write_close();
@set_time_limit(300);
$pdo = db();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // fila por fila: el catálogo grande no cabe en la memoria del hosting
$o = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="usku-respaldo-' . date('Y-m-d') . '.json"');
echo '{"generado":' . json_encode(ahora()) . ',"por":' . json_encode($u['nombre'], $o);
foreach (['canonicos', 'comercios', 'productos', 'fuentes', 'ofertas', 'oferta_productos', 'precios', 'coincidencias', 'referencias_externas', 'ajustes', 'historial'] as $t) {
    echo ",\n\"$t\":[";
    $st = $pdo->query("SELECT * FROM $t");
    $sep = "\n";
    foreach ($st as $r) { echo $sep . json_encode($r, $o); $sep = ",\n"; }
    $st->closeCursor();
    echo ']';
}
echo "}\n";
