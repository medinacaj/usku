<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$o = $id ? oferta($id) : null;
if ($id && !$o) { http_response_code(404); exit('Ficha no encontrada.'); }
$nuevo = !$o;
if ($nuevo) $o = ['id' => 0, 'tienda' => '', 'grupo' => '', 'identidad' => 'candidato', 'ean' => '', 'titulo' => '', 'url' => '', 'nota' => '', 'para' => []];
$productos = $pdo->query('SELECT * FROM productos ORDER BY activo DESC, id')->fetchAll();
$porId = array_column($productos, null, 'id');
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $motivo = post('motivo');
    if ($motivo === '') $errores[] = 'Escribe el motivo del cambio.';
    if (!$nuevo && post('accion') === 'borrar' && !$errores) {
        $pdo->prepare('DELETE FROM ofertas WHERE id = ?')->execute([$o['id']]);
        registrar('tienda', (string)$o['id'], 'borrar', $motivo, $o, null);
        aviso('Ficha de ' . $o['tienda'] . ' borrada, con sus precios.');
        redirigir('tiendas.php');
    }
    $n = ['tienda' => post('tienda'), 'grupo' => post('grupo'), 'identidad' => post('identidad'), 'ean' => preg_replace('/\D/', '', post('ean')),
          'titulo' => post('titulo'), 'url' => post('url'), 'nota' => post('nota'),
          'para' => array_values(array_intersect(array_map('strval', (array)($_POST['para'] ?? [])), array_keys($porId)))];
    if ($n['tienda'] === '') $errores[] = 'Indica la tienda.';
    if ($n['grupo'] === '') $n['grupo'] = $n['tienda'];
    if ($n['titulo'] === '') $errores[] = 'Copia el título tal como aparece en la tienda.';
    if (!preg_match('#^https?://#i', $n['url'])) $errores[] = 'El enlace debe empezar con http:// o https://.';
    if (!isset(IDENTIDADES[$n['identidad']])) $errores[] = 'Elige la identidad.';
    if (!$n['para']) $errores[] = 'Marca al menos un producto.';
    if ($n['ean'] !== '' && !ean_valido($n['ean'])) $errores[] = 'El EAN ' . $n['ean'] . ' no supera el dígito de control.';
    if ($n['identidad'] === 'mismo_ean') {
        if (count($n['para']) !== 1) $errores[] = 'Con «Mismo EAN» la ficha corresponde a un solo producto.';
        elseif ($n['ean'] === '') $errores[] = 'Con «Mismo EAN» escribe el código que declara la tienda.';
        elseif (($porId[$n['para'][0]]['ean'] ?? '') !== $n['ean']) $errores[] = 'El EAN de la tienda (' . $n['ean'] . ') no coincide con el del producto ' . $n['para'][0] . ' (' . ($porId[$n['para'][0]]['ean'] ?: 'sin EAN') . '). No es la misma presentación: usa «Candidato» o «Ambigua».';
    }
    if ($n['identidad'] === 'ambigua' && count($n['para']) < 2) $errores[] = 'Con «Ambigua» marca las presentaciones posibles (al menos dos).';
    if (!$errores) {
        $pdo->beginTransaction();
        $vals = [mb_substr($n['tienda'], 0, 120), mb_substr($n['grupo'], 0, 120), $n['identidad'], $n['ean'] ?: null, mb_substr($n['titulo'], 0, 255), mb_substr($n['url'], 0, 500), $n['nota'] !== '' ? mb_substr($n['nota'], 0, 500) : null, ahora()];
        if ($nuevo) { $pdo->prepare('INSERT INTO ofertas (tienda, grupo, identidad, ean, titulo, url, nota, actualizado) VALUES (?,?,?,?,?,?,?,?)')->execute($vals); $oid = (int)$pdo->lastInsertId(); }
        else { $oid = (int)$o['id']; $pdo->prepare('UPDATE ofertas SET tienda=?, grupo=?, identidad=?, ean=?, titulo=?, url=?, nota=?, actualizado=? WHERE id=?')->execute(array_merge($vals, [$oid])); $pdo->prepare('DELETE FROM oferta_productos WHERE oferta_id = ?')->execute([$oid]); }
        $ip = $pdo->prepare('INSERT INTO oferta_productos (oferta_id, producto_id) VALUES (?,?)');
        foreach ($n['para'] as $pid) $ip->execute([$oid, $pid]);
        if (!$nuevo && $n['identidad'] !== 'mismo_ean') $pdo->prepare('DELETE FROM precios WHERE oferta_id = ?')->execute([$oid]);
        registrar('tienda', (string)$oid, $nuevo ? 'crear' : 'editar', $motivo, $nuevo ? null : $o, $n);
        $pdo->commit();
        aviso($nuevo ? 'Ficha de tienda agregada.' : 'Cambios guardados.');
        redirigir('tienda.php?id=' . $oid);
    }
    $o = array_merge($o, $n);
}
cabecera($nuevo ? 'Nueva ficha de tienda' : $o['tienda'], $u, 'tiendas');
?>
<p><a href="tiendas.php">← Tiendas</a></p>
<h1><?= $nuevo ? 'Nueva ficha de tienda' : h($o['tienda']) ?></h1>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
<form method="post" class="form grid2">
  <?= csrf_campo() ?>
  <fieldset><legend>Ficha</legend>
    <label>Tienda <input name="tienda" value="<?= h($o['tienda']) ?>" required maxlength="120"></label>
    <label>Grupo comercial <input name="grupo" value="<?= h($o['grupo']) ?>" maxlength="120"><small>Ej.: Jumbo y Santa Isabel son del mismo grupo y no cuentan como dos confirmaciones independientes.</small></label>
    <label>Título tal como aparece <input name="titulo" value="<?= h($o['titulo']) ?>" required maxlength="255"></label>
    <label>Enlace a la ficha <input name="url" value="<?= h($o['url']) ?>" required placeholder="https://…"></label>
    <label>EAN que declara la tienda <input name="ean" value="<?= h($o['ean']) ?>" inputmode="numeric" maxlength="16"></label>
    <label>Nota <input name="nota" value="<?= h($o['nota']) ?>" maxlength="500" placeholder="Qué falta o por qué es dudosa"></label>
  </fieldset>
  <fieldset><legend>Identidad</legend>
    <?php foreach (IDENTIDADES as $k => $t): ?><label class="check"><input type="radio" name="identidad" value="<?= h($k) ?>" <?= $o['identidad'] === $k ? 'checked' : '' ?>> <?= h($t) ?></label><?php endforeach; ?>
    <p class="muted small">«Mismo EAN» exige un solo producto y que el código de la tienda sea igual al del producto. Solo esas fichas reciben precios.</p>
    <div class="checklist" role="group" aria-label="Productos">
      <?php foreach ($productos as $p): ?><label class="check"><input type="checkbox" name="para[]" value="<?= h($p['id']) ?>" <?= in_array($p['id'], $o['para'], true) ? 'checked' : '' ?>> <code><?= h($p['id']) ?></code> <?= h(nombre_producto($p)) ?><?= $p['activo'] ? '' : ' (desactivado)' ?></label><?php endforeach; ?>
    </div>
  </fieldset>
  <div class="full"><?= campo_motivo('Ej.: la ficha declara el EAN 7802920007410') ?><button class="u-btn"><?= $nuevo ? 'Agregar ficha' : 'Guardar cambios' ?></button></div>
</form>
<?php if (!$nuevo): ?>
<details class="danger"><summary>Borrar esta ficha</summary>
  <form method="post" class="form"><?= csrf_campo() ?><?= campo_motivo('Ej.: la tienda retiró el producto') ?><button class="u-btn danger-btn" name="accion" value="borrar" onclick="return confirm('¿Borrar esta ficha y sus precios?')">Borrar ficha y sus precios</button></form>
</details>
<?php endif; pie();
