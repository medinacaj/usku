<?php
/* USKU · qué versión instaló el actualizador automático (cron/actualizar.php) */
declare(strict_types=1);
$sitio = dirname(__DIR__, 2);
$f = dirname($sitio) . '/.usku-actualizador/' . basename($sitio) . '/estado.json';
$e = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['version' => $e['version'] ?? null, 'instalada' => $e['instalada'] ?? null, 'rechazada' => $e['rechazada'] ?? null]);
