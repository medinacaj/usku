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
if ($nuevo && ($x = producto(strtoupper((string)($_GET['producto'] ?? ''))))) $o = array_merge($o, ['para' => [$x['id']], 'ean' => (string)$x['ean']]);
$cargar = function (array $ids) use ($pdo): array {
    $ids = array_slice(array_values(array_unique(array_map('strval', $ids))), 0, 50);
    if (!$ids) return [];
    $st = $pdo->prepare('SELECT * FROM productos WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    $st->execute($ids);
    return array_column($st->fetchAll(), null, 'id');
};
$porId = $cargar($_SERVER['REQUEST_METHOD'] === 'POST' ? array_filter((array)($_POST['para'] ?? []), 'is_string') : $o['para']);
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
    if (in_array($n['identidad'], ['revisada', 'automatica'], true)) {
        if (count($n['para']) !== 1) $errores[] = 'Con «Revisada» o «Automática» la ficha corresponde a un solo producto.';
        elseif (codigos_chocan($n['ean'], $porId[$n['para'][0]]['ean'] ?? null)) $errores[] = 'El código de la tienda y el del producto son distintos: no es la misma presentación.';
    }
    if ($n['identidad'] === 'ambigua' && count($n['para']) < 2) $errores[] = 'Con «Ambigua» marca las presentaciones posibles (al menos dos).';
    if (!$errores) {
        $pdo->beginTransaction();
        $vals = [mb_substr($n['tienda'], 0, 120), mb_substr($n['grupo'], 0, 120), $n['identidad'], $n['ean'] ?: null, mb_substr($n['titulo'], 0, 255), mb_substr($n['url'], 0, 500), $n['nota'] !== '' ? mb_substr($n['nota'], 0, 500) : null, ahora()];
        if ($nuevo) { $pdo->prepare('INSERT INTO ofertas (tienda, grupo, identidad, ean, titulo, url, nota, actualizado) VALUES (?,?,?,?,?,?,?,?)')->execute($vals); $oid = (int)$pdo->lastInsertId(); }
        else { $oid = (int)$o['id']; $pdo->prepare('UPDATE ofertas SET tienda=?, grupo=?, identidad=?, ean=?, titulo=?, url=?, nota=?, actualizado=? WHERE id=?')->execute(array_merge($vals, [$oid])); $pdo->prepare('DELETE FROM oferta_productos WHERE oferta_id = ?')->execute([$oid]); }
        $ip = $pdo->prepare('INSERT INTO oferta_productos (oferta_id, producto_id) VALUES (?,?)');
        foreach ($n['para'] as $pid) $ip->execute([$oid, $pid]);
        $pdo->prepare('UPDATE ofertas SET comercio_id = ? WHERE id = ?')->execute([comercio_id($pdo, $n['tienda'], $n['url'], $n['grupo']), $oid]);
        if (in_array($n['identidad'], ['mismo_ean', 'revisada', 'automatica'], true)) {
            vincular_oferta($pdo, $oid, $n['para'][0], $n['identidad']);
            registrar_coincidencia($pdo, $oid, $porId[$n['para'][0]], 1.0, 'MANUAL', 'CONFIRMED', $motivo);
        } elseif (!$nuevo) $pdo->prepare('DELETE FROM precios WHERE oferta_id = ?')->execute([$oid]);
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
    <p class="muted small">«Mismo EAN» exige un solo producto y que el código de la tienda sea igual al del producto. «Revisada» sirve cuando la tienda no publica el código y tú confirmas el producto. «Automática» la asigna USKU al leer las tiendas. Las tres se comparan en el sitio, cada una con su etiqueta.</p>
    <label>Buscar producto <input type="search" id="buscar-prod" placeholder="Nombre, marca o código de barras" autocomplete="off"><small>Marca abajo los que correspondan.</small></label>
    <div class="checklist" id="lista-prod" role="group" aria-label="Productos">
      <?php foreach ($porId as $p): ?><label class="check"><input type="checkbox" name="para[]" value="<?= h($p['id']) ?>" <?= in_array($p['id'], $o['para'], true) ? 'checked' : '' ?>> <code><?= h($p['id']) ?></code> <?= h(nombre_producto($p)) ?><?= $p['activo'] ? '' : ' (desactivado)' ?></label><?php endforeach; ?>
    </div>
  </fieldset>
  <div class="full"><?= campo_motivo('Ej.: la ficha declara el EAN 7802920007410') ?><button class="u-btn"><?= $nuevo ? 'Agregar ficha' : 'Guardar cambios' ?></button></div>
</form>
<script>
{
  const q = document.getElementById('buscar-prod'), lista = document.getElementById('lista-prod'); let t, n = 0;
  q.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(async () => {
    const yo = ++n;
    // Lo marcado se conserva; los resultados anteriores sin marcar se reemplazan
    const limpiar = () => lista.querySelectorAll('label').forEach(l => { if (!l.querySelector('input').checked) l.remove(); });
    if (q.value.trim().length < 2) return limpiar();
    const d = await fetch('../api/v1/catalogo.php?q=' + encodeURIComponent(q.value.trim())).then(r => r.json()).catch(() => null);
    if (yo !== n || !d) return;
    limpiar();
    d.productos.forEach(p => {
      if ([...lista.querySelectorAll('input')].some(i => i.value === p.id)) return;
      const l = document.createElement('label'), i = document.createElement('input'), c = document.createElement('code');
      l.className = 'check'; i.type = 'checkbox'; i.name = 'para[]'; i.value = p.id; c.textContent = p.id;
      const med = p.ml ? p.ml + ' ml' : p.g ? p.g + ' g' : p.cuenta ? p.cuenta + ' un' : '';
      l.append(i, ' ', c, ' ' + [p.marca, p.nombre || [p.categoria, p.variedad, p.grasa, p.linea].filter(Boolean).join(' '), (p.unidades > 1 ? p.unidades + ' × ' : '') + med, p.envase].filter(Boolean).join(' · '));
      lista.append(l);
    });
  }, 250); });
}
</script>
<?php if (!$nuevo): ?>
<details class="danger"><summary>Borrar esta ficha</summary>
  <form method="post" class="form"><?= csrf_campo() ?><?= campo_motivo('Ej.: la tienda retiró el producto') ?><button class="u-btn danger-btn" name="accion" value="borrar" onclick="return confirm('¿Borrar esta ficha y sus precios?')">Borrar ficha y sus precios</button></form>
</details>
<?php endif; pie();
