<?php
/* USKU · lectura programada de ofertas. Solo desde el Cron de cPanel, por ejemplo cada 15 minutos:
   /usr/local/bin/php /home/USUARIO/CARPETA/cron/ofertas.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi' || isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }
if (!is_file(dirname(__DIR__) . '/inc/config.php')) { fwrite(STDERR, "USKU no está instalado.\n"); exit(1); }
define('USKU_AUTOMATICO', true);
require dirname(__DIR__) . '/inc/bootstrap.php';
@set_time_limit(600);
$r = leer_ofertas(db(), 240);
// Sin novedades no escribe nada: cPanel envía un correo por cada salida
if ($r['error']) { echo $r['error'] . "\n"; exit(1); }
