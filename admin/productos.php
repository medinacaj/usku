<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$q = trim((string)($_GET['q'] ?? ''));
$filtro = (string)($_GET['filtro'] ?? '');
$rubro = (string)($_GET['rubro'] ?? '');
$pag = max(1, (int)($_GET['pagina'] ?? 1));
$w = [$filtro === 'inactivos' ? 'p.activo = 0' : 'p.activo = 1'];
if ($filtro === 'sin_ean') $w[] = 'p.ean IS NULL';
if ($filtro === 'candidato') $w[] = "p.estado_ean = 'candidato'";
if ($filtro === 'sin_contenido') $w[] = 'p.contenido IS NULL';
$POR = 50;
list($total, $rows) = buscar_productos(['q' => $q, 'rubro' => $rubro, 'origen' => isset(ORIGENES[$filtro]) ? $filtro : ''], $pag, $POR, $w);
$paginas = max(1, (int)ceil($total / $POR));
$enlace = function (int $n) use ($q, $filtro, $rubro): string { return 'productos.php?' . http_build_query(['q' => $q, 'filtro' => $filtro, 'rubro' => $rubro, 'pagina' => $n]); };
$estados = ['documentado' => ['exact', 'Documentado'], 'candidato' => ['review', 'Por confirmar'], 'sin_verificar' => ['', 'Sin verificar']];
cabecera('Productos', $u, 'productos');
?>
<div class="head"><h1>Productos</h1><span class="btns"><a class="u-btn u-btn--line" href="importar.php">Carga masiva</a><a class="u-btn" href="producto.php">Agregar producto</a></span></div>
<p class="lead">Cada fila es una presentación: misma categoría, marca, variedad, contenido, cantidad y envase. Si cambia uno de esos datos, es otro producto.</p>
<form class="filters" method="get">
  <input name="q" value="<?= h($q) ?>" placeholder="Buscar por nombre, marca o código de barras" aria-label="Buscar">
  <select name="rubro" aria-label="Rubro"><option value="">Todos los rubros</option><?php foreach (RUBROS as $r) echo '<option' . ($r === $rubro ? ' selected' : '') . '>' . h($r) . '</option>'; ?></select>
  <select name="filtro" aria-label="Filtro">
    <option value="">Todos los activos</option>
    <option value="candidato"<?= $filtro === 'candidato' ? ' selected' : '' ?>>EAN por confirmar</option>
    <option value="sin_ean"<?= $filtro === 'sin_ean' ? ' selected' : '' ?>>Sin código de barras</option>
    <option value="sin_contenido"<?= $filtro === 'sin_contenido' ? ' selected' : '' ?>>Sin contenido (ml, g)</option>
    <?php foreach (ORIGENES as $k => $t) echo '<option value="' . $k . '"' . ($filtro === $k ? ' selected' : '') . '>' . h($t) . '</option>'; ?>
    <option value="inactivos"<?= $filtro === 'inactivos' ? ' selected' : '' ?>>Desactivados</option>
  </select>
  <button class="u-btn u-btn--line">Filtrar</button>
</form>
<p class="muted"><?= number_format($total, 0, ',', '.') ?> productos<?= $paginas > 1 ? ' · página ' . $pag . ' de ' . $paginas : '' ?></p>
<table class="tbl">
  <thead><tr><th>Producto</th><th>Marca</th><th>Medida</th><th>Rubro</th><th>Código de barras</th><th>Estado</th><th>Código USKU</th><th>Tiendas</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td><b><?= h(nombre_sin_marca($p)) ?></b></td>
      <td><?= h($p['marca']) ?></td>
      <td><?= $p['contenido'] ? h(medida_con_envase($p)) : '<span class="muted">Falta</span>' ?></td>
      <td><?= h($p['rubro']) ?></td>
      <td><?= $p['ean'] ? '<code>' . h($p['ean']) . '</code>' : '<span class="muted">Sin código</span>' ?></td>
      <td><?php if ($p['ean']): ?><?php $e = $estados[$p['estado_ean']] ?? ['', $p['estado_ean']]; ?><span class="u-chip"<?= $e[0] ? ' data-status="' . $e[0] . '"' : '' ?>><?= h($e[1]) ?></span><?php endif; ?></td>
      <td><code><?= h($p['id']) ?></code></td>
      <td data-th="Tiendas"><?= (int)$p['confirmadas'] ?></td>
      <td><a href="producto.php?id=<?= urlencode($p['id']) ?>">Editar</a></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="muted">No hay productos con ese filtro.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php if ($paginas > 1): ?><p class="btns"><?php if ($pag > 1): ?><a class="u-btn u-btn--line" href="<?= h($enlace($pag - 1)) ?>">← Anterior</a><?php endif; if ($pag < $paginas): ?><a class="u-btn u-btn--line" href="<?= h($enlace($pag + 1)) ?>">Siguiente →</a><?php endif; ?></p><?php endif; ?>
<?php pie();
