<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();

if (isset($_GET['plantilla'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="usku-plantilla-precios.csv"');
    echo "\xEF\xBB\xBFean,tienda,precio_clp,tipo,stock,comuna,capturado,fuente_url,despacho\n";
    echo "7802920007410,Super81,1290,normal,disponible,Santiago,2026-12-20 10:30,https://super81.cl/product/leche-colun-s-lactosa-s-descrem-tapa-1lt/,\n";
    exit;
}

$confirmadas = $pdo->query("SELECT o.id, o.tienda, o.url, o.ean, op.producto_id FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id
    JOIN productos p ON p.id = op.producto_id WHERE o.identidad = 'mismo_ean' ORDER BY o.tienda")->fetchAll();
$porOferta = array_column($confirmadas, null, 'id');
$porClave = [];
foreach ($confirmadas as $x) $porClave[$x['ean'] . '|' . mb_strtolower(trim($x['tienda']))] = $x;

/* Valida una fila de precio. Devuelve [datos, error] */
function validar_precio(array $r, array $oferta): array {
    $precio = (int)preg_replace('/[^\d]/', '', (string)($r['precio_clp'] ?? ''));
    $tipo = strtolower(trim((string)($r['tipo'] ?? 'normal'))) ?: 'normal';
    $stock = strtolower(str_replace(' ', '_', trim((string)($r['stock'] ?? 'sin_dato')))) ?: 'sin_dato';
    $comuna = trim((string)($r['comuna'] ?? ''));
    $cap = trim(str_replace('T', ' ', (string)($r['capturado'] ?? '')));
    $url = trim((string)($r['fuente_url'] ?? '')) ?: $oferta['url'];
    $ts = strtotime($cap);
    if ($precio < 1 || $precio > 10000000) return [null, 'Precio no válido.'];
    if (!isset(TIPOS_PRECIO[$tipo])) return [null, 'Tipo debe ser normal o promocional.'];
    if (!isset(STOCKS[$stock])) return [null, 'Stock debe ser disponible, sin_stock o sin_dato.'];
    if ($comuna === '') return [null, 'Falta la comuna.'];
    if ($cap === '' || $ts === false) return [null, 'Falta la fecha y hora de captura (AAAA-MM-DD HH:MM).'];
    if ($ts > time() + 600) return [null, 'La fecha de captura está en el futuro.'];
    if (!preg_match('#^https?://#i', $url)) return [null, 'La fuente debe ser un enlace http(s).'];
    return [['oferta_id' => (int)$oferta['id'], 'producto_id' => $oferta['producto_id'], 'precio_clp' => $precio, 'tipo' => $tipo, 'stock' => $stock,
             'comuna' => mb_substr($comuna, 0, 80), 'capturado' => date('Y-m-d H:i:s', $ts), 'fuente_url' => mb_substr($url, 0, 500),
             'despacho' => trim((string)($r['despacho'] ?? '')) !== '' ? mb_substr(trim((string)$r['despacho']), 0, 255) : null], null];
}
function guardar_precio(array $d, array $u): int {
    db()->prepare('INSERT INTO precios (oferta_id, producto_id, precio_clp, tipo, stock, comuna, capturado, fuente_url, despacho, usuario_id, creado) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$d['oferta_id'], $d['producto_id'], $d['precio_clp'], $d['tipo'], $d['stock'], $d['comuna'], $d['capturado'], $d['fuente_url'], $d['despacho'], $u['id'], ahora()]);
    return (int)db()->lastInsertId();
}

$errores = []; $reporte = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if ($accion === 'manual') {
        $o = $porOferta[(int)post('oferta_id')] ?? null;
        if (!$o) $errores[] = 'Elige una tienda con identidad confirmada.';
        else {
            list($d, $err) = validar_precio($_POST, $o);
            if ($err) $errores[] = $err;
            else { $pid = guardar_precio($d, $u); registrar('precio', (string)$pid, 'crear', post('motivo') ?: 'Carga manual de precio', null, $d); aviso('Precio guardado. Ya aparece en el sitio.'); redirigir('precios.php'); }
        }
    } elseif ($accion === 'csv') {
        $f = $_FILES['archivo'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2000000) $errores[] = 'Sube un archivo CSV de hasta 2 MB.';
        else {
            $txt = file_get_contents($f['tmp_name']);
            $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string)$txt);
            if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
            $lineas = preg_split('/\r\n|\n|\r/', trim($txt));
            $sep = substr_count($lineas[0], ';') > substr_count($lineas[0], ',') ? ';' : ',';
            $cab = array_map(function ($c) { return strtolower(trim($c)); }, str_getcsv(array_shift($lineas), $sep));
            $faltan = array_diff(['ean', 'tienda', 'precio_clp', 'comuna', 'capturado'], $cab);
            if ($faltan) $errores[] = 'Faltan columnas: ' . implode(', ', $faltan) . '. Descarga la plantilla.';
            else {
                $reporte = ['ok' => 0, 'filas' => []];
                $pdo->beginTransaction();
                foreach ($lineas as $i => $l) {
                    if (trim($l) === '') continue;
                    $c = str_getcsv($l, $sep); $r = [];
                    foreach ($cab as $k => $h) $r[$h] = $c[$k] ?? '';
                    $ean = preg_replace('/\D/', '', $r['ean']);
                    $o = $porClave[$ean . '|' . mb_strtolower(trim($r['tienda']))] ?? null;
                    if (!$o) { $reporte['filas'][] = [$i + 2, $r['tienda'] . ' · ' . $ean, 'No hay una ficha de esa tienda con ese EAN confirmado. Agrégala primero en Tiendas.']; continue; }
                    list($d, $err) = validar_precio($r, $o);
                    if ($err) { $reporte['filas'][] = [$i + 2, $r['tienda'] . ' · ' . $ean, $err]; continue; }
                    guardar_precio($d, $u); $reporte['ok']++;
                }
                registrar('precio', 'csv', 'importar', post('motivo') ?: 'Importación CSV', null, ['archivo' => $f['name'], 'importadas' => $reporte['ok'], 'rechazadas' => count($reporte['filas'])]);
                $pdo->commit();
            }
        }
    } elseif ($accion === 'borrar') {
        $st = $pdo->prepare('SELECT * FROM precios WHERE id = ?'); $st->execute([(int)post('precio_id')]);
        if ($row = $st->fetch()) {
            $pdo->prepare('DELETE FROM precios WHERE id = ?')->execute([$row['id']]);
            registrar('precio', (string)$row['id'], 'borrar', post('motivo') ?: 'Precio borrado', $row, null);
            aviso('Precio borrado.');
        }
        redirigir('precios.php');
    }
}

$lista = $pdo->query('SELECT pr.*, o.tienda FROM precios pr JOIN ofertas o ON o.id = pr.oferta_id ORDER BY pr.capturado DESC, pr.id DESC LIMIT 100')->fetchAll();
cabecera('Precios', $u, 'precios');
?>
<h1>Precios verificados</h1>
<p class="lead">Solo se cargan precios para tiendas cuya ficha declara <b>el mismo EAN</b> que el producto. Cada precio lleva fecha y hora, comuna y enlace de la fuente; el sitio muestra siempre el más reciente.</p>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
<?php if ($reporte): ?><div class="<?= $reporte['filas'] ? 'alert' : 'flash' ?>" role="status"><p><b><?= $reporte['ok'] ?> precios importados.</b><?= $reporte['filas'] ? ' ' . count($reporte['filas']) . ' filas rechazadas:' : '' ?></p>
  <?php if ($reporte['filas']): ?><ul><?php foreach ($reporte['filas'] as $f): ?><li>Fila <?= (int)$f[0] ?> (<?= h($f[1]) ?>): <?= h($f[2]) ?></li><?php endforeach; ?></ul><?php endif; ?></div><?php endif; ?>

<div class="grid2">
  <form method="post" class="form card">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="manual">
    <h2>Cargar un precio</h2>
    <?php if (!$confirmadas): ?><p class="muted">Aún no hay tiendas con identidad confirmada.</p><?php else: ?>
    <label>Tienda y producto <select name="oferta_id" required><?php foreach ($confirmadas as $o): ?><option value="<?= (int)$o['id'] ?>"><?= h($o['tienda'] . ' · ' . $o['producto_id'] . ' · EAN ' . $o['ean']) ?></option><?php endforeach; ?></select></label>
    <label>Precio (CLP) <input name="precio_clp" inputmode="numeric" required placeholder="1290"></label>
    <label>Tipo <select name="tipo"><?php foreach (TIPOS_PRECIO as $k => $t) echo '<option value="' . $k . '">' . $t . '</option>'; ?></select></label>
    <label>Stock <select name="stock"><?php foreach (STOCKS as $k => $t) echo '<option value="' . $k . '"' . ($k === 'sin_dato' ? ' selected' : '') . '>' . $t . '</option>'; ?></select></label>
    <label>Comuna <input name="comuna" required placeholder="Santiago"></label>
    <label>Fecha y hora en que viste el precio <input name="capturado" type="datetime-local" required value="<?= date('Y-m-d\TH:i') ?>"></label>
    <label>Enlace de la fuente <input name="fuente_url" placeholder="Vacío = enlace de la ficha de la tienda"></label>
    <label>Despacho <input name="despacho" placeholder="Opcional: costo o condición verificada"></label>
    <label>Nota <input name="motivo" placeholder="Opcional"></label>
    <button class="u-btn">Guardar precio</button>
    <?php endif; ?>
  </form>
  <form method="post" enctype="multipart/form-data" class="form card">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="csv">
    <h2>Importar CSV</h2>
    <p class="muted small">Columnas: ean, tienda, precio_clp, tipo, stock, comuna, capturado, fuente_url, despacho. Se acepta coma o punto y coma (Excel). Las filas que no correspondan a una tienda con el mismo EAN se rechazan y se explican.</p>
    <p><a href="precios.php?plantilla=1">Descargar plantilla</a></p>
    <label>Archivo <input type="file" name="archivo" accept=".csv,text/csv" required></label>
    <label>Nota <input name="motivo" placeholder="Ej.: revisión semanal Santiago"></label>
    <button class="u-btn">Importar</button>
  </form>
</div>

<h2>Últimos precios</h2>
<table class="tbl">
  <thead><tr><th>Captura</th><th>Tienda</th><th>Producto</th><th>Precio</th><th>Stock · comuna</th><th>Fuente</th><th></th></tr></thead>
  <tbody><?php foreach ($lista as $r): ?><tr>
    <td><?= h(substr($r['capturado'], 0, 16)) ?></td><td><?= h($r['tienda']) ?></td><td><code><?= h($r['producto_id']) ?></code></td>
    <td><b>$<?= number_format((int)$r['precio_clp'], 0, ',', '.') ?></b><?= $r['tipo'] === 'promocional' ? ' <span class="u-chip" data-status="review">Promo</span>' : '' ?></td>
    <td><?= h((STOCKS[$r['stock']] ?? $r['stock']) . ' · ' . $r['comuna']) ?></td>
    <td><a href="<?= h($r['fuente_url']) ?>" target="_blank" rel="noopener">Abrir ↗</a></td>
    <td><form method="post" class="inline" onsubmit="return confirm('¿Borrar este precio?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="precio_id" value="<?= (int)$r['id'] ?>"><button class="linkbtn">Borrar</button></form></td>
  </tr><?php endforeach; if (!$lista): ?><tr><td colspan="7" class="muted">Todavía no hay precios cargados. El sitio muestra «Sin verificar».</td></tr><?php endif; ?></tbody>
</table>
<?php pie();
