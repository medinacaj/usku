<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$out = ['generado' => ahora(), 'por' => $u['nombre']];
foreach (['productos', 'fuentes', 'ofertas', 'oferta_productos', 'precios', 'referencias_externas', 'historial'] as $t) $out[$t] = $pdo->query("SELECT * FROM $t")->fetchAll();
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="usku-respaldo-' . date('Y-m-d') . '.json"');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
