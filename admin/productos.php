<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$q = trim((string)($_GET['q'] ?? ''));
$filtro = (string)($_GET['filtro'] ?? '');
$where = []; $args = [];
if ($q !== '') { $where[] = '(p.id LIKE ? OR p.marca LIKE ? OR p.ean LIKE ? OR p.grasa LIKE ? OR p.linea LIKE ? OR p.categoria LIKE ? OR p.variedad LIKE ?)'; $args = array_fill(0, 7, '%' . $q . '%'); }
if ($filtro === 'sin_ean') $where[] = 'p.ean IS NULL';
if ($filtro === 'candidato') $where[] = "p.estado_ean = 'candidato'";
if ($filtro === 'inactivos') $where[] = 'p.activo = 0'; else $where[] = 'p.activo = 1';
$sql = 'SELECT p.*, (SELECT COUNT(*) FROM oferta_productos op JOIN ofertas o ON o.id = op.oferta_id WHERE op.producto_id = p.id AND o.identidad = "mismo_ean") AS confirmadas
        FROM productos p WHERE ' . implode(' AND ', $where) . ' ORDER BY p.id';
$st = db()->prepare($sql); $st->execute($args);
$rows = $st->fetchAll();
cabecera('Productos', $u, 'productos');
?>
<div class="head"><h1>Productos</h1><a class="u-btn" href="producto.php">Agregar producto</a></div>
<p class="lead">Cada fila es una presentación: misma categoría, marca, variedad, contenido, cantidad y envase. Si cambia uno de esos datos, es otro producto.</p>
<form class="filters" method="get">
  <input name="q" value="<?= h($q) ?>" placeholder="Buscar por código, marca o EAN" aria-label="Buscar">
  <select name="filtro" aria-label="Filtro">
    <option value="">Todos los activos</option>
    <option value="candidato"<?= $filtro === 'candidato' ? ' selected' : '' ?>>EAN por confirmar</option>
    <option value="sin_ean"<?= $filtro === 'sin_ean' ? ' selected' : '' ?>>Sin código de barras</option>
    <option value="inactivos"<?= $filtro === 'inactivos' ? ' selected' : '' ?>>Desactivados</option>
  </select>
  <button class="u-btn u-btn--line">Filtrar</button>
</form>
<table class="tbl">
  <thead><tr><th>Código</th><th>Presentación</th><th>EAN</th><th>Tiendas confirmadas</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td><code><?= h($p['id']) ?></code></td>
      <td><?= h(nombre_producto($p)) ?></td>
      <td><?php if ($p['ean']): ?><code><?= h($p['ean']) ?></code> <?= $p['estado_ean'] === 'candidato' ? '<span class="u-chip" data-status="review">Por confirmar</span>' : '<span class="u-chip" data-status="exact">Documentado</span>' ?><?php else: ?><span class="muted">Sin EAN</span><?php endif; ?></td>
      <td><?= (int)$p['confirmadas'] ?></td>
      <td><a href="producto.php?id=<?= urlencode($p['id']) ?>">Editar</a></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">No hay productos con ese filtro.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php pie();
