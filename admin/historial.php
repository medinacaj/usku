<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pag = max(1, (int)($_GET['p'] ?? 1));
$ent = (string)($_GET['entidad'] ?? '');
$where = $ent !== '' ? 'WHERE entidad = ?' : '';
$st = db()->prepare("SELECT * FROM historial $where ORDER BY fecha DESC, id DESC LIMIT 51 OFFSET " . (($pag - 1) * 50));
$st->execute($ent !== '' ? [$ent] : []);
$rows = $st->fetchAll();
$mas = count($rows) > 50; $rows = array_slice($rows, 0, 50);
cabecera('Historial', $u, 'historial');
?>
<h1>Historial de cambios</h1>
<p class="lead">Cada cambio guarda fecha, responsable, motivo y los datos antes y después. No se puede editar.</p>
<form class="filters" method="get"><select name="entidad" aria-label="Tipo"><option value="">Todo</option><?php foreach (['producto' => 'Productos', 'tienda' => 'Tiendas', 'precio' => 'Precios', 'usuario' => 'Usuarios', 'sistema' => 'Sistema'] as $k => $t) echo '<option value="' . $k . '"' . ($ent === $k ? ' selected' : '') . '>' . $t . '</option>'; ?></select><button class="u-btn u-btn--line">Filtrar</button></form>
<table class="tbl">
  <thead><tr><th>Fecha</th><th>Quién</th><th>Qué</th><th>Motivo</th><th>Detalle</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?><tr>
    <td><?= h(substr($r['fecha'], 0, 16)) ?></td><td><?= h($r['usuario_nombre']) ?></td><td><?= h($r['accion'] . ' · ' . $r['entidad'] . ' ' . $r['entidad_id']) ?></td><td><?= h($r['motivo']) ?></td>
    <td><?php if ($r['antes'] || $r['despues']): ?><details><summary>Ver</summary><?php if ($r['antes']): ?><p class="small">Antes</p><pre><?= h($r['antes']) ?></pre><?php endif; ?><?php if ($r['despues']): ?><p class="small">Después</p><pre><?= h($r['despues']) ?></pre><?php endif; ?></details><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody>
</table>
<p class="btns"><?php if ($pag > 1): ?><a href="?p=<?= $pag - 1 ?>&entidad=<?= urlencode($ent) ?>">← Más recientes</a><?php endif; ?> <?php if ($mas): ?><a href="?p=<?= $pag + 1 ?>&entidad=<?= urlencode($ent) ?>">Más antiguos →</a><?php endif; ?></p>
<?php pie();
