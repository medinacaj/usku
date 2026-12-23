<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
$datos = datos_publicos();
$corte = $datos['corte'];
$json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="es-CL">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>USKU · Compra en línea el producto correcto</title>
  <meta name="description" content="Pega el enlace o escribe el nombre de lo que vas a comprar. USKU confirma qué producto es y en qué otras tiendas está exactamente el mismo.">
  <meta name="robots" content="noindex,nofollow">
  <meta name="usku-api" content="api/v1/productos.php">
  <meta name="theme-color" content="#F7F6F1">
  <link rel="icon" href="assets/marca/USKU-Icono.svg" type="image/svg+xml">
  <link rel="icon" href="assets/marca/USKU-Icono-32.png" sizes="32x32">
  <link rel="apple-touch-icon" href="assets/marca/USKU-Icono-180.png">
  <link rel="stylesheet" href="assets/ui/usku.css">
  <link rel="stylesheet" href="assets/css/app.css?v=11">
  <link rel="stylesheet" href="assets/css/guias.css?v=10">
</head>
<body class="usku">
  <a class="skip" href="#main">Saltar al contenido</a>
  <div class="shell">
    <header class="site-header">
      <a href="#/" class="brand" aria-label="USKU, inicio"><img class="u-sign" src="assets/marca/USKU-Logo.svg" alt="USKU"></a>
      <nav class="u-nav site-nav" aria-label="Principal">
        <a href="#/" data-nav="buscar">Buscar</a>
        <a href="#/catalogo" data-nav="catalogo">Catálogo</a>
        <a href="#/empresas" data-nav="empresas">Empresas</a>
        <a href="#/desarrolladores" data-nav="desarrolladores">Desarrolladores</a>
        <a href="#/como-funciona" data-nav="como">Cómo funciona</a>
      </nav>
      <div class="locale"><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18"/></svg><b>Chile</b> / <b>ES</b></div>
      <a class="u-icon scan-top" href="#/?escanear=1" aria-label="Escanear código de barras"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M1 7V3H6 M18 3H23V7 M23 17V21H18 M6 21H1V17 M6 7V17 M10 7V17 M13 7V17 M18 7V17"/></svg></a>
    </header>

    <main id="main" tabindex="-1"></main>

    <footer class="site-footer">
      <p class="u-label">Piloto Chile · datos actualizados al <?= h($corte) ?> · precios solo con fecha y fuente</p>
      <p>USKU es una plataforma independiente. Las marcas y nombres comerciales pertenecen a sus titulares. Su mención identifica fuentes y productos. Cualquier patrocinio o relación comercial se indicará expresamente.</p>
<?php if ($datos['abierto']): ?>
      <p>Parte del catálogo proviene de <a href="https://world.openfoodfacts.org" target="_blank" rel="noopener">Open Food Facts</a> y sus proyectos hermanos, disponible bajo la <a href="https://opendatacommons.org/licenses/odbl/1-0/" target="_blank" rel="noopener">Open Database License</a>. Son datos colaborativos, sin verificar por USKU.</p>
<?php endif; ?>
    </footer>
  </div>

  <script>window.USKU_DATA = <?= $json ?>;</script>
  <script src="assets/js/engine.js?v=6"></script>
  <script src="assets/js/scanner.js?v=6"></script>
  <script src="assets/js/guias.js?v=11"></script>
  <script src="assets/js/verificar.js?v=11"></script>
  <script src="assets/js/app.js?v=11"></script>
</body>
</html>
