<?php
/* USKU · API para agentes: ¿qué producto es este?
   POST JSON {query_title, query_url, gtin, brand, merchant_hint}. También GET con los mismos nombres. Solo lectura: no guarda la consulta.
   Antes de comprar: con expected_id (ID de variante o código USKU) o expected_gtin, «expected.same_product» responde si la publicación
   es ese producto: true, false o null (no se puede afirmar). certainty: CONFIRMED | CONSISTENT | MISSING_DATA | DIFFERENT | UNKNOWN | UNREADABLE. */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/inc/bootstrap.php';
$metodo = api_inicio(['GET', 'POST']);
$in = $_GET;
if ($metodo === 'POST') {
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
    if (!is_array($in)) api_salir(400, ['success' => false, 'error' => 'El cuerpo debe ser JSON, por ejemplo {"query_title": "Leche Colun descremada 1 L"}.']);
}
$g = function (string $k, int $max) use ($in): string { return isset($in[$k]) && is_scalar($in[$k]) ? trim(mb_substr((string)$in[$k], 0, $max)) : ''; };
$titulo = $g('query_title', 300); $url = $g('query_url', 500); $gtin = (string)preg_replace('/[\s-]/', '', $g('gtin', 30));
// Un agente puede mandar el enlace o el código en el mismo campo de texto (el enlace lo separa inc/publicacion.php)
if ($gtin === '' && preg_match('/^\d{8,14}$/', $titulo)) { $gtin = $titulo; $titulo = ''; }
if ($titulo === '' && $url === '' && $gtin === '') api_salir(400, ['success' => false, 'error' => 'Indica query_title, query_url o gtin.']);
if ($gtin !== '' && !ean_valido($gtin)) api_salir(422, ['success' => false, 'error' => 'El código no supera el dígito de control. No se corrige automáticamente.']);

$pdo = db();
$consulta = ['titulo' => $titulo, 'marca' => $g('brand', 80), 'ean' => $gtin, 'url' => $url];
$esperado = null; $pedido = $g('expected_id', 40); $codigo = (string)preg_replace('/\D/', '', $g('expected_gtin', 30));
if ($pedido !== '' || $codigo !== '') {
    if ($pedido === '') $pedido = (string)id_por_ean_en($pdo, $codigo);
    $st = $pdo->prepare('SELECT * FROM productos WHERE activo = 1 AND (id = ? OR variante_id = ?) LIMIT 1'); $st->execute([$pedido, $pedido]);
    if (!($esperado = $st->fetch())) api_salir(404, ['success' => false, 'error' => 'No existe el producto indicado en expected_id o expected_gtin.']);
}
$i = identificar_publicacion($pdo, $consulta); $pub = $i['publicacion'];
$r = $i['resolucion'] ?? ['nivel' => 'ninguno', 'producto' => null, 'canonico_id' => null, 'confianza' => 0.0, 'metodo' => null, 'candidatos' => []];
// Algo contradice a la tienda o al código: un agente no debe comprar sobre esa base
if ($r['nivel'] === 'variante' && $i['certeza'] === 'falta_dato') $r = ['nivel' => 'dudoso', 'canonico_id' => null, 'confianza' => CONFIANZA['tope_parecido'], 'candidatos' => [['producto' => $r['producto'], 'puntaje' => CONFIANZA['tope_parecido'], 'diferencias' => que_choca($i['evidencia']), 'faltan' => $i['faltan']]]] + $r;
$prueba = function (array $e): array { return array_map(function ($x) { return ['attribute' => $x['atributo'], 'status' => ['igual' => 'same', 'distinto' => 'different', 'falta' => 'missing', 'otra_forma' => 'written_differently'][$x['estado']], 'listing' => $x['publicacion'], 'catalog' => $x['ficha']]; }, $e); };
$espera = null;
if ($esperado) {
    $c = comprobar_publicacion($pdo, $consulta, $esperado);
    $espera = ['same_product' => $c['mismo'], 'certainty' => CERTEZAS[$c['certeza']], 'reason' => $c['motivo'], 'missing' => $c['faltan'], 'evidence' => $prueba($c['evidencia']), 'product' => variante_api($esperado), 'actual_product' => $c['otro'] ? variante_api($c['otro']) : null];
}
$pista = normalizar($g('merchant_hint', 120));
$canon = $r['canonico_id'] ? canonico_api($pdo, $r['canonico_id']) : null;
$variante = $r['nivel'] === 'variante' ? $r['producto'] : null;
$ofertas = $canon ? ofertas_canonicas($pdo, $canon['canonical_id'], $variante['variante_id'] ?? null) : [];
$mejor = $variante ? mejor_oferta($ofertas) : null;
$decision = ['variante' => 'MATCH', 'familia' => 'VARIANT_REQUIRED', 'dudoso' => 'AMBIGUOUS', 'ninguno' => 'NOT_FOUND'][$r['nivel']];
api_salir(200, [
    'success' => $canon !== null,
    'decision' => $decision,
    'canonical_product' => $canon,
    'variant' => $variante ? variante_api($variante) : null,
    'confidence_score' => $r['confianza'],
    'match_method' => $r['metodo'],
    'certainty' => CERTEZAS[$i['certeza']],
    'reason' => $i['motivo'],
    'missing' => $i['faltan'],
    'evidence' => $prueba($i['evidencia']),
    // Lo que se alcanzó a leer del enlace o del texto: USKU no visita la página
    'listing' => ['merchant' => $pub['tienda'], 'url' => $pub['url'], 'title' => $pub['titulo'] ?: null, 'gtin' => $pub['ean'] ?: null, 'gtin_source' => ['indicado' => 'request', 'tienda' => 'merchant', 'enlace' => 'link'][$pub['origen_ean'] ?? ''] ?? null, 'known' => $pub['conocida'] !== null],
    'expected' => $espera,
    'total_merchants_found' => count(array_unique(array_column($ofertas, 'merchant'))),
    // Entre tamaños o colores distintos el más barato no es la mejor oferta: por eso exige una variante
    'best_deal' => $mejor ? ['merchant_name' => $mejor['merchant'], 'price' => $mejor['price'], 'currency' => $mejor['currency'], 'captured_at' => $mejor['captured_at'], 'product_url' => $mejor['url']] : null,
    'merchant_hint_offer' => $pista === '' ? null : (array_values(array_filter($ofertas, function ($o) use ($pista) { return normalizar($o['merchant']) === $pista; }))[0] ?? null),
    'candidates' => $variante ? [] : array_map(function ($c) {
        return ['canonical_id' => $c['producto']['canonico_id'], 'score' => $c['puntaje'], 'differences' => $c['diferencias'], 'missing' => $c['faltan']] + variante_api($c['producto']);
    }, $r['candidatos']),
]);
