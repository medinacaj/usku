<?php
/* USKU · certeza de una publicación en internet: ¿es exactamente el producto que se busca?
   Lee lo que la persona o el agente ya tiene (enlace, título o código). No visita la tienda: solo interpreta la dirección. */
declare(strict_types=1);

/* confirmada: lo respalda un código de barras o una persona · coincide: calza todo lo que dice, sin código ·
   falta_dato: puede ser, pero no alcanza · distinto: algo lo contradice · sin_ficha: no está en el catálogo · ilegible: el enlace no dice qué producto es */
const CERTEZAS = ['confirmada' => 'CONFIRMED', 'coincide' => 'CONSISTENT', 'falta_dato' => 'MISSING_DATA', 'distinto' => 'DIFFERENT', 'sin_ficha' => 'UNKNOWN', 'ilegible' => 'UNREADABLE'];
const TIENDAS_CONOCIDAS = ['lider.cl' => 'Lider', 'tottus.cl' => 'Tottus', 'falabella.com' => 'Falabella', 'mercadolibre.cl' => 'Mercado Libre', 'paris.cl' => 'Paris', 'ripley.cl' => 'Ripley', 'cruzverde.cl' => 'Cruz Verde',
    'salcobrand.cl' => 'Salcobrand', 'farmaciasahumada.cl' => 'Farmacias Ahumada', 'acuenta.cl' => 'aCuenta', 'alvi.cl' => 'Alvi', 'eltit.cl' => 'Eltit', 'amazon.com' => 'Amazon', 'jumbo.cl' => 'Jumbo', 'santaisabel.cl' => 'Santa Isabel', 'unimarc.cl' => 'Unimarc'];

/* Texto pegado → enlace y lo que se alcanza a leer en él. null si no trae ningún enlace */
function leer_enlace(string $texto): ?array {
    $texto = trim($texto);
    if (!preg_match('#https?://[^\s<>"\']+#iu', $texto, $m) && !preg_match('#(?<![\w@.])(?:[a-z0-9-]+\.)+(?:cl|com)/[^\s<>"\']*#iu', $texto, $m)) return null;
    $url = rtrim($m[0], '.,;)»'); $conEsquema = stripos($url, 'http') === 0 ? $url : 'https://' . $url;
    $host = strtolower((string)parse_url($conEsquema, PHP_URL_HOST)); $dominio = (string)preg_replace('/^www\./', '', $host);
    $r = ['url' => limpiar_url((string)preg_replace('/\?.*$/s', '', $conEsquema)), 'dominio' => $dominio, 'tienda' => $dominio, 'tipo' => 'producto', 'titulo' => '', 'ean' => '', 'partes' => [], 'texto' => trim((string)preg_replace('/^\s*(?:mira|te comparto|encontr[eé]|revisa)\b[^:]{0,40}:\s*/iu', '', str_replace($m[0], ' ', $texto)))];
    foreach (TIENDAS_CONOCIDAS as $d => $n) if ($dominio === $d || substr($dominio, -strlen($d) - 1) === ".$d") $r['tienda'] = $n;
    $ruta = rawurldecode((string)parse_url($conEsquema, PHP_URL_PATH));
    if (!mb_check_encoding($ruta, 'UTF-8')) $ruta = (string)preg_replace('/[^\x20-\x7e]/', '', $ruta);
    $partes = array_values(array_filter(explode('/', $ruta), 'strlen')); $r['partes'] = array_slice($partes, 0, 12);

    $producto = (bool)array_intersect(array_map('strtolower', $partes), ['p', 'ip', 'up', 'dp', 'sku', 'product', 'products', 'producto', 'productos', 'articulo']);
    $lista = strpos($dominio, 'listado.') === 0 || array_intersect(array_map('strtolower', array_slice($partes, 0, 3)), ['category', 'categoria', 'categorias', 'browse', 'v', 'lista', 'search', 'busca', 'buscar', 'collections', 'marca', 'ofertas']);
    if (!$partes || (!$producto && $lista)) { $r['tipo'] = 'lista'; return $r; }

    $mejor = 1;
    foreach ($partes as $s) {
        $t = titulo_de_direccion($s);
        $n = preg_match_all('/\p{L}{3,}/u', $t);
        if ($n >= $mejor && $n >= 2) { $mejor = $n; $r['titulo'] = $t; }
    }
    $r['ean'] = codigo_de_direccion($dominio, $partes, (string)parse_url($conEsquema, PHP_URL_QUERY));
    if ($r['titulo'] === '' && $r['ean'] === '') $r['tipo'] = 'ilegible';
    return $r;
}
/* «bebida-cola-1-5-l» → «bebida cola 1.5 l». La dirección pierde la coma: solo se repone cuando no puede ser una cantidad */
function titulo_de_direccion(string $s): string {
    $t = (string)preg_replace(['/\.(html?|aspx?|php)$/i', '/^MLC-?\d+-/i', '/_JM$/', '/[-_+]+/'], ['', '', '', ' '], $s);
    $t = (string)preg_replace('/\bc u\b/iu', ' ', $t);
    if (!preg_match('/\b(pack|un|x)\b/iu', $t)) $t = (string)preg_replace('/\b(\d) ((?!1\b)\d{1,2}) ?(?=(?:l|lt|lts|litros?|kg|kgs|kilos?)\b)/iu', '$1.$2 ', $t);
    return trim((string)preg_replace('/\s+/u', ' ', $t));
}
/* Algunas tiendas usan el código de barras como número de la ficha. Lider lo escribe sin su último dígito, que se calcula
   (comprobado el 2026-12-23: 00780292000741 es 7802920007410 y 00780223007001 es 7802230070012) */
function codigo_de_direccion(string $dominio, array $partes, string $consulta): string {
    parse_str($consulta, $q); $n = [];
    foreach (['ean', 'gtin', 'ean13'] as $k) if (isset($q[$k]) && is_string($q[$k])) $n[] = $q[$k];
    foreach ($partes as $s) {
        if (preg_match('/(^|\.)lider\.cl$/', $dominio) && preg_match('/^00(\d{12})$/', $s, $m)) $n[] = $m[1] . digito_control($m[1]);
        elseif (preg_match('/^\d{13}$/', $s)) $n[] = $s;
    }
    foreach ($n as $x) if (ean_valido($x) && strlen($x) >= 12) return $x;
    return '';
}
function digito_control(string $sin): string {
    $s = 0;
    foreach (array_reverse(str_split($sin)) as $i => $d) $s += (int)$d * ($i % 2 === 0 ? 3 : 1);
    return (string)((10 - $s % 10) % 10);
}
/* ¿USKU ya leyó esa publicación? La misma ficha puede tener varias direcciones: también se busca por el nombre que lleva dentro */
function oferta_por_enlace(PDO $pdo, array $enlace): ?array {
    $u = $enlace['url']; $sin = (string)preg_replace('#^https?://(www\.)?#i', '', $u); $v = [];
    foreach (['https://www.', 'https://', 'http://www.', 'http://'] as $e) array_push($v, $e . $sin, $e . $sin . '/');
    $campos = "SELECT o.id oferta_id, o.titulo oferta_titulo, o.marca oferta_marca, o.ean oferta_ean, o.identidad, o.tienda, p.* FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id JOIN productos p ON p.id = op.producto_id AND p.activo = 1";
    $st = $pdo->prepare("$campos WHERE o.identidad IN ('mismo_ean', 'revisada', 'automatica') AND o.url IN (" . signos($v) . ') ORDER BY o.id LIMIT 1'); $st->execute($v);
    if ($x = $st->fetch()) return $x;
    $sku = array_map(function ($s) { return substr(sha1($s), 0, 12); }, array_values(array_filter($enlace['partes'], function ($s) { return strlen($s) > 3; })));
    if (!$sku) return null;
    $st = $pdo->prepare("$campos JOIN comercios c ON c.id = o.comercio_id WHERE c.dominio = ? AND o.sku_comercio IN (" . signos($sku) . ") AND o.identidad IN ('mismo_ean', 'revisada', 'automatica') ORDER BY o.id LIMIT 1");
    $st->execute(array_merge([$enlace['dominio']], $sku));
    return $st->fetch() ?: null;
}

/* ---------- Evidencia ---------- */
/* Dato por dato: qué dice la publicación, qué dice la ficha y si calzan.
   estado: igual | distinto | falta | otra_forma (mismo código de barras, escrito de otra manera) */
function evidencia(string $titulo, array $p, string $marca = '', string $ean = ''): array {
    $e = extraer($titulo); $f = perfil_producto($p); $c = comparar($e, $p, $marca); $out = [];
    $mismoCodigo = $ean !== '' && $p['ean'] && in_array($p['ean'], variantes_ean($ean), true);
    $poner = function (string $a, string $estado, $x, $y, ?string $detalle = null) use (&$out): void { $out[] = ['atributo' => $a, 'estado' => $estado, 'publicacion' => $x === null || $x === '' ? null : (string)$x, 'ficha' => $y === null || $y === '' ? null : (string)$y] + ($detalle ? ['detalle' => $detalle] : []); };
    $poner('Código de barras', $ean === '' || !$p['ean'] ? 'falta' : ($mismoCodigo ? 'igual' : 'distinto'), $ean, $p['ean']);
    if ($titulo === '') return $out;
    $poner('Marca', $c['marca'] === true ? 'igual' : ($c['marca'] === null ? 'falta' : ($mismoCodigo ? 'otra_forma' : 'distinto')), $marca !== '' ? $marca : ($c['marca'] ? $p['marca'] : null), $p['marca']);
    $nombre = $c['mismo_nombre'] ? 'igual' : ($mismoCodigo ? 'otra_forma' : ($c['excluyen'] ? 'distinto' : 'falta'));
    $poner($f['modelo'] !== '' ? 'Modelo' : 'Nombre', $nombre, $titulo, $f['modelo'] !== '' ? $p['modelo'] : nombre_sin_marca($p),
        $nombre === 'distinto' ? 'la publicación dice ' . implode(', ', array_column($c['excluyen'], 0)) . ' y la ficha ' . implode(', ', array_column($c['excluyen'], 1)) : null);
    $med = function (?array $m): ?string { return $m ? medida_producto(['contenido' => $m[0], 'unidad' => $m[1]]) : null; };
    $choca = function (string $k) use ($c): bool { return (bool)preg_grep('/^' . $k . '/u', $c['diferencias']); };
    $falta = function (string $k) use ($c): bool { return in_array($k, $c['faltan'], true); };
    $estado = function (string $k) use ($choca, $falta): string { return $choca($k) ? 'distinto' : ($falta($k) ? 'falta' : 'igual'); };
    if ($e['medida'] || $f['medida']) $poner('Contenido', $estado('contenido'), $med($e['medida']), $med($f['medida']));
    $unidades = $c['unidades'];
    if (($unidades ?? 1) > 1 || $f['unidades'] > 1) $poner('Unidades', $estado('unidades'), $unidades ?? 1, $f['unidades']);
    foreach (['color' => 'Color', 'capacidad' => 'Capacidad'] as $k => $n) if ($e[$k] !== null || $f[$k] !== null) $poner($n, $estado($k), $e[$k], $f[$k]);
    if ($e['gama'] || $f['gama']) $poner('Versión', $estado('versión'), implode(' ', $e['gama']), implode(' ', $f['gama']));
    if ($e['otro'] || $f['otro']) $poner('Tipo de artículo', $estado('tipo de artículo'), implode(' ', $e['otro']), implode(' ', $f['otro']));
    if ($f['envase'] !== '') $poner('Envase', $estado('envase'), $estado('envase') === 'igual' ? $p['envase'] : null, $p['envase']);
    return $out;
}
function que_falta(array $evidencia): array {
    $r = [];
    foreach ($evidencia as $x) if ($x['estado'] === 'falta' && $x['publicacion'] === null) $r[] = mb_strtolower($x['atributo']);
    return $r;
}
function frase_falta(array $faltan): string {
    $otros = array_values(array_diff($faltan, ['código de barras']));
    if (!$otros) return 'Hace falta el código de barras para asegurarlo.';
    return 'La publicación no dice: ' . implode(', ', $otros) . '.' . (in_array('código de barras', $faltan, true) ? ' Con el código de barras basta para asegurarlo.' : '');
}
/* Lo que contradice de verdad: el nombre escrito distinto no cuenta cuando el código es el mismo */
function que_choca(array $evidencia): array {
    $r = [];
    foreach ($evidencia as $x) if ($x['estado'] === 'distinto') {
        $r[] = mb_strtolower($x['atributo']) . (isset($x['detalle']) ? ': ' . $x['detalle'] : ($x['publicacion'] !== null && $x['ficha'] !== null ? ': la publicación dice ' . $x['publicacion'] . ' y la ficha ' . $x['ficha'] : ''));
    }
    return $r;
}

/* ---------- Respuesta ---------- */
/* Entrada: titulo, url, marca, ean (todas opcionales; el título puede traer el enlace dentro) */
function leer_publicacion(PDO $pdo, array $x): array {
    $titulo = trim((string)($x['titulo'] ?? '')); $url = trim((string)($x['url'] ?? '')); $ean = (string)preg_replace('/\D/', '', (string)($x['ean'] ?? ''));
    $enlace = leer_enlace($url !== '' ? $url : $titulo);
    if ($enlace && $url === '') $titulo = preg_match_all('/\p{L}{3,}/u', $enlace['texto']) >= 2 ? $enlace['texto'] : '';
    $pub = ['titulo' => $titulo, 'marca' => trim((string)($x['marca'] ?? '')), 'ean' => $ean, 'origen_ean' => $ean !== '' ? 'indicado' : null, 'url' => $enlace['url'] ?? null, 'tienda' => $enlace['tienda'] ?? null, 'tipo' => $enlace['tipo'] ?? 'texto', 'conocida' => null];
    if (!$enlace) return $pub;
    if ($o = oferta_por_enlace($pdo, $enlace)) {
        $pub['conocida'] = $o; $pub['tipo'] = 'producto'; $pub['tienda'] = $o['tienda']; $pub['titulo'] = $o['oferta_titulo']; $pub['marca'] = (string)$o['oferta_marca'];
        if ($o['oferta_ean']) { $pub['ean'] = $o['oferta_ean']; $pub['origen_ean'] = 'tienda'; }
        return $pub;
    }
    if ($pub['ean'] === '' && $enlace['ean'] !== '') {
        // Un número cualquiera puede parecer un código: fuera del prefijo de Chile vale solo si ya existe en el catálogo
        if (strpos($enlace['ean'], '78') === 0 || id_por_ean_en($pdo, $enlace['ean'])) { $pub['ean'] = $enlace['ean']; $pub['origen_ean'] = 'enlace'; }
    }
    if ($pub['titulo'] === '') $pub['titulo'] = $enlace['titulo'];
    if ($pub['titulo'] !== '' || $pub['ean'] !== '') $pub['tipo'] = 'producto';
    elseif ($pub['tipo'] === 'producto') $pub['tipo'] = 'ilegible';
    return $pub;
}
function id_por_ean_en(PDO $pdo, string $ean): ?string {
    $v = variantes_ean($ean); $st = $pdo->prepare('SELECT id FROM productos WHERE activo = 1 AND ean IN (' . signos($v) . ') LIMIT 1'); $st->execute($v);
    return $st->fetchColumn() ?: null;
}
const BASE_CODIGO = ['indicado' => 'El código de barras es el de esta ficha.', 'tienda' => 'La tienda declara el mismo código de barras.', 'enlace' => 'El código de barras que viene en el enlace es el de esta ficha.'];

/* ¿Qué producto es esta publicación, y con qué certeza? */
function identificar_publicacion(PDO $pdo, array $x): array {
    $pub = leer_publicacion($pdo, $x);
    $r = ['certeza' => 'ilegible', 'motivo' => '', 'publicacion' => $pub, 'producto' => null, 'evidencia' => [], 'faltan' => [], 'resolucion' => null];
    if ($pub['tipo'] === 'lista') { $r['motivo'] = 'Ese enlace es de una lista o de la portada de la tienda. Abre el producto y copia su enlace.'; return $r; }
    if ($pub['titulo'] === '' && $pub['ean'] === '') { $r['motivo'] = $pub['url'] ? 'El enlace no dice qué producto es. Copia también el título de la publicación.' : 'Falta un título, un código o un enlace.'; return $r; }
    if ($o = $pub['conocida']) {
        $r['producto'] = $o; $r['resolucion'] = ['nivel' => 'variante', 'metodo' => 'KNOWN_URL', 'confianza' => $o['identidad'] === 'automatica' ? CONFIANZA['reglas'] : CONFIANZA['enlace'], 'candidatos' => [], 'producto' => $o, 'canonico_id' => $o['canonico_id']];
        return veredicto($r, $o['identidad'] !== 'automatica', ['mismo_ean' => BASE_CODIGO['tienda'], 'revisada' => 'Una persona revisó esta publicación y la confirmó.', 'automatica' => 'Coinciden marca, nombre y medida.'][$o['identidad']]);
    }
    $s = resolver($pdo, ['titulo' => $pub['titulo'], 'marca' => $pub['marca'], 'ean' => $pub['ean']]);
    $r['resolucion'] = $s; $r['motivo'] = $s['motivo'];
    if ($s['nivel'] === 'variante') { $r['producto'] = $s['producto']; return veredicto($r, $s['metodo'] === 'EXACT_GTIN', $s['metodo'] === 'EXACT_GTIN' ? BASE_CODIGO[$pub['origen_ean']] : $s['motivo']); }
    $primero = $s['candidatos'][0] ?? null;
    if ($s['conflicto']) { $r['certeza'] = 'falta_dato'; $r['evidencia'] = evidencia($pub['titulo'], $primero['producto'], $pub['marca'], $pub['ean']); $r['faltan'] = ['confirmar el código con la tienda']; return $r; }
    $posibles = array_values(array_filter($s['candidatos'], function ($c) { return !$c['diferencias'] && $c['puntaje'] >= (in_array('marca', $c['faltan'], true) ? 0.3 : 0.4); }));
    if ($s['nivel'] === 'familia' || $posibles) {
        $r['certeza'] = 'falta_dato';
        $r['faltan'] = $s['faltan'] ?: que_falta(evidencia($pub['titulo'], ($posibles[0] ?? $primero)['producto'], $pub['marca'], $pub['ean']));
        if ($s['nivel'] !== 'familia') $r['motivo'] = 'Hay productos que calzan en parte. ' . ($r['faltan'] ? frase_falta($r['faltan']) : 'El nombre no es igual.');
        // Ese producto existe, pero no en el tamaño o color que ofrece la publicación
        elseif (!$s['faltan']) { $r['certeza'] = 'sin_ficha'; $r['faltan'] = []; }
        return $r;
    }
    $r['certeza'] = 'sin_ficha';
    $r['motivo'] = $pub['ean'] !== '' ? 'El código ' . $pub['ean'] . ' no está en el catálogo.' : 'Todavía no está en nuestro catálogo, así que no podemos asegurar nada sobre esta publicación.';
    return $r;
}
function veredicto(array $r, bool $respaldado, string $base): array {
    $pub = $r['publicacion'];
    $r['evidencia'] = evidencia($pub['titulo'], $r['producto'], $pub['marca'], $pub['ean']); $r['motivo'] = $base;
    $choca = que_choca(array_filter($r['evidencia'], function ($x) { return !in_array($x['atributo'], ['Marca', 'Nombre', 'Modelo'], true); }));
    $r['certeza'] = $choca ? 'falta_dato' : ($respaldado ? 'confirmada' : 'coincide');
    if ($choca) { $r['motivo'] = 'Está asociada a este producto, pero algo no calza (' . implode('; ', $choca) . ').'; $r['faltan'] = ['confirmar el código con la tienda']; }
    return $r;
}
/* ¿Esta publicación es exactamente el producto $p? */
function comprobar_publicacion(PDO $pdo, array $x, array $p): array {
    $i = identificar_publicacion($pdo, $x); $pub = $i['publicacion'];
    $r = ['mismo' => null, 'certeza' => $i['certeza'], 'motivo' => $i['motivo'], 'faltan' => $i['faltan'], 'publicacion' => $pub, 'evidencia' => [], 'otro' => null];
    if ($i['certeza'] === 'ilegible') return $r;
    $r['evidencia'] = evidencia($pub['titulo'], $p, $pub['marca'], $pub['ean']);
    if ($i['producto']) {
        if ($i['producto']['id'] === $p['id']) { $r['mismo'] = $i['certeza'] === 'falta_dato' ? null : true; return $r; }
        // Mismo contenido en dos fichas, ninguna con código que las separe: no se puede afirmar que sean distintos
        $choca = que_choca($r['evidencia']);
        if ($choca || $i['certeza'] === 'confirmada') { $r['mismo'] = false; $r['certeza'] = 'distinto'; $r['otro'] = $i['producto']; $r['motivo'] = 'Es otro producto' . ($choca ? ' (' . implode('; ', $choca) . ').' : '.'); return $r; }
        $r['certeza'] = 'falta_dato'; $r['otro'] = $i['producto']; $r['motivo'] = 'Calza con otra ficha parecida. Hace falta el código de barras.'; $r['faltan'] = ['código de barras'];
        return $r;
    }
    if ($choca = que_choca($r['evidencia'])) { $r['mismo'] = false; $r['certeza'] = 'distinto'; $r['faltan'] = []; $r['motivo'] = 'No es el mismo (' . implode('; ', $choca) . ').'; return $r; }
    $r['certeza'] = 'falta_dato'; $r['faltan'] = que_falta($r['evidencia']);
    $r['motivo'] = $r['faltan'] ? frase_falta($r['faltan']) : 'El nombre no es igual al de la ficha.';
    return $r;
}
