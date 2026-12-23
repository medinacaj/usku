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
function prefijo(string $cat): string {
    $m = ['leche' => 'LCH', 'aceite' => 'ACE', 'arroz' => 'ARR', 'pañales' => 'PAN'];
    $c = mb_strtoupper(preg_replace('/[^a-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $cat) ?: 'OTR'));
    return 'CL-' . ($m[$cat] ?? (substr($c, 0, 3) ?: 'OTR')) . '-';
}
function siguiente_id(string $cat): string {
    $pre = prefijo($cat);
    $st = db()->prepare('SELECT id FROM productos WHERE id LIKE ? ORDER BY id DESC LIMIT 1');
    $st->execute([$pre . '%']);
    $u = (string)$st->fetchColumn();
    return $pre . str_pad((string)($u ? (int)substr($u, strlen($pre)) + 1 : 1), 3, '0', STR_PAD_LEFT);
}
$sugeridos = [];
foreach (array_keys(CATEGORIAS) as $c) $sugeridos[$c] = siguiente_id($c);

if ($nuevo) {
    $p = ['id' => siguiente_id('leche'), 'categoria' => 'leche', 'variedad' => '', 'marca' => '', 'grasa' => 'entera', 'linea' => 'natural', 'nombre' => '', 'rubro' => 'Lácteos y huevos', 'sabor' => '', 'modelo' => '', 'color' => '', 'capacidad' => '', 'contenido' => 1000, 'unidad' => 'ml', 'unidades' => 1, 'envase' => '', 'envase_candidato' => '', 'ean' => '', 'estado_ean' => '', 'pack_tienda' => 0, 'activo' => 1, 'fuentes' => []];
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
        'categoria' => mb_strtolower(post('categoria', 'leche')), 'variedad' => post('variedad'), 'nombre' => mb_substr(post('nombre'), 0, 160), 'rubro' => post('rubro'),
        'marca' => post('marca'), 'grasa' => post('grasa'), 'linea' => post('linea'), 'sabor' => post('sabor'),
        'contenido' => (int)post('contenido'), 'unidad' => post('unidad', 'ml'), 'unidades' => (int)post('unidades', '1'),
        'envase' => post('envase'), 'envase_candidato' => post('envase_candidato'),
        'ean' => preg_replace('/\D/', '', post('ean')), 'estado_ean' => post('estado_ean'),
        'modelo' => mb_substr(post('modelo'), 0, 80), 'color' => mb_substr(post('color'), 0, 40), 'capacidad' => mb_substr(post('capacidad'), 0, 20),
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
    if (!preg_match('/^[\p{L}, ]{3,40}$/u', $n['categoria'])) $errores[] = 'Indica la categoría (por ejemplo: leche, aceite, arroz, pañales).';
    $esLeche = $n['categoria'] === 'leche';
    if ($esLeche) {
        if (!isset(GRASAS[$n['grasa']])) $errores[] = 'Elige el tipo de leche.';
        if (!isset(LINEAS[$n['linea']])) $errores[] = 'Elige la línea.';
        $n['variedad'] = ''; $n['nombre'] = '';
        $n['unidad'] = 'ml';
    } else {
        $n['grasa'] = ''; $n['linea'] = '';
        if ($n['variedad'] === '' && $n['nombre'] === '') $errores[] = 'Indica el nombre del producto o su variedad (por ejemplo: maravilla, grado 2, talla G).';
    }
    if (!in_array($n['rubro'], RUBROS, true)) $errores[] = 'Elige el rubro.';
    if (!isset(UNIDADES_MEDIDA[$n['unidad']])) $errores[] = 'Elige la unidad del contenido.';
    if ($n['contenido'] < 1 || $n['contenido'] > 1000000) $errores[] = 'El contenido debe ser un número: mililitros (1 L = 1000), gramos (1 kg = 1000) o unidades.';
    $n['envase'] = mb_substr($n['envase'], 0, 20); $n['envase_candidato'] = mb_substr($n['envase_candidato'], 0, 20);
    if ($n['unidades'] < 1 || $n['unidades'] > 500) $errores[] = 'Las unidades deben ser 1 o más.';
    if ($n['ean'] !== '') {
        if (!ean_valido($n['ean'])) $errores[] = 'El EAN ' . $n['ean'] . ' no supera el dígito de control. Revísalo en la etiqueta.';
        if (!isset(ESTADOS_EAN[$n['estado_ean']])) $errores[] = 'Indica si el EAN está documentado o es candidato.';
        $dup = id_por_ean($n['ean'], false);
        if ($dup !== null && $dup !== $n['id']) $errores[] = 'Ese EAN ya está asignado a ' . $dup . '. Un código identifica una sola presentación.';
    } else { $n['estado_ean'] = ''; }
    if (!$fuentes) $errores[] = 'Agrega al menos una fuente (ficha del fabricante o de la tienda).';

    if (!$errores) {
        $lact = $esLeche ? (in_array($n['linea'], ['sin lactosa', 'zerolacto'], true) ? 1 : 0) : null;
        $vals = [$n['categoria'], $n['variedad'] ?: null, $n['marca'], $n['grasa'] ?: null, $n['linea'] ?: null, $lact, $n['sabor'] ?: null, $n['contenido'], $n['unidad'], $n['unidades'], $n['envase'] ?: null, $n['envase_candidato'] ?: null, $n['ean'] ?: null, $n['estado_ean'] ?: null, $n['pack_tienda'], ahora(), $n['nombre'] ?: null, $n['rubro'], 'manual', texto_busqueda($n), $n['modelo'] ?: null, $n['color'] ?: null, $n['capacidad'] ?: null];
        $pdo->beginTransaction();
        if ($nuevo) {
            $pdo->prepare('INSERT INTO productos (categoria, variedad, marca, grasa, linea, lactosa, sabor, contenido, unidad, unidades, envase, envase_candidato, ean, estado_ean, pack_tienda, actualizado, nombre, rubro, origen, busqueda, modelo, color, capacidad, id, activo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)')->execute(array_merge($vals, [$n['id']]));
        } else {
            $pdo->prepare('UPDATE productos SET categoria=?, variedad=?, marca=?, grasa=?, linea=?, lactosa=?, sabor=?, contenido=?, unidad=?, unidades=?, envase=?, envase_candidato=?, ean=?, estado_ean=?, pack_tienda=?, actualizado=?, nombre=?, rubro=?, origen=?, busqueda=?, modelo=?, color=?, capacidad=? WHERE id=?')->execute(array_merge($vals, [$n['id']]));
            $pdo->prepare('DELETE FROM fuentes WHERE producto_id = ?')->execute([$n['id']]);
        }
        $if = $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url, orden) VALUES (?,?,?,?)');
        foreach ($fuentes as $i => $f) $if->execute([$n['id'], $f['nombre'], $f['url'], $i]);
        asignar_canonicos($pdo, [$n['id']]);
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
<?php if (!$nuevo): ?><p class="lead"><?= h(nombre_producto($p)) ?><?= $p['activo'] ? '' : ' · <span class="u-chip">Desactivado</span>' ?> · <a href="../#/producto/<?= urlencode($p['id']) ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a> · ID canónico <code><?= h($p['canonico_id']) ?></code> · <a href="tienda.php?producto=<?= urlencode($p['id']) ?>">Agregar una tienda</a></p><?php endif; ?>
<?php if (($p['estado_ean'] ?? '') === 'sin_verificar'): ?><div class="note"><b>Producto de una carga masiva, sin verificar.</b> Si completas los datos con la etiqueta en la mano y eliges el estado del EAN, pasa a ser una ficha revisada y las próximas cargas no la cambian.</div><?php endif; ?>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>

<form method="post" class="form grid2">
  <?= csrf_campo() ?>
  <fieldset><legend>Identidad</legend>
    <label>Código USKU <input name="id" value="<?= h($p['id']) ?>" <?= $nuevo ? 'required' : 'readonly' ?> pattern="[A-Za-z0-9\-]{3,20}"><small><?= $nuevo ? 'Sugerido automáticamente. No se puede cambiar después.' : 'No se puede cambiar.' ?></small></label>
    <label>Rubro <select name="rubro"><?= $sel(array_combine(RUBROS, RUBROS), $p['rubro']) ?></select></label>
    <label>Categoría <input name="categoria" id="categoria" value="<?= h($p['categoria']) ?>" required maxlength="40" list="categorias"><small>Elige una o escribe otra nueva en minúsculas.</small></label>
    <datalist id="categorias"><?php foreach (CATEGORIAS as $k => $t) echo '<option value="' . h($k) . '">'; ?></datalist>
    <label>Marca <input name="marca" value="<?= h($p['marca']) ?>" required maxlength="80" list="marcas"></label>
    <datalist id="marcas"><?php foreach ($pdo->query('SELECT marca FROM productos GROUP BY marca ORDER BY COUNT(*) DESC LIMIT 400') as $m) echo '<option value="' . h($m['marca']) . '">'; ?></datalist>
    <div class="solo-leche">
    <label>Tipo de leche <select name="grasa"><?= $sel(GRASAS, $p['grasa']) ?></select></label>
    <label>Línea <select name="linea"><?= $sel(LINEAS, $p['linea']) ?></select><small>Sin lactosa y Zerolacto se marcan solos como libres de lactosa.</small></label>
    </div>
    <label class="solo-otras">Nombre <input name="nombre" value="<?= h($p['nombre']) ?>" maxlength="160" placeholder="Ej.: Galletas de avena con chocolate"><small>Sin la marca ni el tamaño. Si lo dejas vacío, se arma con la categoría y la variedad.</small></label>
    <label class="solo-otras">Variedad <input name="variedad" value="<?= h($p['variedad']) ?>" maxlength="120" placeholder="Ej.: maravilla · grado 2 · talla G"><small>Lo que distingue esta presentación de otras de la misma marca.</small></label>
    <label>Sabor <input name="sabor" value="<?= h($p['sabor']) ?>" maxlength="60" placeholder="Vacío si es natural"></label>
    <label class="solo-otras">Modelo <input name="modelo" value="<?= h($p['modelo']) ?>" maxlength="80" placeholder="Ej.: WH-1000XM5"><small>Para electrónica y similares. Con modelo, el nombre de la tienda puede variar y USKU igual lo reconoce.</small></label>
    <label class="solo-otras">Color <input name="color" value="<?= h($p['color']) ?>" maxlength="40" placeholder="Solo si hay varios colores"></label>
    <label class="solo-otras">Capacidad <input name="capacidad" value="<?= h($p['capacidad']) ?>" maxlength="20" placeholder="Ej.: 128GB"></label>
  </fieldset>
  <fieldset><legend>Presentación</legend>
    <label>Contenido por unidad <input name="contenido" type="number" min="1" value="<?= h($p['contenido']) ?>" required><small>1 L = 1000 ml · 1 kg = 1000 g · 200 cc = 200 ml</small></label>
    <label>Medido en <select name="unidad" id="unidad"><?= $sel(UNIDADES_MEDIDA, $p['unidad']) ?></select></label>
    <label>Unidades <input name="unidades" type="number" min="1" value="<?= h($p['unidades']) ?>" required><small>1 si es una caja suelta; 6 si es un pack de seis.</small></label>
    <label>Envase confirmado <input name="envase" value="<?= h($p['envase']) ?>" maxlength="20" list="envases" placeholder="Vacío si no se sabe"><small>Solo si cambia el código de barras: Mid o Edge en leche; botella, bolsa o caja en otras.</small></label>
    <label>Envase candidato <input name="envase_candidato" value="<?= h($p['envase_candidato']) ?>" maxlength="20" list="envases" placeholder="Ninguno"><small>Úsalo si la fuente sugiere un envase pero no lo confirma.</small></label>
    <datalist id="envases"><?php foreach (array_merge(ENVASES, ['Botella', 'Bolsa', 'Caja', 'Doypack', 'Lata']) as $e) echo '<option value="' . h($e) . '">'; ?></datalist>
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

<script>
{
  const cat = document.getElementById('categoria'), un = document.getElementById('unidad'), id = document.querySelector('[name=id]');
  const sug = <?= json_encode($sugeridos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, nuevo = <?= $nuevo ? 'true' : 'false' ?>;
  const ver = () => {
    const leche = cat.value.trim().toLowerCase() === 'leche';
    document.querySelectorAll('.solo-leche').forEach(e => e.hidden = !leche);
    document.querySelectorAll('.solo-otras').forEach(e => e.hidden = leche);
    if (leche) un.value = 'ml';
    if (nuevo && sug[cat.value.trim().toLowerCase()] && /^CL-[A-Z]{3}-\d{3}$/.test(id.value)) id.value = sug[cat.value.trim().toLowerCase()];
  };
  cat.addEventListener('input', ver); ver();
}
</script>
<?php if (!$nuevo): ?>
<details class="danger"><summary>Desactivar o borrar</summary>
  <p>Desactivar lo oculta del sitio y conserva su historial y precios. Borrar elimina también sus fuentes, precios y vínculos con tiendas.</p>
  <form method="post" class="form"><?= csrf_campo() ?><?= campo_motivo('Ej.: el fabricante descontinuó esta presentación') ?>
    <div class="btns"><?php if ($p['activo']): ?><button class="u-btn u-btn--line" name="accion" value="desactivar">Desactivar</button><?php else: ?><button class="u-btn u-btn--line" name="accion" value="activar">Activar</button><?php endif; ?>
    <button class="u-btn danger-btn" name="accion" value="borrar" onclick="return confirm('¿Borrar <?= h($p['id']) ?> definitivamente?')">Borrar definitivamente</button></div>
  </form>
</details>
<?php endif; pie();
