<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$id = strtoupper(trim((string)($_GET['id'] ?? '')));
$p = $id !== '' ? producto($id) : null;
if ($id !== '' && !$p) { http_response_code(404); exit('Producto no encontrado.'); }
$nuevo = !$p;
$errores = [];

if ($nuevo) {
    $ultimo = (string)$pdo->query("SELECT id FROM productos WHERE id LIKE 'CL-LCH-%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $sig = $ultimo ? 'CL-LCH-' . str_pad((string)((int)substr($ultimo, 7) + 1), 3, '0', STR_PAD_LEFT) : 'CL-LCH-001';
    $p = ['id' => $sig, 'marca' => '', 'grasa' => 'entera', 'linea' => 'natural', 'sabor' => '', 'ml' => 1000, 'unidades' => 1, 'envase' => '', 'envase_candidato' => '', 'ean' => '', 'estado_ean' => '', 'pack_tienda' => 0, 'activo' => 1, 'fuentes' => []];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion', 'guardar');
    $motivo = post('motivo');
    if ($motivo === '') $errores[] = 'Escribe el motivo del cambio.';

    if (!$nuevo && in_array($accion, ['desactivar', 'activar', 'borrar'], true) && !$errores) {
        if ($accion === 'borrar') {
            $pdo->prepare('DELETE FROM productos WHERE id = ?')->execute([$p['id']]);
            registrar('producto', $p['id'], 'borrar', $motivo, $p, null);
            aviso('Producto ' . $p['id'] . ' borrado.');
            redirigir('productos.php');
        }
        $act = $accion === 'activar' ? 1 : 0;
        $pdo->prepare('UPDATE productos SET activo = ?, actualizado = ? WHERE id = ?')->execute([$act, ahora(), $p['id']]);
        registrar('producto', $p['id'], $accion, $motivo, ['activo' => (int)$p['activo']], ['activo' => $act]);
        aviso($act ? 'Producto activado: vuelve a aparecer en el sitio.' : 'Producto desactivado: ya no aparece en el sitio.');
        redirigir('producto.php?id=' . urlencode($p['id']));
    }

    $n = [
        'id' => $nuevo ? strtoupper(post('id')) : $p['id'],
        'marca' => post('marca'), 'grasa' => post('grasa'), 'linea' => post('linea'), 'sabor' => post('sabor'),
        'ml' => (int)post('ml'), 'unidades' => (int)post('unidades', '1'),
        'envase' => post('envase'), 'envase_candidato' => post('envase_candidato'),
        'ean' => preg_replace('/\D/', '', post('ean')), 'estado_ean' => post('estado_ean'),
        'pack_tienda' => isset($_POST['pack_tienda']) ? 1 : 0,
    ];
    $fuentes = [];
    foreach ((array)($_POST['fuente_nombre'] ?? []) as $i => $fn) {
        $fn = trim((string)$fn); $fu = trim((string)($_POST['fuente_url'][$i] ?? ''));
        if ($fn === '' && $fu === '') continue;
        if ($fn === '' || !preg_match('#^https?://#i', $fu)) { $errores[] = 'Cada fuente necesita un nombre y un enlace que empiece con http:// o https://.'; continue; }
        $fuentes[] = ['nombre' => mb_substr($fn, 0, 120), 'url' => mb_substr($fu, 0, 500)];
    }
    if (!preg_match('/^[A-Z0-9-]{3,20}$/', $n['id'])) $errores[] = 'El código USKU solo admite mayúsculas, números y guiones (3 a 20).';
    if ($nuevo) { $st = $pdo->prepare('SELECT 1 FROM productos WHERE id = ?'); $st->execute([$n['id']]); if ($st->fetch()) $errores[] = 'Ya existe un producto con el código ' . $n['id'] . '.'; }
    if ($n['marca'] === '') $errores[] = 'Indica la marca.';
    if (!isset(GRASAS[$n['grasa']])) $errores[] = 'Elige el tipo de leche.';
    if (!isset(LINEAS[$n['linea']])) $errores[] = 'Elige la línea.';
    if ($n['ml'] < 1 || $n['ml'] > 100000) $errores[] = 'El volumen debe estar en mililitros (1 L = 1000).';
    if ($n['unidades'] < 1 || $n['unidades'] > 500) $errores[] = 'Las unidades deben ser 1 o más.';
    if ($n['envase'] !== '' && !in_array($n['envase'], ENVASES, true)) $errores[] = 'Envase no válido.';
    if ($n['envase_candidato'] !== '' && !in_array($n['envase_candidato'], ENVASES, true)) $errores[] = 'Envase candidato no válido.';
    if ($n['ean'] !== '') {
        if (!ean_valido($n['ean'])) $errores[] = 'El EAN ' . $n['ean'] . ' no supera el dígito de control. Revísalo en la etiqueta.';
        if (!isset(ESTADOS_EAN[$n['estado_ean']])) $errores[] = 'Indica si el EAN está documentado o es candidato.';
        $st = $pdo->prepare('SELECT id FROM productos WHERE ean = ? AND id <> ?'); $st->execute([$n['ean'], $n['id']]);
        if ($dup = $st->fetchColumn()) $errores[] = 'Ese EAN ya está asignado a ' . $dup . '. Un código identifica una sola presentación.';
    } else { $n['estado_ean'] = ''; }
    if (!$fuentes) $errores[] = 'Agrega al menos una fuente (ficha del fabricante o de la tienda).';

    if (!$errores) {
        $lact = in_array($n['linea'], ['sin lactosa', 'zerolacto'], true) ? 1 : 0;
        $vals = [$n['marca'], $n['grasa'], $n['linea'], $lact, $n['sabor'] ?: null, $n['ml'], $n['unidades'], $n['envase'] ?: null, $n['envase_candidato'] ?: null, $n['ean'] ?: null, $n['estado_ean'] ?: null, $n['pack_tienda'], ahora()];
        $pdo->beginTransaction();
        if ($nuevo) {
            $pdo->prepare('INSERT INTO productos (marca, grasa, linea, lactosa, sabor, ml, unidades, envase, envase_candidato, ean, estado_ean, pack_tienda, actualizado, id, activo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)')->execute(array_merge($vals, [$n['id']]));
        } else {
            $pdo->prepare('UPDATE productos SET marca=?, grasa=?, linea=?, lactosa=?, sabor=?, ml=?, unidades=?, envase=?, envase_candidato=?, ean=?, estado_ean=?, pack_tienda=?, actualizado=? WHERE id=?')->execute(array_merge($vals, [$n['id']]));
            $pdo->prepare('DELETE FROM fuentes WHERE producto_id = ?')->execute([$n['id']]);
        }
        $if = $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url, orden) VALUES (?,?,?,?)');
        foreach ($fuentes as $i => $f) $if->execute([$n['id'], $f['nombre'], $f['url'], $i]);
        $antes = $nuevo ? null : array_diff_key($p, ['actualizado' => 1]);
        registrar('producto', $n['id'], $nuevo ? 'crear' : 'editar', $motivo, $antes, array_merge($n, ['fuentes' => $fuentes]));
        $pdo->commit();
        aviso($nuevo ? 'Producto ' . $n['id'] . ' creado.' : 'Cambios guardados.');
        redirigir('producto.php?id=' . urlencode($n['id']));
    }
    $p = array_merge($p, $n, ['fuentes' => $fuentes]);
}

$fuentesForm = $p['fuentes']; while (count($fuentesForm) < 3) $fuentesForm[] = ['nombre' => '', 'url' => ''];
$sel = function ($opts, $val, $vacio = null) {
    $o = $vacio !== null ? '<option value="">' . h($vacio) . '</option>' : '';
    foreach ($opts as $k => $t) { $k = is_int($k) ? $t : $k; $o .= '<option value="' . h($k) . '"' . ((string)$val === (string)$k ? ' selected' : '') . '>' . h($t) . '</option>'; }
    return $o;
};
cabecera($nuevo ? 'Nuevo producto' : $p['id'], $u, 'productos');
?>
<p><a href="productos.php">← Productos</a></p>
<h1><?= $nuevo ? 'Nuevo producto' : h($p['id']) ?></h1>
<?php if (!$nuevo): ?><p class="lead"><?= h(nombre_producto($p)) ?><?= $p['activo'] ? '' : ' · <span class="u-chip">Desactivado</span>' ?> · <a href="../#/producto/<?= urlencode($p['id']) ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a></p><?php endif; ?>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>

<form method="post" class="form grid2">
  <?= csrf_campo() ?>
  <fieldset><legend>Identidad</legend>
    <label>Código USKU <input name="id" value="<?= h($p['id']) ?>" <?= $nuevo ? 'required' : 'readonly' ?> pattern="[A-Za-z0-9\-]{3,20}"><small><?= $nuevo ? 'Sugerido automáticamente. No se puede cambiar después.' : 'No se puede cambiar.' ?></small></label>
    <label>Marca <input name="marca" value="<?= h($p['marca']) ?>" required maxlength="80" list="marcas"></label>
    <datalist id="marcas"><option value="Colun"><option value="Soprole"></datalist>
    <label>Tipo <select name="grasa"><?= $sel(GRASAS, $p['grasa']) ?></select></label>
    <label>Línea <select name="linea"><?= $sel(LINEAS, $p['linea']) ?></select><small>Sin lactosa y Zerolacto se marcan solos como libres de lactosa.</small></label>
    <label>Sabor <input name="sabor" value="<?= h($p['sabor']) ?>" maxlength="60" placeholder="Vacío si es natural"></label>
  </fieldset>
  <fieldset><legend>Presentación</legend>
    <label>Volumen por unidad (ml) <input name="ml" type="number" min="1" value="<?= h($p['ml']) ?>" required><small>1 L = 1000 · 200 cc = 200</small></label>
    <label>Unidades <input name="unidades" type="number" min="1" value="<?= h($p['unidades']) ?>" required><small>1 si es una caja suelta; 6 si es un pack de seis.</small></label>
    <label>Envase confirmado <select name="envase"><?= $sel(ENVASES, $p['envase'], 'No informado') ?></select></label>
    <label>Envase candidato <select name="envase_candidato"><?= $sel(ENVASES, $p['envase_candidato'], 'Ninguno') ?></select><small>Úsalo si la fuente sugiere un envase pero no lo confirma.</small></label>
    <label class="check"><input type="checkbox" name="pack_tienda" <?= $p['pack_tienda'] ? 'checked' : '' ?>> Es un pack armado por la tienda</label>
  </fieldset>
  <fieldset><legend>Código de barras</legend>
    <label>EAN / GTIN <input name="ean" value="<?= h($p['ean']) ?>" inputmode="numeric" pattern="[0-9 ]*" maxlength="16" placeholder="Vacío si no está corroborado"></label>
    <label>Estado del EAN <select name="estado_ean"><?= $sel(ESTADOS_EAN, $p['estado_ean'], '—') ?></select><small>«Documentado» solo si lo viste en la etiqueta o en una ficha legible del fabricante.</small></label>
  </fieldset>
  <fieldset><legend>Fuentes</legend>
    <?php foreach ($fuentesForm as $f): ?>
      <div class="pair"><input name="fuente_nombre[]" value="<?= h($f['nombre']) ?>" placeholder="Ficha de COLUN" aria-label="Nombre de la fuente"><input name="fuente_url[]" value="<?= h($f['url']) ?>" placeholder="https://…" aria-label="Enlace de la fuente"></div>
    <?php endforeach; ?>
  </fieldset>
  <div class="full"><?= campo_motivo() ?><button class="u-btn" name="accion" value="guardar"><?= $nuevo ? 'Crear producto' : 'Guardar cambios' ?></button></div>
</form>

<?php if (!$nuevo): ?>
<details class="danger"><summary>Desactivar o borrar</summary>
  <p>Desactivar lo oculta del sitio y conserva su historial y precios. Borrar elimina también sus fuentes, precios y vínculos con tiendas.</p>
  <form method="post" class="form"><?= csrf_campo() ?><?= campo_motivo('Ej.: el fabricante descontinuó esta presentación') ?>
    <div class="btns"><?php if ($p['activo']): ?><button class="u-btn u-btn--line" name="accion" value="desactivar">Desactivar</button><?php else: ?><button class="u-btn u-btn--line" name="accion" value="activar">Activar</button><?php endif; ?>
    <button class="u-btn danger-btn" name="accion" value="borrar" onclick="return confirm('¿Borrar <?= h($p['id']) ?> definitivamente?')">Borrar definitivamente</button></div>
  </form>
</details>
<?php endif; pie();
