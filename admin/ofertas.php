<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion'); $k = post('tienda');
    if (!isset(TIENDAS_AUTO[$k])) redirigir('ofertas.php');
    $t = TIENDAS_AUTO[$k];
    if ($accion === 'activar' || $accion === 'pausar') {
        $on = $accion === 'activar' ? 1 : 0;
        preparar_lecturas($pdo); // una tienda agregada en una actualización todavía no tiene fila
        $pdo->prepare('UPDATE tiendas_auto SET activa = ?, pausa = NULL, fallos = 0, error = NULL, politica = NULL WHERE clave = ?')->execute([$on, $k]);
        registrar('ofertas', $k, $accion, ($on ? 'Activar' : 'Pausar') . ' la lectura automática de ' . $t['nombre']);
        aviso($t['nombre'] . ($on ? ': lectura automática activada.' : ': lectura automática en pausa. Las ofertas ya leídas se conservan.'));
        redirigir('ofertas.php');
    }
    if ($accion === 'probar') {
        // No guarda nada: muestra lo que responde la tienda
        try {
            if (!tienda_autoriza($t)) throw new RuntimeException('La política de uso no autoriza la lectura automática.');
            $x = leer_pagina($t, $t['ramas'][0], 1, $t['modo'] === 'api' ? coleccion_general($t) : ''); $m = [];
            foreach ($x['productos'] as $c) if (count($m) < 5 && ($d = publicacion_de_tienda($c, $t))) $m[] = $d['titulo'] . ' · $' . number_format($d['precio']['precio_clp'], 0, ',', '.');
            if (!$m) throw new RuntimeException('La tienda respondió, pero sin productos que se puedan leer.');
            aviso($t['nombre'] . ' responde bien. Ejemplos: ' . implode(' | ', $m));
        } catch (Throwable $e) { aviso($t['nombre'] . ': ' . $e->getMessage(), 'error'); }
        redirigir('ofertas.php');
    }
    if ($accion === 'leer') {
        header('Content-Type: application/json; charset=utf-8');
        session_write_close(); @set_time_limit(120);
        try { echo json_encode(['ok' => true] + leer_ofertas($pdo, 12, $k), JSON_UNESCAPED_UNICODE); }
        catch (Throwable $e) { http_response_code(500); echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
        exit;
    }
}
$autos = $pdo->query('SELECT * FROM tiendas_auto')->fetchAll(PDO::FETCH_UNIQUE);
$num = function ($x) { return number_format((int)$x, 0, ',', '.'); };
$limite = date('Y-m-d H:i:s', time() - HORAS_ENTRE_LECTURAS * 3600);
$st = $pdo->prepare('SELECT COUNT(*) total, COALESCE(SUM(pagina = 1 AND ultima >= ?), 0) hechas, COALESCE(SUM(leidos), 0) leidos, COALESCE(SUM(error IS NOT NULL), 0) errores FROM lecturas WHERE tienda = ?');
$so = $pdo->prepare("SELECT COUNT(*) FROM ofertas o JOIN comercios c ON c.id = o.comercio_id WHERE c.nombre = ? AND o.sku_comercio IS NOT NULL AND o.identidad IN ('mismo_ean', 'revisada', 'automatica')");
$comunes = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT op.producto_id FROM oferta_productos op JOIN ofertas o ON o.id = op.oferta_id WHERE o.identidad IN ('mismo_ean', 'revisada', 'automatica') GROUP BY op.producto_id HAVING COUNT(DISTINCT o.grupo) > 1) x")->fetchColumn();
cabecera('Ofertas automáticas', $u, 'ofertas');
?>
<h1>Ofertas automáticas</h1>
<p class="lead">USKU lee solo los precios de estas tiendas una vez al día y los une con el catálogo. No tienes que subir archivos ni revisar uno por uno.</p>
<div class="stats"><a class="stat" href="tiendas.php"><b><?= $num($comunes) ?></b><span>productos comparables entre empresas distintas</span></a><a class="stat" href="tiendas.php"><b><?= $num($pdo->query("SELECT COUNT(*) FROM ofertas WHERE identidad = 'automatica'")->fetchColumn()) ?></b><span>ofertas leídas automáticamente</span></a></div>
<table class="tbl ancha">
  <thead><tr><th>Tienda</th><th>Estado</th><th>Productos con precio</th><th>Última lectura</th><th>Vuelta actual</th><th>Acciones</th></tr></thead>
  <tbody>
<?php foreach (TIENDAS_AUTO as $k => $t):
    $a = $autos[$k] ?? ['activa' => 0, 'ultima' => null, 'error' => null, 'pausa' => null];
    $st->execute([$limite, $k]); $l = $st->fetch(); $so->execute([$t['nombre']]); $n = (int)$so->fetchColumn(); ?>
<tr>
  <td><b><?= h($t['nombre']) ?></b></td>
  <td><span class="u-chip" data-status="<?= $a['activa'] ? 'exact' : 'other' ?>"><?= $a['activa'] ? 'Activa' : 'En pausa' ?></span></td>
  <td data-th="Productos con precio"><b><?= $num($n) ?></b></td>
  <td data-th="Última lectura"><?= $a['ultima'] ? h(substr($a['ultima'], 0, 16)) : '<span class="muted">Todavía no se ha leído</span>' ?></td>
  <td data-th="Vuelta actual"><?php if ($a['activa']): ?><?= $num($l['leidos']) ?> leídos, <?= $num($l['hechas']) ?> de <?= $num($l['total']) ?> secciones<?php else: ?><span class="muted">—</span><?php endif; ?><?= $l['errores'] ? '<br>' . $num($l['errores']) . ' secciones con error' : '' ?></td>
  <td><form method="post" class="btns"><?= csrf_campo() ?><input type="hidden" name="tienda" value="<?= h($k) ?>">
    <?php if ($a['activa']): ?><button class="u-btn" type="button" data-leer="<?= h($k) ?>">Leer ahora</button><?php endif; ?>
    <button class="u-btn<?= $a['activa'] ? ' u-btn--line' : '' ?>" name="accion" value="<?= $a['activa'] ? 'pausar' : 'activar' ?>"><?= $a['activa'] ? 'Pausar' : 'Activar' ?></button>
    <button class="u-btn u-btn--line" name="accion" value="probar">Probar conexión</button>
  </form>
  <?php if ($a['error']): ?><p class="alert"><?= h($a['error']) ?><?= $a['pausa'] ? ' Próximo intento: ' . h(substr($a['pausa'], 0, 16)) . '.' : '' ?></p><?php endif; ?>
  <p class="muted small" role="status" aria-live="polite" data-estado="<?= h($k) ?>"></p></td>
</tr>
<?php endforeach; ?>
  </tbody>
</table>
<h2>Dejarlo programado</h2>
<div class="card">
  <p>Se hace una sola vez. En cPanel abre <b>Cron Jobs</b>, elige <b>Once Per Fifteen Minutes</b> y pega este comando:</p>
  <pre>/usr/local/bin/php <?= h(USKU_ROOT) ?>/cron/ofertas.php</pre>
  <p class="muted small">Cada ejecución avanza unos minutos y sigue donde quedó. Cada producto se vuelve a leer una vez al día.</p>
</div>
<h2>Cómo decide</h2>
<p class="muted">Une dos publicaciones cuando coinciden el código de barras, o la marca, el nombre y la medida. Entre tiendas del mismo grupo basta el nombre idéntico con la misma marca. El precio es siempre el que paga cualquiera por una unidad; los de Club Unimarc, Jumbo Prime o tarjeta y las ofertas «lleva 2» se guardan aparte, con su condición. Lo que se vende al peso (a granel) no se incluye. Si algo difiere o falta, deja el producto en una ficha aparte: así evita mezclar precios de productos distintos. Un precio que lleva más de <?= DIAS_VIGENCIA_AUTO ?> días sin leerse deja de competir como mejor oferta.</p>
<script>
document.querySelectorAll('[data-leer]').forEach(b => b.onclick = async () => {
  const k = b.dataset.leer, txt = document.querySelector('[data-estado="' + k + '"]'), s = { precio: 0, unida: 0, ficha: 0 };
  b.disabled = true; txt.textContent = 'Leyendo… puedes cerrar esta página cuando quieras: lo leído queda guardado.';
  for (;;) {
    const f = new FormData(); f.append('csrf', <?= json_encode(csrf_token()) ?>); f.append('accion', 'leer'); f.append('tienda', k);
    let d;
    try { d = await (await fetch('ofertas.php', { method: 'POST', body: f })).json(); if (!d.ok) throw new Error(d.error); }
    catch (e) { txt.textContent = 'Se detuvo: ' + e.message; break; }
    if (d.ocupado) { txt.textContent = 'Ya hay una lectura en curso. Vuelve en unos minutos.'; break; }
    for (const x in s) s[x] += d[x];
    txt.textContent = (s.precio + s.unida + s.ficha).toLocaleString('es-CL') + ' ofertas leídas: ' + s.unida + ' unidas a una ficha existente, ' + s.ficha + ' con ficha nueva, ' + s.precio + ' actualizadas.' + (d.error ? ' ' + d.error : '');
    if (!d.lecturas) { txt.append(' Por ahora no queda nada por leer. '); const a = document.createElement('a'); a.href = 'ofertas.php'; a.textContent = 'Actualizar esta página'; txt.append(a); break; }
  }
  b.disabled = false;
});
</script>
<?php pie();
