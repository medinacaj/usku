<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$q = trim((string)($_GET['q'] ?? ''));
$st = db()->prepare('SELECT o.*, GROUP_CONCAT(op.producto_id ORDER BY op.producto_id SEPARATOR ", ") AS productos,
  (SELECT MAX(capturado) FROM precios pr WHERE pr.oferta_id = o.id) AS ultimo_precio
  FROM ofertas o LEFT JOIN oferta_productos op ON op.oferta_id = o.id WHERE o.tienda LIKE ? OR o.titulo LIKE ? OR o.ean LIKE ? GROUP BY o.id ORDER BY o.tienda, o.id LIMIT 200');
$st->execute(array_fill(0, 3, '%' . $q . '%'));
$rows = $st->fetchAll();
$chip = ['mismo_ean' => ['exact', 'Mismo EAN'], 'candidato' => ['review', 'Candidato'], 'automatica' => ['exact', 'Automática'], 'ambigua' => ['other', 'Ambigua'], 'revisada' => ['exact', 'Revisada'], 'pendiente' => ['review', 'En revisión'], 'rechazada' => ['other', 'Sin ficha']];
cabecera('Tiendas', $u, 'tiendas');
?>
<div class="head"><h1>Tiendas</h1><a class="u-btn" href="tienda.php">Agregar ficha de tienda</a></div>
<p class="lead">Cada fila es una ficha de producto publicada por una tienda. Se comparan las que tienen <b>el mismo código de barras</b>, las que calzan en marca, nombre y medida, y las que tú confirmaste.</p>
<form class="filters" method="get"><input name="q" value="<?= h($q) ?>" placeholder="Buscar por tienda, título o EAN" aria-label="Buscar"><button class="u-btn u-btn--line">Buscar</button></form>
<?php if (count($rows) === 200): ?><p class="muted">Se muestran las primeras 200 fichas. Usa el buscador para ver otras.</p><?php endif; ?>
<table class="tbl">
  <thead><tr><th>Tienda</th><th>Título en la tienda</th><th>Identidad</th><th>Productos</th><th>Último precio</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $o): ?>
    <tr>
      <td><b><?= h($o['tienda']) ?></b><br><span class="muted small"><?= h($o['grupo']) ?></span></td>
      <td><a href="<?= h($o['url']) ?>" target="_blank" rel="noopener"><?= h($o['titulo']) ?> ↗</a></td>
      <td><span class="u-chip" data-status="<?= $chip[$o['identidad']][0] ?? '' ?>"><?= h($chip[$o['identidad']][1] ?? $o['identidad']) ?></span></td>
      <td><code><?= h($o['productos']) ?></code></td>
      <td><?= $o['ultimo_precio'] ? h(substr($o['ultimo_precio'], 0, 16)) : '<span class="muted">—</span>' ?></td>
      <td><a href="tienda.php?id=<?= (int)$o['id'] ?>">Editar</a></td>
    </tr><?php endforeach; ?></tbody>
</table>
<?php pie();
