<?php
/* USKU · qué versión instaló el actualizador automático (cron/actualizar.php) */
declare(strict_types=1);
$sitio = dirname(__DIR__, 2);
$leer = function (string $f) use ($sitio): array {
    $r = dirname($sitio) . '/.usku-actualizador/' . basename($sitio) . "/$f";
    return is_file($r) ? (json_decode((string)file_get_contents($r), true) ?: []) : [];
};
$e = $leer('estado.json'); $r = $leer('revision.json');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['version' => $e['version'] ?? null, 'instalada' => $e['instalada'] ?? null, 'rechazada' => $e['rechazada'] ?? null,
    'revisada' => $r['revisada'] ?? null, 'con_clave' => $r['con_clave'] ?? null, 'error' => $r['error'] ?? null], JSON_UNESCAPED_UNICODE);
