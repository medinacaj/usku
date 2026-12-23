<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/bootstrap.php';

const GUIAS = ['productos', 'importar', 'ofertas', 'publicaciones', 'tiendas', 'precios', 'historial'];

function cabecera(string $titulo, ?array $u, string $activo = ''): void {
    $menu = ['index' => 'Inicio', 'productos' => 'Productos', 'importar' => 'Carga masiva', 'ofertas' => 'Ofertas', 'publicaciones' => 'Publicaciones', 'tiendas' => 'Tiendas', 'precios' => 'Precios', 'historial' => 'Historial', 'cuenta' => 'Cuenta'];
    $a = tomar_aviso();
    ?><!doctype html>
<html lang="es-CL"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($titulo) ?> · Panel USKU</title><link rel="icon" href="../assets/marca/USKU-Icono.svg">
<link rel="stylesheet" href="../assets/ui/usku.css"><link rel="stylesheet" href="../assets/css/admin.css?v=9"><link rel="stylesheet" href="../assets/css/guias.css?v=9"></head>
<body class="usku"><div class="wrap">
<header class="top">
  <a href="index.php" class="brand"><img class="u-sign" src="../assets/marca/USKU-Logo.svg" alt="USKU"><span class="u-label">Panel</span></a>
  <?php if ($u): ?>
  <nav class="u-nav" aria-label="Panel"><?php foreach ($menu as $k => $t): ?><a href="<?= $k ?>.php"<?= $k === $activo ? ' aria-current="page"' : '' ?>><?= h($t) ?></a><?php endforeach; ?></nav>
  <div class="who"><span><?= h($u['nombre']) ?></span> · <a href="../" target="_blank" rel="noopener">Ver sitio ↗</a> · <form method="post" action="logout.php" class="inline"><?= csrf_campo() ?><button class="linkbtn">Salir</button></form></div>
  <?php endif; ?>
</header>
<main>
<?php if ($a): ?><div class="<?= $a[0] === 'ok' ? 'flash' : 'alert' ?>" role="status"><?= h($a[1]) ?></div><?php endif;
    // Guía animada: solo en la portada de cada módulo, no al editar una ficha ni tras enviar un formulario
    if ($u && in_array($activo, GUIAS, true) && basename($_SERVER['SCRIPT_NAME'] ?? '', '.php') === $activo && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') echo '<div data-guia="' . ($activo === 'tiendas' ? 'tiendasadmin' : $activo) . '" data-plegable></div>';
}

function pie(): void {
    echo '</main></div><script src="../assets/js/guias.js?v=10"></script><script>USKUGuias.montar();</script></body></html>';
}

function campo_motivo(string $ph = 'Ej.: confirmé el EAN con la etiqueta física'): string {
    return '<label class="motivo">Motivo del cambio <span class="muted">(queda en el historial)</span><input name="motivo" required maxlength="500" placeholder="' . h($ph) . '"></label>';
}
