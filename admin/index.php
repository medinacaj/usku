<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$n = function (string $sql) use ($pdo) { return (int)$pdo->query($sql)->fetchColumn(); };
$c = [
    'productos' => $n('SELECT COUNT(*) FROM productos WHERE activo = 1'),
    'sin_ean' => $n('SELECT COUNT(*) FROM productos WHERE activo = 1 AND ean IS NULL'),
    'candidatos' => $n("SELECT COUNT(*) FROM productos WHERE activo = 1 AND estado_ean = 'candidato'"),
    'sin_verificar' => $n("SELECT COUNT(*) FROM productos WHERE activo = 1 AND estado_ean = 'sin_verificar'"),
    'tiendas' => $n('SELECT COUNT(*) FROM ofertas'),
    'confirmadas' => $n("SELECT COUNT(*) FROM ofertas WHERE identidad = 'mismo_ean'"),
    'por_revisar' => $n("SELECT COUNT(*) FROM ofertas WHERE identidad = 'pendiente'"),
    'precios' => $n('SELECT COUNT(*) FROM precios'),
    'precios_7d' => $n('SELECT COUNT(*) FROM precios WHERE capturado >= NOW() - INTERVAL 7 DAY'),
];
$ult = $pdo->query('SELECT * FROM historial ORDER BY fecha DESC, id DESC LIMIT 6')->fetchAll();
cabecera('Inicio', $u, 'index');
?>
<h1>Hola, <?= h(explode(' ', $u['nombre'])[0]) ?></h1>
<p class="lead">Desde aquí mantienes el catálogo que ve el sitio: productos, tiendas que los venden y precios verificados. Cada cambio queda en el historial con su motivo.</p>

<div class="stats">
  <a href="productos.php" class="stat"><b><?= number_format($c['productos'], 0, ',', '.') ?></b><span>presentaciones activas</span></a>
  <a href="importar.php" class="stat"><b><?= number_format($c['sin_verificar'], 0, ',', '.') ?></b><span>de carga masiva, sin verificar</span></a>
  <a href="productos.php?filtro=sin_ean" class="stat"><b><?= $c['sin_ean'] ?></b><span>sin código de barras</span></a>
  <a href="productos.php?filtro=candidato" class="stat"><b><?= $c['candidatos'] ?></b><span>con EAN por confirmar</span></a>
  <a href="tiendas.php" class="stat"><b><?= $c['confirmadas'] ?> / <?= $c['tiendas'] ?></b><span>tiendas con identidad confirmada</span></a>
  <a href="precios.php" class="stat"><b><?= $c['precios_7d'] ?></b><span>precios cargados en 7 días (<?= $c['precios'] ?> en total)</span></a>
</div>

<h2>Qué hacer ahora</h2>
<ol class="todo">
<?php if ($c['por_revisar']): ?>  <li><b>Revisa <?= $c['por_revisar'] ?> publicaciones.</b> USKU no pudo confirmar solo a qué producto corresponden. <a href="publicaciones.php#revision">Revisar →</a></li>
<?php endif; ?><?php if (!$c['sin_verificar']): ?>  <li><b>Amplía el catálogo.</b> Tienes miles de productos reales listos para cargar con un botón. <a href="importar.php">Ir a Carga masiva →</a></li>
<?php endif; ?>  <li><b>Confirma los EAN candidatos.</b> Mira la etiqueta física o la ficha vigente del fabricante y cambia el estado a «Documentado». <a href="productos.php?filtro=candidato">Ver candidatos →</a></li>
  <li><b>Carga precios verificados</b> de las tiendas con el mismo EAN, con fecha, comuna y enlace. <a href="precios.php">Cargar precios →</a></li>
  <li><b>Agrega tiendas</b> cuando encuentres una ficha que declare el mismo código. <a href="tienda.php">Nueva tienda →</a></li>
</ol>

<h2>Para qué sirve cada módulo</h2>
<div class="g-galeria"><?php foreach (GUIAS as $k): ?><div data-guia="<?= $k === 'tiendas' ? 'tiendasadmin' : $k ?>" data-modulo data-nivel="h3"></div><?php endforeach; ?></div>

<h2>Últimos cambios</h2>
<table class="tbl">
  <thead><tr><th>Fecha</th><th>Quién</th><th>Qué</th><th>Motivo</th></tr></thead>
  <tbody><?php foreach ($ult as $r): ?><tr><td><?= h(substr($r['fecha'], 0, 16)) ?></td><td><?= h($r['usuario_nombre']) ?></td><td><?= h($r['accion'] . ' · ' . $r['entidad'] . ' ' . $r['entidad_id']) ?></td><td><?= h($r['motivo']) ?></td></tr><?php endforeach; ?></tbody>
</table>
<p><a href="historial.php">Ver todo el historial →</a> · <a href="respaldo.php">Descargar respaldo (JSON)</a></p>
<?php pie();
