<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$COLS = 'comercio,titulo,url,ean,marca,sku,precio_clp,stock,comuna,capturado,rubro,categoria';
$errores = []; $prep = null;

if (isset($_GET['plantilla'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="usku-plantilla-publicaciones.csv"');
    echo "\xEF\xBB\xBF$COLS\n";
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if ($accion === 'tanda') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $c = $_SESSION['publicaciones'] ?? null;
            if (!$c) throw new RuntimeException('Vuelve a subir tu archivo');
            // Si la conexión se cortó, repetir una tanda no duplica nada: se sigue desde lo guardado
            $f = @fopen(carpeta_cargas() . '/' . $c['archivo'], 'r');
            if (!$f) throw new RuntimeException('Vuelve a subir tu archivo');
            fseek($f, $c['pos']); $t0 = microtime(true);
            for ($i = 0; $i < TANDA_PUBLICACIONES && microtime(true) - $t0 < 10 && ($l = fgets($f)) !== false; $i++) $c['r'][procesar_publicacion($pdo, json_decode($l, true))]++;
            $c['pos'] = ftell($f); $total = (int)fstat($f)['size']; fclose($f);
            $fin = $c['pos'] >= $total;
            if ($fin) {
                registrar('publicacion', 'csv', 'importar', 'Publicaciones: ' . $c['nombre'], null, $c['r']);
                @unlink(carpeta_cargas() . '/' . $c['archivo']); unset($_SESSION['publicaciones']);
            } else $_SESSION['publicaciones'] = $c;
            echo json_encode(['ok' => true, 'fin' => $fin, 'pct' => $fin ? 100 : (int)floor(100 * $c['pos'] / max(1, $total)), 'r' => $c['r']]);
        } catch (Throwable $e) { http_response_code(500); echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
        exit;
    }
    if ($accion === 'csv') {
        $f = $_FILES['archivo'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5000000) $errores[] = 'Sube un archivo CSV de hasta 5 MB.';
        else {
            try {
                foreach (glob(carpeta_cargas() . '/*.ndjson') ?: [] as $v) if (filemtime($v) < time() - 86400) @unlink($v);
                $nom = bin2hex(random_bytes(12)) . '.ndjson';
                $prep = preparar_publicaciones($f['tmp_name'], carpeta_cargas() . '/' . $nom);
                if (isset($prep['error'])) { $errores[] = $prep['error']; $prep = null; }
                elseif ($prep['validas']) $_SESSION['publicaciones'] = ['archivo' => $nom, 'nombre' => mb_substr((string)$f['name'], 0, 100), 'pos' => 0, 'r' => ['confirmada' => 0, 'creada' => 0, 'revision' => 0, 'sin_cambios' => 0]];
                else @unlink(carpeta_cargas() . '/' . $nom);
            } catch (Throwable $e) { $errores[] = $e->getMessage(); }
        }
    }
    if ($accion === 'decidir') {
        $otro = strtoupper(post('otro')); $el = $otro !== '' ? $otro : post('producto');
        if (preg_match('/^\d{8,14}$/', $el)) $el = id_por_ean($el) ?? $el;
        if ($el === '') $err = 'Elige una ficha, escribe un código o marca «Ninguna corresponde».';
        else $err = decidir_publicacion($pdo, (int)post('id'), $el === 'NINGUNA' ? null : $el);
        if ($err) aviso($err, 'error'); else aviso($el === 'NINGUNA' ? 'Listo: la publicación quedó sin ficha.' : 'Confirmada como ' . $el . '.');
        redirigir('publicaciones.php#revision');
    }
}
$n = $pdo->query('SELECT identidad, COUNT(*) FROM ofertas GROUP BY identidad')->fetchAll(PDO::FETCH_KEY_PAIR);
$pend = (int)($n['pendiente'] ?? 0);
$canon = (int)$pdo->query('SELECT COUNT(*) FROM canonicos')->fetchColumn();
$cola = $pdo->query("SELECT o.id, o.tienda, o.titulo, o.url, o.ean, o.marca, o.precio_pendiente, c.confianza, c.metodo, c.detalle FROM ofertas o
    LEFT JOIN coincidencias c ON c.id = (SELECT MAX(id) FROM coincidencias x WHERE x.oferta_id = o.id) WHERE o.identidad = 'pendiente' ORDER BY c.confianza DESC, o.id LIMIT 20")->fetchAll();
$num = function ($x) { return number_format((int)$x, 0, ',', '.'); };
cabecera('Publicaciones', $u, 'publicaciones');
?>
<h1>Publicaciones</h1>
<p class="lead">Carga lo que publican las tiendas y USKU decide a qué producto corresponde. Solo el código de barras confirma por sí solo. Cuando hay dudas, decides tú.</p>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
<?php if ($prep): ?>
<div class="<?= $prep['rechazadas'] ? 'alert' : 'flash' ?>" role="status">
  <p><b><?= $num($prep['validas']) ?> publicaciones listas para procesar.</b><?= $prep['rechazadas'] ? ' ' . $num($prep['rechazadas']) . ' filas con problemas no se cargarán:' : '' ?></p>
  <?php if ($prep['filas']): ?><ul><?php foreach ($prep['filas'] as $f): ?><li>Fila <?= (int)$f[0] ?> (<?= h($f[1]) ?>): <?= h($f[2]) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($prep['validas']): ?><p><button class="u-btn" type="button" id="procesar">Procesar <?= $num($prep['validas']) ?> publicaciones</button></p><?php endif; ?>
</div>
<?php endif; ?>
<div class="progreso" id="progreso" hidden><progress id="barra" max="100" value="0"></progress><p id="progreso-txt" role="status" aria-live="polite"></p></div>

<div class="stats">
  <a class="stat" href="#revision"><b><?= $num($pend) ?></b><span>esperan tu revisión</span></a>
  <a class="stat" href="tiendas.php"><b><?= $num(($n['mismo_ean'] ?? 0) + ($n['revisada'] ?? 0)) ?></b><span>confirmadas (<?= $num($n['mismo_ean'] ?? 0) ?> por código)</span></a>
  <a class="stat" href="productos.php"><b><?= $num($canon) ?></b><span>productos con ID canónico</span></a>
</div>

<h2 id="revision">Por revisar</h2>
<?php if (!$cola): ?><p class="muted">No hay publicaciones pendientes.</p><?php endif; ?>
<?php if ($pend > count($cola)): ?><p class="muted">Se muestran las primeras <?= count($cola) ?>. Al resolverlas aparecen las siguientes.</p><?php endif; ?>
<?php foreach ($cola as $o):
    $det = json_decode((string)$o['detalle'], true) ?: ['motivo' => '', 'candidatos' => []];
    $pp = json_decode((string)$o['precio_pendiente'], true);
    $cands = [];
    foreach ($det['candidatos'] as $c) if (($p = producto((string)$c['id'])) && $p['activo'] && !codigos_chocan($o['ean'], $p['ean'])) $cands[] = [$c, $p]; ?>
<form method="post" class="form card revision">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="decidir"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
  <div>
    <h3><?= h($o['titulo']) ?></h3>
    <p class="muted small"><?= h($o['tienda']) ?><?= $o['marca'] ? ' · marca ' . h($o['marca']) : '' ?><?= $o['ean'] ? ' · código ' . h($o['ean']) : ' · sin código' ?><?= $pp ? ' · $' . $num($pp['precio_clp']) : '' ?> · <a href="<?= h($o['url']) ?>" target="_blank" rel="noopener">Ver publicación ↗</a></p>
    <p><?= h($det['motivo']) ?></p>
  </div>
  <div role="radiogroup" aria-label="Ficha que corresponde">
    <?php foreach ($cands as list($c, $p)): ?>
    <label class="check"><input type="radio" name="producto" value="<?= h($p['id']) ?>"><span><?= h(nombre_producto($p)) ?> <code><?= h($p['ean'] ?: $p['id']) ?></code><br><span class="muted small"><?= $c['diferencias'] ? 'Difiere: ' . h(implode(', ', $c['diferencias'])) : ($c['faltan'] ? 'Falta: ' . h(implode(', ', $c['faltan'])) : ($c['puntaje'] >= CONFIANZA['reglas'] ? 'Coincide todo lo que declara el título' : 'Solo se parece')) ?></span></span></label>
    <?php endforeach; ?>
    <label class="check"><input type="radio" name="producto" value="NINGUNA"><span>Ninguna corresponde</span></label>
  </div>
  <label>Otra ficha <input name="otro" maxlength="20" placeholder="Código de barras o código USKU"><small>Si la ficha no existe, <a href="producto.php" target="_blank">créala</a> y escribe aquí su código.</small></label>
  <button class="u-btn">Guardar decisión</button>
</form>
<?php endforeach; ?>

<h2>Cargar publicaciones</h2>
<form method="post" enctype="multipart/form-data" class="form card">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="csv">
  <p>Un CSV de Excel, con una fila por publicación. Obligatorias: comercio, titulo y url. Con <b>ean</b> y <b>marca</b> casi todo se resuelve solo.</p>
  <p class="muted small">Si pones precio_clp, agrega capturado (fecha y hora en que lo viste, <code>2026-12-22 10:30</code>). Volver a subir una publicación actualiza su precio y respeta lo que ya decidiste. Usa listados que la tienda te entregue o que permita usar.</p>
  <p><a href="publicaciones.php?plantilla=1">Descargar plantilla</a></p>
  <label>Archivo <input type="file" name="archivo" accept=".csv,text/csv" required></label>
  <button class="u-btn">Revisar archivo</button>
</form>
<script>
{
  const b = document.getElementById('procesar'), caja = document.getElementById('progreso'), txt = document.getElementById('progreso-txt');
  if (b) b.onclick = async () => {
    b.disabled = true; caja.hidden = false; txt.textContent = 'Empezando…';
    for (let fallos = 0;;) {
      const f = new FormData(); f.append('csrf', <?= json_encode(csrf_token()) ?>); f.append('accion', 'tanda');
      try {
        const d = await (await fetch('publicaciones.php', { method: 'POST', body: f })).json();
        if (!d.ok) throw new Error(d.error);
        fallos = 0; document.getElementById('barra').value = d.pct;
        txt.textContent = (d.fin ? 'Listo. ' : d.pct + ' % · No cierres esta página. ') + d.r.confirmada + ' confirmadas por código, ' + d.r.creada + ' con ficha nueva, ' + d.r.revision + ' por revisar, ' + d.r.sin_cambios + ' ya decididas.';
        if (d.fin) { const a = document.createElement('a'); a.href = 'publicaciones.php'; a.textContent = 'Ver resultado →'; txt.append(' ', a); return; }
      } catch (e) {
        if (++fallos < 4) { await new Promise(r => setTimeout(r, 1500 * fallos)); continue; }
        txt.textContent = 'La carga se detuvo: ' + e.message + '. Puedes volver a subir el archivo: no se duplica nada.'; return;
      }
    }
  };
}
</script>
<?php pie();
