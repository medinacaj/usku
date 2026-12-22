<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$ABIERTO = USKU_ROOT . '/inc/catalogo/abierto.ndjson';
$info = json_decode((string)@file_get_contents(USKU_ROOT . '/inc/catalogo/abierto.json'), true) ?: ['corte' => '', 'total' => 0, 'rubros' => []];
$errores = []; $prep = null;

if (isset($_GET['plantilla'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="usku-plantilla-productos.csv"');
    echo "\xEF\xBB\xBFean,marca,nombre,rubro,categoria,contenido,unidad,unidades,fuente,fuente_url\n";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if ($accion === 'tanda') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $pos = max(0, (int)post('pos'));
            if ($pos === 0) {
                $csv = post('origen') === 'csv' ? ($_SESSION['csv_listo'] ?? null) : null;
                if (post('origen') === 'csv' && !$csv) throw new RuntimeException('Vuelve a subir tu archivo.');
                $_SESSION['carga'] = ['origen' => $csv ? 'csv' : 'abierto', 'archivo' => $csv ? carpeta_cargas() . '/' . $csv['archivo'] : $ABIERTO, 'nombre' => $csv['nombre'] ?? 'Base abierta ' . $info['corte'],
                    'pos' => 0, 'nuevos' => 0, 'actualizados' => 0, 'respetados' => 0];
            }
            $c = $_SESSION['carga'] ?? null;
            if (!$c) throw new RuntimeException('La carga se interrumpió. Empieza de nuevo: no se duplica nada.');
            // Si la conexión se cortó, el navegador repite la última tanda y se sigue desde lo guardado
            if ($pos === $c['pos']) {
                $r = cargar_tanda($c['archivo'], $c['pos'], $c['origen']);
                foreach (['nuevos', 'actualizados', 'respetados'] as $k) $c[$k] += $r[$k];
                $c['pos'] = $r['pos']; $_SESSION['carga'] = $c;
                if ($r['fin']) {
                    registrar('catalogo', $c['origen'], 'cargar', 'Carga masiva: ' . $c['nombre'], null, ['nuevos' => $c['nuevos'], 'actualizados' => $c['actualizados'], 'respetados' => $c['respetados']]);
                    if ($c['origen'] === 'abierto') guardar_ajuste($pdo, 'abierto_corte', (string)$info['corte']);
                    else { @unlink($c['archivo']); unset($_SESSION['csv_listo']); }
                    unset($_SESSION['carga']);
                }
            } else $r = ['fin' => false];
            echo json_encode(['ok' => true, 'fin' => $r['fin'], 'total' => max(1, (int)@filesize($c['archivo']) ?: $c['pos'])] + array_diff_key($c, ['archivo' => 1]), JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
    if ($accion === 'csv') {
        $f = $_FILES['archivo'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) $errores[] = 'El archivo es muy grande para tu hosting (máximo ' . ini_get('upload_max_filesize') . '). Divídelo en dos.';
        elseif ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10000000) $errores[] = 'Sube un archivo CSV de hasta 10 MB.';
        else {
            try {
                foreach (glob(carpeta_cargas() . '/*.ndjson') ?: [] as $v) if (filemtime($v) < time() - 86400) @unlink($v); // cargas abandonadas
                $nom = bin2hex(random_bytes(12)) . '.ndjson';
                $prep = preparar_csv($f['tmp_name'], carpeta_cargas() . '/' . $nom);
                if (isset($prep['error'])) { $errores[] = $prep['error']; $prep = null; }
                elseif ($prep['validas']) $_SESSION['csv_listo'] = ['archivo' => $nom, 'nombre' => mb_substr((string)$f['name'], 0, 100)];
                else @unlink(carpeta_cargas() . '/' . $nom);
            } catch (Throwable $e) { $errores[] = $e->getMessage(); }
        }
    }
    if ($accion === 'quitar') {
        // Se conservan los que ya tienen una tienda asociada
        $n = $pdo->exec("DELETE FROM productos WHERE origen = 'abierto' AND NOT EXISTS (SELECT 1 FROM oferta_productos op WHERE op.producto_id = productos.id)");
        registrar('catalogo', 'abierto', 'quitar', post('motivo') ?: 'Se quitó la base abierta', null, ['quitados' => $n]);
        guardar_ajuste($pdo, 'abierto_corte', '');
        aviso(number_format((int)$n, 0, ',', '.') . ' productos quitados. Tus fichas revisadas siguen igual.');
        redirigir('importar.php');
    }
}
$cargados = (int)$pdo->query("SELECT COUNT(*) FROM productos WHERE origen = 'abierto'")->fetchColumn();
$corteCargado = ajuste('abierto_corte');
$num = function ($n) { return number_format((int)$n, 0, ',', '.'); };
cabecera('Carga masiva', $u, 'importar');
?>
<h1>Carga masiva</h1>
<p class="lead">Suma miles de productos de una vez. Las fichas que revisaste en el panel no cambian, y repetir una carga no duplica nada.</p>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
<?php if ($prep): ?>
<div class="<?= $prep['rechazadas'] ? 'alert' : 'flash' ?>" role="status">
  <p><b><?= $num($prep['validas']) ?> productos listos para cargar.</b><?= $prep['rechazadas'] ? ' ' . $num($prep['rechazadas']) . ' filas con problemas no se cargarán:' : '' ?></p>
  <?php if ($prep['filas']): ?><ul><?php foreach ($prep['filas'] as $f): ?><li>Fila <?= (int)$f[0] ?> (<?= h($f[1]) ?>): <?= h($f[2]) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($prep['validas']): ?><p><button class="u-btn" type="button" data-cargar="csv">Cargar <?= $num($prep['validas']) ?> productos</button></p><?php endif; ?>
</div>
<?php endif; ?>
<div class="progreso" id="progreso" hidden><progress id="barra" max="100" value="0"></progress><p id="progreso-txt" role="status" aria-live="polite"></p></div>

<div class="grid2">
  <section class="form card">
    <h2>Base abierta incluida</h2>
    <p><b><?= $num($info['total']) ?> productos reales</b> con código de barras chileno o registrados en Chile. Provienen de Open Food Facts y sus proyectos hermanos, con corte al <?= h($info['corte']) ?>.</p>
    <p class="muted small">Es una base colaborativa: aparecen como «Sin verificar» y puede haber errores o datos faltantes. No trae precios ni stock.</p>
    <details><summary>Ver cantidad por rubro</summary><ul><?php foreach ($info['rubros'] as $r => $n) echo '<li>' . h($r) . ': ' . $num($n) . '</li>'; ?></ul></details>
    <?php if ($cargados): ?><p><?= $num($cargados) ?> ya están en tu catálogo<?= $corteCargado ? ' (corte ' . h($corteCargado) . ')' : '' ?>.</p><?php endif; ?>
    <button class="u-btn<?= $cargados && $corteCargado === $info['corte'] ? ' u-btn--line' : '' ?>" type="button" data-cargar="abierto"><?= $cargados ? 'Volver a cargar' : 'Cargar ' . $num($info['total']) . ' productos' ?></button>
  </section>
  <form method="post" enctype="multipart/form-data" class="form card">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="csv">
    <h2>Tu propio archivo</h2>
    <p class="muted small">Un CSV de Excel, con una fila por producto. Obligatorias: ean, marca, nombre y fuente_url. Opcionales: rubro, categoria, contenido, unidad (ml, L, g, kg, un), unidades y fuente. Antes de cargar verás qué filas tienen problemas.</p>
    <p><a href="importar.php?plantilla=1">Descargar plantilla</a></p>
    <details><summary>Rubros aceptados</summary><p class="small"><?= h(implode(' · ', RUBROS)) ?></p></details>
    <label>Archivo <input type="file" name="archivo" accept=".csv,text/csv" required></label>
    <button class="u-btn">Revisar archivo</button>
  </form>
</div>
<?php if ($cargados): ?>
<details class="danger"><summary>Quitar la base abierta</summary>
  <p>Borra los <?= $num($cargados) ?> productos sin verificar que vinieron de la base abierta. Se conservan tus fichas revisadas, tus archivos y los productos que ya tienen una tienda asociada.</p>
  <form method="post" class="form"><?= csrf_campo() ?><?= campo_motivo('Ej.: voy a trabajar solo con mi archivo') ?><button class="u-btn danger-btn" name="accion" value="quitar" onclick="return confirm('¿Quitar la base abierta del catálogo?')">Quitar la base abierta</button></form>
</details>
<?php endif; ?>
<script>
{
  const csrf = <?= json_encode(csrf_token()) ?>, caja = document.getElementById('progreso'), barra = document.getElementById('barra'), txt = document.getElementById('progreso-txt');
  const botones = document.querySelectorAll('[data-cargar]'), n = x => Number(x).toLocaleString('es-CL');
  let activa = false;
  addEventListener('beforeunload', e => { if (activa) e.preventDefault(); });
  const cargar = async origen => {
    botones.forEach(b => b.disabled = true); caja.hidden = false; activa = true; txt.textContent = 'Empezando…'; caja.scrollIntoView({ block: 'center' });
    let pos = 0, fallos = 0;
    for (;;) {
      const f = new FormData(); f.append('csrf', csrf); f.append('accion', 'tanda'); f.append('origen', origen); f.append('pos', pos);
      try {
        const r = await fetch('importar.php', { method: 'POST', body: f });
        const d = await r.json();
        if (!d.ok) throw new Error(d.error);
        fallos = 0; pos = d.pos;
        const pct = d.fin ? 100 : Math.floor(100 * d.pos / d.total);
        barra.value = pct;
        txt.textContent = (d.fin ? 'Listo. ' : pct + ' % · No cierres esta página. ') + n(d.nuevos) + ' nuevos, ' + n(d.actualizados) + ' actualizados, ' + n(d.respetados) + ' que ya tenías sin cambios.';
        if (d.fin) { activa = false; const a = document.createElement('a'); a.href = 'productos.php'; a.textContent = 'Ver productos →'; txt.append(' ', a); return; }
      } catch (e) {
        if (++fallos < 4) { txt.textContent = 'Reintentando…'; await new Promise(r => setTimeout(r, 1500 * fallos)); continue; }
        activa = false; botones.forEach(b => b.disabled = false);
        txt.textContent = 'La carga se detuvo: ' + e.message + '. Puedes volver a pulsar el botón: no se duplica nada.'; return;
      }
    }
  };
  botones.forEach(b => b.onclick = () => cargar(b.dataset.cargar));
}
</script>
<?php pie();
