<?php
/* USKU · instala solo la versión aprobada (rama main de GitHub). Solo desde el Cron de cPanel:
   /usr/local/bin/php /home/USUARIO/CARPETA/cron/actualizar.php
   Respaldo, registro y estado quedan fuera del sitio, en ~/.usku-actualizador/CARPETA.
   Si el repositorio es privado, usa la clave de solo lectura guardada en el archivo «token» de esa carpeta. */
declare(strict_types=1);
namespace UskuActualizador; // así ningún nombre choca con los del sitio, que se abre aquí mismo para comprobarlo

use FilesystemIterator, ParseError, RecursiveDirectoryIterator, RecursiveIteratorIterator, RuntimeException, Throwable, ZipArchive;

const REPO = 'medinacaj/usku';
/* Nunca se tocan: el .htaccess de la raíz guarda la clave de acceso al sitio y config.php la de la base */
const INTOCABLES = ['.htaccess', 'inc/config.php', 'inc/config.old.php', 'install.php'];
const OMITIR = '#^(tests/|herramientas/|inc/cargas/|\.git|[^/]+\.md$)#';
const OBLIGATORIOS = ['index.php', 'inc/bootstrap.php', 'inc/migrar.php', 'inc/schema.sql', 'admin/index.php', 'assets/js/app.js', 'cron/actualizar.php'];

/* Falla pasajera de GitHub: queda en el registro y se reintenta en la vuelta siguiente */
class SinRed extends RuntimeException {}

function se_instala(string $f): bool {
    return $f !== '' && !in_array($f, INTOCABLES, true) && !preg_match(OMITIR, $f) && strpos("/$f/", '/../') === false && strpos($f, '\\') === false && $f[0] !== '/';
}

function bajar(string $url, array $cab = []): string {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120, CURLOPT_USERAGENT => 'actualizador', CURLOPT_HTTPHEADER => $cab]);
    $r = curl_exec($c); $n = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $e = curl_error($c);
    if ($r === false || $n !== 200) throw new SinRed('GitHub no respondió (' . ($e ?: "código $n") . ').');
    return $r;
}

function version_publicada(?string $token): string {
    if ($token) $v = trim(bajar('https://api.github.com/repos/' . REPO . '/commits/main', ['Accept: application/vnd.github.sha', "Authorization: Bearer $token"]));
    else $v = preg_match('#([0-9a-f]{40}) refs/heads/main\b#', bajar('https://github.com/' . REPO . '/info/refs?service=git-upload-pack'), $m) ? $m[1] : '';
    if (!preg_match('/^[0-9a-f]{40}$/', $v)) throw new RuntimeException('No se pudo leer la versión publicada.');
    return $v;
}

function bajar_paquete(string $v, ?string $token): string {
    return $token ? bajar('https://api.github.com/repos/' . REPO . "/zipball/$v", ["Authorization: Bearer $token"]) : bajar('https://codeload.github.com/' . REPO . "/zip/$v");
}

/* Lee el zip completo en memoria y lo revisa antes de tocar el sitio */
function leer_paquete(string $zip): array {
    $z = new ZipArchive();
    if ($z->open($zip, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('El paquete llegó dañado.');
    $archivos = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = (string)$z->getNameIndex($i);
        $f = (string)substr($n, strpos($n, '/') + 1); // GitHub agrega una carpeta
        if (substr($n, -1) === '/' || !se_instala($f)) continue;
        $c = $z->getFromIndex($i);
        if ($c === false) throw new RuntimeException("No se pudo leer $f del paquete.");
        if (substr($f, -4) === '.php') {
            try { token_get_all($c, TOKEN_PARSE); } catch (ParseError $e) { throw new RuntimeException("$f tiene un error de PHP en la línea " . $e->getLine() . '.'); }
        }
        $archivos[$f] = $c;
    }
    $z->close();
    foreach (OBLIGATORIOS as $f) if (!isset($archivos[$f])) throw new RuntimeException("Al paquete le falta $f.");
    return $archivos;
}

function escribir(string $ruta, string $contenido): void {
    $d = dirname($ruta);
    if (!is_dir($d) && !mkdir($d, 0755, true) && !is_dir($d)) throw new RuntimeException("No se pudo crear $d.");
    $t = $ruta . '.nuevo';
    if (file_put_contents($t, $contenido) !== strlen($contenido) || !chmod($t, 0644) || !rename($t, $ruta)) { @unlink($t); throw new RuntimeException("No se pudo escribir $ruta."); }
}

function borrar_carpeta(string $d): void {
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $x) $x->isDir() ? rmdir($x->getPathname()) : unlink($x->getPathname());
    rmdir($d);
}

/* Copia de lo reemplazado en $resp; devuelve la función que deja todo como estaba */
function aplicar(string $sitio, string $resp, array $nuevos, array $antes): callable {
    borrar_carpeta($resp);
    if (!mkdir($resp, 0700, true)) throw new RuntimeException('No se pudo crear el respaldo.');
    $cambian = array_filter($nuevos, fn($c, $f) => !is_file("$sitio/$f") || file_get_contents("$sitio/$f") !== $c, ARRAY_FILTER_USE_BOTH);
    $sobran = array_filter($antes, fn($f) => is_string($f) && se_instala($f) && !isset($nuevos[$f]) && is_file("$sitio/$f")); // solo lo que instaló este mismo programa
    foreach (array_merge(array_map('strval', array_keys($cambian)), $sobran) as $f) {
        if (!is_file("$sitio/$f")) continue;
        if (!is_dir(dirname("$resp/$f"))) mkdir(dirname("$resp/$f"), 0700, true);
        if (!copy("$sitio/$f", "$resp/$f")) throw new RuntimeException("No se pudo respaldar $f.");
    }
    $volver = function () use ($sitio, $resp, $cambian, $sobran): void {
        foreach (array_merge(array_keys($cambian), $sobran) as $f) {
            if (is_file("$resp/$f")) escribir("$sitio/$f", (string)file_get_contents("$resp/$f"));
            elseif (is_file("$sitio/$f")) unlink("$sitio/$f");
        }
    };
    try {
        foreach ($cambian as $f => $c) escribir("$sitio/$f", $c);
        foreach ($sobran as $f) unlink("$sitio/$f");
    } catch (Throwable $e) { $volver(); throw $e; }
    return $volver;
}

function anotar(string $dir, array $estado, string $linea): void {
    escribir("$dir/estado.json", json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    file_put_contents("$dir/registro.txt", date('Y-m-d H:i:s') . " $linea\n", FILE_APPEND);
}

/* Última consulta a GitHub, para ver desde api/v1/version.php si el hosting sigue leyendo bien. Nunca guarda la clave */
function anotar_revision(string $dir, bool $con_clave, ?string $error): void {
    if (is_dir($dir)) escribir("$dir/revision.json", json_encode(['revisada' => date('c'), 'con_clave' => $con_clave, 'error' => $error], JSON_UNESCAPED_UNICODE));
}

/* $comprobar abre la versión nueva y falla si no funciona. Devuelve null si no había nada que hacer */
function actualizar(string $sitio, string $dir, callable $version, callable $paquete, callable $comprobar): ?string {
    if (!is_file("$sitio/inc/config.php")) throw new RuntimeException('USKU no está instalado en esta carpeta.');
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException("No se pudo crear $dir.");
    $candado = fopen("$dir/candado", 'c');
    if (!flock($candado, LOCK_EX | LOCK_NB)) return null;
    $e = is_file("$dir/estado.json") ? (json_decode((string)file_get_contents("$dir/estado.json"), true) ?: []) : [];
    $v = $version();
    if ($v === ($e['version'] ?? '')) return null;
    if ($v === ($e['rechazada'] ?? '') && time() - ($e['rechazada_en'] ?? 0) < 6 * 3600) return null; // ya se avisó; se reintenta en unas horas por si fue algo pasajero
    $zip = "$dir/paquete.zip";
    if (file_put_contents($zip, $paquete($v)) === false) throw new RuntimeException('No hay espacio para bajar el paquete.');
    try {
        $nuevos = leer_paquete($zip);
        $volver = aplicar($sitio, "$dir/respaldo", $nuevos, $e['archivos'] ?? []);
        $listo = false;
        // Un error fatal de PHP no pasa por catch: también se deshace al terminar
        register_shutdown_function(function () use (&$listo, $volver, $dir, $e, $v): void {
            if ($listo) return;
            $volver(); anotar($dir, ['rechazada' => $v, 'rechazada_en' => time()] + $e, "Se descartó $v: error fatal; se restauró la anterior");
            echo "USKU: la versión nueva falló y se restauró la anterior.\n";
        });
        try { $comprobar(); } catch (Throwable $x) { $volver(); $listo = true; throw $x; }
        anotar($dir, ['version' => $v, 'instalada' => date('c'), 'archivos' => array_map('strval', array_keys($nuevos))], "Instalada $v");
        $listo = true;
    } catch (Throwable $x) {
        anotar($dir, ['rechazada' => $v, 'rechazada_en' => time()] + $e, "Se descartó $v: " . $x->getMessage());
        throw $x;
    } finally { @unlink($zip); }
    return $v;
}

if (defined('USKU_PRUEBA_ACTUALIZADOR')) return;
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi' || isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }
@set_time_limit(300); @ini_set('memory_limit', '256M'); date_default_timezone_set('America/Santiago');
$sitio = dirname(__DIR__);
$dir = dirname($sitio) . '/.usku-actualizador/' . basename($sitio);
$token = is_file("$dir/token") ? trim((string)file_get_contents("$dir/token")) : null;
try {
    // Sin novedades no escribe nada: cPanel envía un correo por cada salida
    actualizar($sitio, $dir, fn() => version_publicada($token), fn($v) => bajar_paquete($v, $token), function () use ($sitio): void {
        global $USKU_CFG; // bootstrap.php la define y db() la lee como global
        define('USKU_AUTOMATICO', true);
        require $sitio . '/inc/bootstrap.php';
        \db()->query('SELECT COUNT(*) FROM productos')->fetchColumn(); // conecta y aplica los cambios de la base
    });
    anotar_revision($dir, (bool)$token, null);
} catch (SinRed $e) {
    anotar_revision($dir, (bool)$token, $e->getMessage());
    if (is_dir($dir)) file_put_contents("$dir/registro.txt", date('Y-m-d H:i:s') . ' ' . $e->getMessage() . "\n", FILE_APPEND);
    exit(1);
} catch (Throwable $e) { echo 'USKU no se actualizó: ' . $e->getMessage() . " El sitio sigue con la versión anterior.\n"; exit(1); }
