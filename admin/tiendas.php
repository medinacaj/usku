<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$rows = db()->query('SELECT o.*, GROUP_CONCAT(op.producto_id ORDER BY op.producto_id SEPARATOR ", ") AS productos,
  (SELECT MAX(capturado) FROM precios pr WHERE pr.oferta_id = o.id) AS ultimo_precio
  FROM ofertas o LEFT JOIN oferta_productos op ON op.oferta_id = o.id GROUP BY o.id ORDER BY o.tienda, o.id')->fetchAll();
$chip = ['mismo_ean' => ['exact', 'Mismo EAN'], 'candidato' => ['review', 'Candidato'], 'ambigua' => ['other', 'Ambigua']];
cabecera('Tiendas', $u, 'tiendas');
?>
<div class="head"><h1>Tiendas</h1><a class="u-btn" href="tienda.php">Agregar ficha de tienda</a></div>
<p class="lead">Cada fila es una ficha de producto publicada por una tienda. Solo las fichas con <b>el mismo EAN</b> que el producto se comparan y pueden recibir precios.</p>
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
