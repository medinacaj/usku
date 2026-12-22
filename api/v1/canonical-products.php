<?php
/* USKU · API para agentes: ofertas de un producto canónico.
   GET canonical-products/{canonical_id}/offers[?variant_id=…]  (o canonical-products.php?id=…) */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/inc/bootstrap.php';
api_inicio(['GET']);
$g = function (string $k): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? strtolower(trim($_GET[$k])) : ''; };
$uuid = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/';
if (!preg_match($uuid, $g('id')) || ($g('variant_id') !== '' && !preg_match($uuid, $g('variant_id')))) api_salir(400, ['error' => 'El identificador no tiene el formato correcto.']);
$pdo = db();
$c = canonico_api($pdo, $g('id'));
$st = $pdo->prepare('SELECT * FROM productos WHERE canonico_id = ? AND activo = 1 ORDER BY contenido, id'); $st->execute([$g('id')]);
$vs = $st->fetchAll();
if (!$c || !$vs) api_salir(404, ['error' => 'No existe ese producto canónico.']);
$v = $g('variant_id') !== '' ? $g('variant_id') : (count($vs) === 1 ? $vs[0]['variante_id'] : null);
if ($v && !in_array($v, array_column($vs, 'variante_id'), true)) api_salir(404, ['error' => 'Esa variante no pertenece a este producto canónico.']);
$ofertas = ofertas_canonicas($pdo, $g('id'), $v);
$mejor = $v ? mejor_oferta($ofertas) : null;
api_salir(200, [
    'canonical_id' => $g('id'), 'canonical_product' => $c, 'variant_id' => $v,
    // Con varias variantes hay que elegir una antes de comparar precios
    'comparable' => $v !== null,
    'variants' => array_map('variante_api', $vs),
    'best_deal' => $mejor ? ['merchant_name' => $mejor['merchant'], 'price' => $mejor['price'], 'currency' => $mejor['currency'], 'captured_at' => $mejor['captured_at'], 'product_url' => $mejor['url']] : null,
    'offers' => $ofertas,
]);
