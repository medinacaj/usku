<?php
/* Pruebas del actualizador con un sitio y paquetes simulados: php tests/actualizar.php */
declare(strict_types=1);
define('USKU_PRUEBA_ACTUALIZADOR', true);
require dirname(__DIR__) . '/cron/actualizar.php';
use function UskuActualizador\{actualizar, se_instala};
$ok = 0; $mal = 0;
function prueba(string $n, $esp, $real): void { global $ok, $mal; if ($esp === $real) $ok++; else { $mal++; echo "FALLA $n: esperaba " . json_encode($esp) . ', dio ' . json_encode($real) . "\n"; } }
$base = sys_get_temp_dir() . '/usku-act-' . getmypid(); $s = "$base/sitio"; $d = "$base/estado";
function poner(string $r, string $c): void { @mkdir(dirname($r), 0755, true); file_put_contents($r, $c); }
function zip(array $mas = [], array $menos = []): string {
    $a = $mas + array_fill_keys(['index.php', 'inc/bootstrap.php', 'inc/migrar.php', 'inc/schema.sql', 'admin/index.php', 'assets/js/app.js', 'cron/actualizar.php'], '<?php // nuevo');
    $a += ['.htaccess' => 'MALO', 'inc/config.php' => 'MALO', 'install.php' => 'MALO', 'README.md' => 'x', 'tests/x.php' => 'x', 'herramientas/x.sh' => 'x', '../fuera.php' => 'MALO'];
    foreach ($menos as $m) unset($a[$m]);
    $f = tempnam(sys_get_temp_dir(), 'z'); $z = new ZipArchive(); $z->open($f, ZipArchive::OVERWRITE);
    foreach ($a as $n => $c) $z->addFromString("usku-abc/$n", $c);
    $z->close(); $r = file_get_contents($f); unlink($f); return $r;
}
$leer = fn($f) => is_file("$s/$f") ? file_get_contents("$s/$f") : null;
$correr = function (string $v, string $zip, ?callable $c = null) use ($s, $d) { try { return actualizar($s, $d, fn() => $v, fn() => $zip, $c ?? function () {}); } catch (Throwable $e) { return 'ERROR ' . $e->getMessage(); } };
poner("$s/index.php", 'viejo'); poner("$s/.htaccess", 'clave del sitio'); poner("$s/inc/config.php", 'clave de la base'); poner("$s/propio.txt", 'mío');

prueba('instala', 'v1', $correr('v1', zip(['inc/solo_v1.php' => '<?php'])));
prueba('reemplaza', '<?php // nuevo', $leer('index.php'));
prueba('no toca la clave del sitio', 'clave del sitio', $leer('.htaccess'));
prueba('no toca la clave de la base', 'clave de la base', $leer('inc/config.php'));
prueba('no agrega lo que no corresponde', [null, null, null, null], [$leer('install.php'), $leer('README.md'), $leer('tests/x.php'), $leer('herramientas/x.sh')]);
prueba('no escribe fuera', false, is_file("$base/fuera.php"));
prueba('sin novedades', null, $correr('v1', 'no debe bajarse'));
prueba('quita lo que ya no viene', ['v2', null, 'mío'], [$correr('v2', zip()), $leer('inc/solo_v1.php'), $leer('propio.txt')]);
$antes = $leer('index.php');
prueba('rechaza PHP con error', true, strpos((string)$correr('v3', zip(['index.php' => '<?php function (']))  , 'ERROR index.php') === 0);
prueba('rechaza incompleto', 'ERROR Al paquete le falta index.php.', $correr('v4', zip([], ['index.php'])));
prueba('rechaza dañado', 'ERROR El paquete llegó dañado.', $correr('v5', 'esto no es un zip'));
prueba('sigue igual', $antes, $leer('index.php'));
prueba('restaura si no funciona', 'ERROR no abre', $correr('v6', zip(['index.php' => '<?php // malo', 'inc/extra.php' => '<?php']), function () { throw new RuntimeException('no abre'); }));
prueba('restaurado', [$antes, null], [$leer('index.php'), $leer('inc/extra.php')]);
prueba('no insiste con la rechazada', null, $correr('v6', zip()));
prueba('la siguiente sí', 'v7', $correr('v7', zip(['index.php' => '<?php // siete'])));
prueba('sin red no cambia', 'ERROR sin red', (function () use ($s, $d) { try { return actualizar($s, $d, function () { throw new RuntimeException('sin red'); }, fn() => '', fn() => null); } catch (Throwable $e) { return 'ERROR ' . $e->getMessage(); } })());
foreach (['../x', 'a/../../x', '/etc/x', 'a\\b', '.gitignore', 'inc/cargas/a'] as $f) prueba("omite $f", false, se_instala($f));
prueba('acepta api/v1/.htaccess', true, se_instala('api/v1/.htaccess'));
/* Error fatal: en otro proceso, porque termina PHP */
$php = tempnam(sys_get_temp_dir(), 'f'); file_put_contents("$php.zip", zip(['index.php' => '<?php // fatal']));
file_put_contents($php, '<?php define("USKU_PRUEBA_ACTUALIZADOR", 1); require ' . var_export(dirname(__DIR__) . '/cron/actualizar.php', true) . '; UskuActualizador\actualizar(' . var_export($s, true) . ',' . var_export($d, true) . ', fn() => "v8", fn() => file_get_contents(' . var_export("$php.zip", true) . '), function () { ini_set("display_errors", "0"); no_existe_esta_clase::x(); trigger_error("x", E_USER_ERROR); });');
file_put_contents($php, str_replace('no_existe_esta_clase::x();', 'eval("function doble(){} "); eval("function doble(){} ");', file_get_contents($php)));
$sal = shell_exec(PHP_BINARY . ' ' . escapeshellarg($php) . ' 2>/dev/null');
prueba('error fatal restaura', ['<?php // siete', true], [$leer('index.php'), strpos((string)$sal, 'se restauró') !== false]);
unlink($php); unlink("$php.zip"); shell_exec('rm -rf ' . escapeshellarg($base));
echo "$ok correctas, $mal fallas\n"; exit($mal ? 1 : 0);
