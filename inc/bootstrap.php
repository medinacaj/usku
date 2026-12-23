<?php
/* USKU · carga común. Compatible con PHP 7.4 a 8.x */
declare(strict_types=1);

if (!defined('USKU_ROOT')) define('USKU_ROOT', dirname(__DIR__));
date_default_timezone_set('America/Santiago');
mb_internal_encoding('UTF-8');

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $base = preg_replace('#/(admin|api/v1)$#', '', $base);
        header('Location: ' . $base . '/install.php');
        exit;
    }
} else {
    $USKU_CFG = require $cfgFile;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/catalogo.php';
require_once __DIR__ . '/identidad.php';
require_once __DIR__ . '/publicacion.php';
require_once __DIR__ . '/ofertas_auto.php';
require_once __DIR__ . '/migrar.php';

function db(): PDO {
    static $pdo = null;
    global $USKU_CFG;
    if ($pdo === null) {
        $pdo = db_connect($USKU_CFG['db_host'], $USKU_CFG['db_name'], $USKU_CFG['db_user'], $USKU_CFG['db_pass']);
        migrar($pdo);
    }
    return $pdo;
}

function db_connect(string $host, string $name, string $user, string $pass): PDO {
    $port = null;
    if (strpos($host, ':') !== false) { list($host, $port) = explode(':', $host, 2); }
    $dsn = 'mysql:host=' . $host . ($port ? ';port=' . (int)$port : '') . ';dbname=' . $name . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}
