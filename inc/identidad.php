<?php
/* USKU · motor de identidad: ID canónico, variantes, coincidencia de publicaciones y ofertas.
   Un «canónico» agrupa las variantes de un mismo producto (tamaño, color, envase). Un código de barras identifica una variante.
   Regla de fondo: en los archivos que sube una persona solo el código de barras confirma sin intervención.
   La lectura automática (inc/ofertas_auto.php) también une cuando marca, nombre y medida son iguales, y lo deja indicado. */
declare(strict_types=1);

const CONFIANZA = ['gtin' => 1.0, 'enlace' => 0.99, 'reglas' => 0.95, 'familia' => 0.80, 'tope_parecido' => 0.70];
const DIAS_VIGENCIA = 30; // un precio más antiguo se muestra, pero no compite como mejor oferta
const TANDA_PUBLICACIONES = 40;

/* ---------- Lectura de atributos ---------- */
const SINONIMOS = [
    'black' => 'negro', 'negra' => 'negro', 'white' => 'blanco', 'blanca' => 'blanco', 'blue' => 'azul', 'red' => 'rojo', 'roja' => 'rojo', 'green' => 'verde',
    'gray' => 'gris', 'grey' => 'gris', 'silver' => 'plateado', 'plata' => 'plateado', 'plateada' => 'plateado', 'gold' => 'dorado', 'dorada' => 'dorado', 'pink' => 'rosado', 'rosa' => 'rosado', 'rosada' => 'rosado',
    'purple' => 'morado', 'morada' => 'morado', 'yellow' => 'amarillo', 'amarilla' => 'amarillo',
    'auricular' => 'audifono', 'headphone' => 'audifono', 'smartphone' => 'celular', 'deslactosada' => 'sinlactosa', 'deslactosado' => 'sinlactosa', 'descrem' => 'descremada',
    'yoghurt' => 'yogurt', 'yogur' => 'yogurt', 'yoghourt' => 'yogurt', 'protein' => 'proteina', 'capuccino' => 'cappuccino', 'cappucino' => 'cappuccino',
    'descremado' => 'descremada', 'semidescremado' => 'semidescremada', 'refurbished' => 'reacondicionado', 'renewed' => 'reacondicionado', 'reacondicionada' => 'reacondicionado', 'usada' => 'usado',
];
const COLORES = ['negro', 'blanco', 'azul', 'rojo', 'verde', 'gris', 'plateado', 'dorado', 'rosado', 'morado', 'amarillo', 'beige', 'celeste', 'naranjo'];
// Palabras que cambian el producto aunque la marca y el modelo sean los mismos
const GAMAS = ['pro', 'max', 'plus', 'ultra', 'mini', 'lite', 'se', 'fe', 'air'];
const OTRO_ARTICULO = ['funda', 'carcasa', 'case', 'estuche', 'repuesto', 'cable', 'cargador', 'almohadilla', 'protector', 'lamina', 'correa', 'compatible', 'reacondicionado', 'usado', 'generico', 'replica'];
// Palabras excluyentes entre sí: si cada lado dice una distinta, son productos distintos
const EXCLUYENTES = [['entera', 'semidescremada', 'descremada'], ['blanco', 'integral'], ['molido', 'grano', 'instantaneo'], ['liquido', 'polvo'], ['dulce', 'salado']];
const RELLENO = ['de', 'del', 'la', 'las', 'el', 'los', 'con', 'y', 'en', 'un', 'una', 'al', 'a', 'para', 'por', 'pack', 'caja', 'botella', 'bolsa', 'lata', 'frasco', 'envase', 'unidad', 'und', 'uht', 'larga', 'vida', 'tapa', 'formato', 'nuevo', 'oferta', 'sabor', 'doypack', 'pouch', 'sobre'];

function compacto(string $t): string { return str_replace(' ', '', normalizar($t)); }

/* Título → palabras que lo distinguen + medida, unidades, capacidad, color, gama y tipo de artículo */
function extraer(string $texto): array {
    $t = ' ' . mb_strtolower($texto) . ' ';
    $r = ['medida' => null, 'medida_dudosa' => false, 'unidades' => null, 'capacidad' => null, 'color' => null, 'gama' => [], 'otro' => [], 'nucleo' => [], 'plano' => ''];
    $num = '(\d+(?:[.,]\d+)?)'; $uni = '(kilos?|kgs?|gramos?|grs?|g|ml|cc|cl|litros?|lts?|l)\b';
    // «9 a 13 kg» en pañales es una talla, no un contenido
    $t = (string)preg_replace('/(\d+)\s*(?:-|a|–)\s*(\d+)\s*kgs?\b/u', ' talla$1a$2 ', $t);
    $t = (string)preg_replace_callback('/\b(\d+)\s*(gb|tb)\b/u', function ($m) use (&$r) { $r['capacidad'] = $r['capacidad'] ?? $m[1] . $m[2]; return ' '; }, $t);
    $t = (string)preg_replace_callback('/\b(\d{1,3})\s*[x×]\s*(?=\d+(?:[.,]\d+)?\s*' . $uni . ')/u', function ($m) use (&$r) { $r['unidades'] = (int)$m[1]; return ' '; }, $t);
    $medidas = [];
    $t = (string)preg_replace_callback('/(?<![\w.,])' . $num . '\s*' . $uni . '/u', function ($m) use (&$medidas) {
        $u = $m[2]; $chica = in_array($u, ['ml', 'cc', 'g'], true) || strpos($u, 'gr') === 0;
        $n = (float)str_replace(',', '.', $chica ? (string)preg_replace('/[.,](?=\d{3}$)/', '', $m[1]) : $m[1]);
        if ($u[0] === 'k') $x = [$n * 1000, 'g']; elseif ($u[0] === 'g') $x = [$n, 'g']; elseif ($u === 'cl') $x = [$n * 10, 'ml']; else $x = [$u[0] === 'l' ? $n * 1000 : $n, 'ml'];
        $x[0] = (int)round($x[0]); $medidas[$x[0] . $x[1]] = $x;
        return ' ';
    }, $t);
    if (count($medidas) === 1) $r['medida'] = reset($medidas); else $r['medida_dudosa'] = count($medidas) > 1;
    $t = (string)preg_replace_callback('/\bpack\s*(?:de\s*)?(\d{1,3})\b|\bx\s*(\d{1,3})\b(?:\s*(?:unidades|unid|uds?|un|u)\b)?|\b(\d{1,3})\s*(?:unidades|unidad|unid|uds?|un|u)\b/u', function ($m) use (&$r) {
        $n = (int)end($m);
        if ($r['unidades'] !== null) return ' ';
        // Sin peso ni volumen, «48 un» es el contenido (pañales); con ellos, es un pack
        if (!empty($m[3]) && !$r['medida']) $r['medida'] = [$n, 'un']; else $r['unidades'] = $n;
        return ' ';
    }, $t);
    $t = normalizar($t);
    $r['plano'] = $t;
    $t = (string)preg_replace(['/\bsemi (?=descrem)/', '/\b(?:sin|s|0|libre de) (lactosa|azucar|gluten|sal|alcohol|parabeno)s?\b/', '/\bzero lacto\b/'], ['semi', 'sin$1', 'zerolacto'], $t);
    foreach (array_filter(explode(' ', $t), 'strlen') as $w) {
        if (strlen($w) > 4 && substr($w, -1) === 's' && !preg_match('/\d/', $w)) $w = substr($w, 0, -1);
        $w = SINONIMOS[$w] ?? $w;
        if (in_array($w, RELLENO, true)) continue;
        if (in_array($w, GAMAS, true)) $r['gama'][$w] = $w;
        if (in_array($w, OTRO_ARTICULO, true)) $r['otro'][$w] = $w;
        if ($r['color'] === null && in_array($w, COLORES, true)) $r['color'] = $w;
        $r['nucleo'][$w] = $w;
    }
    // Estos productos siempre vienen en pote: nombrarlo no los distingue
    if (array_intersect(['yogurt', 'jalea', 'flan', 'postre', 'compota', 'margarina'], $r['nucleo'])) unset($r['nucleo']['pote']);
    ksort($r['gama']); ksort($r['otro']); ksort($r['nucleo']);
    return $r;
}
/* Una marca puede venir como «Nestlé, Savory»: basta una de sus partes */
function partes_marca(string $marca): array {
    return array_values(array_filter(array_unique(array_merge([normalizar($marca)], array_map('normalizar', explode(',', $marca)))), 'strlen'));
}
function sin_marca(array $nucleo, string $marca): array {
    $palabras = [];
    foreach (partes_marca($marca) as $m) $palabras = array_merge($palabras, array_keys(extraer($m)['nucleo']));
    return array_diff_key($nucleo, array_flip(array_map('strval', $palabras)));
}
/* Lo mismo para una ficha del catálogo: manda el dato estructurado y el nombre completa lo que falte */
function perfil_producto(array $p): array {
    if (!empty($p['nombre'])) $base = $p['nombre'];
    elseif (es_leche($p)) $base = 'leche ' . $p['grasa'] . ($p['linea'] === 'natural' ? '' : ' ' . $p['linea']);
    else $base = $p['categoria'];
    $e = extraer(implode(' ', array_filter([$base, $p['modelo'] ?? '', $p['variedad'] ?? '', $p['sabor'] ?? '', $p['color'] ?? ''], 'strlen')));
    if (!empty($p['contenido'])) {
        $m = [(int)$p['contenido'], (string)$p['unidad']];
        // El nombre dice una medida y la ficha otra: no se puede dar por segura
        if ($e['medida'] && $e['medida'] !== $m) $e['medida_dudosa'] = true;
        $e['medida'] = $m;
    }
    if ((int)($p['unidades'] ?? 1) > 1 || $e['unidades'] === null) $e['unidades'] = (int)($p['unidades'] ?? 1);
    if ($e['medida'] === [1, 'un']) $e['medida'] = null; // «1 unidad» no distingue nada
    if (!empty($p['capacidad'])) $e['capacidad'] = compacto($p['capacidad']);
    if (!empty($p['color'])) { $c = compacto($p['color']); $e['color'] = SINONIMOS[$c] ?? $c; }
    $e['modelo'] = compacto((string)($p['modelo'] ?? ''));
    $e['envase'] = normalizar((string)($p['envase'] ?? ''));
    $e['nucleo'] = sin_marca($e['nucleo'], (string)$p['marca']);
    return $e;
}

/* ---------- ID canónico ---------- */
function uuid_nuevo(): string {
    $b = random_bytes(16); $b[6] = chr(ord($b[6]) & 0x0f | 0x40); $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}
/* El ID de variante sale del código USKU: si una carga se borra y se repite, el ID no cambia */
function uuid_variante(string $productoId): string {
    $b = substr(sha1('usku-variante:' . $productoId, true), 0, 16); $b[6] = chr(ord($b[6]) & 0x0f | 0x50); $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}
function clave_canonica(array $p): string {
    $e = perfil_producto($p); $marca = normalizar((string)$p['marca']);
    if ($e['modelo'] !== '') return sha1("$marca|modelo|" . $e['modelo'] . '|' . implode(' ', $e['gama']) . '|' . implode(' ', $e['otro']));
    $n = $e['nucleo']; unset($n[$e['color'] ?? '']);
    // Sin palabras propias («Colun · Colun») no hay cómo saber si dos fichas son lo mismo: cada una queda aparte
    return sha1("$marca|nombre|" . normalizar((string)$p['categoria']) . '|' . ($n ? implode(' ', $n) : 'id ' . $p['id']));
}
function nombre_canonico(array $p): string {
    if (!empty($p['nombre'])) $n = $p['nombre'];
    elseif (es_leche($p)) $n = 'Leche ' . $p['grasa'] . ($p['linea'] === 'natural' ? '' : ' ' . $p['linea']);
    else $n = trim($p['categoria'] . ' ' . ($p['variedad'] ?? ''));
    if (!empty($p['sabor'])) $n .= ' ' . $p['sabor'];
    if (!empty($p['modelo'])) $n .= apellido_producto(['color' => null, 'capacidad' => null] + $p);
    // El tamaño va en la variante, no en el nombre común
    $n = trim((string)preg_replace(['/(?<![\w.,])(\d{1,3}\s*[x×]\s*)?\d+(?:[.,]\d+)?\s*(?:kilos?|kgs?|gramos?|grs?|g|ml|cc|cl|litros?|lts?|l|gb|tb)\b\.?/iu', '/\s+/u'], ['', ' '], $n), " -,·\t") ?: $n;
    $marca = normalizar((string)$p['marca']);
    return mb_substr(strpos(' ' . normalizar($n) . ' ', " $marca ") !== false ? $n : $p['marca'] . ' ' . $n, 0, 255);
}
/* Asigna canónico y variante. Sin $ids completa todo lo pendiente; se puede repetir sin efectos. */
function asignar_canonicos(PDO $pdo, ?array $ids = null): void {
    do {
        if ($ids === null) $filas = $pdo->query('SELECT * FROM productos WHERE canonico_id IS NULL OR variante_id IS NULL ORDER BY id LIMIT 400')->fetchAll();
        else {
            $lote = array_splice($ids, 0, 400);
            if (!$lote) return;
            $st = $pdo->prepare('SELECT * FROM productos WHERE id IN (' . signos($lote) . ')'); $st->execute($lote); $filas = $st->fetchAll();
        }
        if (!$filas) { if ($ids === null) return; continue; }
        $claves = [];
        foreach ($filas as $p) $claves[$p['id']] = clave_canonica($p);
        $u = array_values(array_unique($claves));
        $st = $pdo->prepare('SELECT clave, id FROM canonicos WHERE clave IN (' . signos($u) . ')'); $st->execute($u);
        $hay = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $nuevos = []; $cambios = [];
        foreach ($filas as $p) {
            $k = $claves[$p['id']]; $cid = $hay[$k] ?? null;
            if ($cid === null && $p['canonico_id']) {
                // Se corrigió el nombre de la única variante: el canónico conserva su ID
                $st = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE canonico_id = ? AND id <> ?'); $st->execute([$p['canonico_id'], $p['id']]);
                if ((int)$st->fetchColumn() === 0) {
                    $pdo->prepare('UPDATE canonicos SET clave = ?, marca = ?, modelo = ?, nombre = ?, categoria = ?, actualizado = ? WHERE id = ?')->execute([$k, $p['marca'], $p['modelo'], nombre_canonico($p), $p['categoria'], ahora(), $p['canonico_id']]);
                    $cid = $p['canonico_id'];
                }
            }
            if ($cid === null) { $cid = uuid_nuevo(); array_push($nuevos, $cid, $k, $p['marca'], $p['modelo'], nombre_canonico($p), $p['categoria'], ahora(), ahora()); }
            $hay[$k] = $cid;
            if ($cid !== $p['canonico_id'] || !$p['variante_id']) $cambios[$p['id']] = $cid;
        }
        if ($nuevos) $pdo->prepare('INSERT INTO canonicos (id, clave, marca, modelo, nombre, categoria, creado, actualizado) VALUES ' . implode(',', array_fill(0, intdiv(count($nuevos), 8), '(?,?,?,?,?,?,?,?)')))->execute($nuevos);
        if ($cambios) {
            $a = []; $b = [];
            foreach ($cambios as $id => $cid) { array_push($a, (string)$id, $cid); array_push($b, (string)$id, uuid_variante((string)$id)); }
            $caso = 'CASE id' . str_repeat(' WHEN ? THEN ?', count($cambios)) . ' END';
            $pdo->prepare("UPDATE productos SET canonico_id = $caso, variante_id = $caso WHERE id IN (" . signos($cambios) . ')')->execute(array_merge($a, $b, array_map('strval', array_keys($cambios))));
        }
    } while (true);
}
function signos(array $a): string { return implode(',', array_fill(0, count($a), '?')); }

/* ---------- Comercios ---------- */
function comercio_id(PDO $pdo, string $nombre, string $url = '', string $grupo = ''): int {
    $nombre = mb_substr($nombre, 0, 120);
    $st = $pdo->prepare('SELECT id FROM comercios WHERE nombre = ?'); $st->execute([$nombre]);
    if ($id = $st->fetchColumn()) return (int)$id;
    $dom = (string)preg_replace('/^www\./', '', strtolower((string)parse_url($url, PHP_URL_HOST)));
    $pdo->prepare('INSERT INTO comercios (nombre, dominio, grupo, activo, creado) VALUES (?,?,?,1,?)')->execute([$nombre, mb_substr($dom, 0, 255), mb_substr($grupo ?: $nombre, 0, 120), ahora()]);
    return (int)$pdo->lastInsertId();
}
function completar_comercios(PDO $pdo): void {
    $up = $pdo->prepare('UPDATE ofertas SET comercio_id = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, tienda, url, grupo FROM ofertas WHERE comercio_id IS NULL')->fetchAll() as $o) $up->execute([comercio_id($pdo, $o['tienda'], $o['url'], $o['grupo']), $o['id']]);
}

/* ---------- Coincidencia ---------- */
/* Compara un título con una ficha. variante: exacta | incompleta | distinta. familia: mismo producto sin mirar tamaño ni color */
function comparar(array $e, array $p, string $marcaDada = ''): array {
    $f = perfil_producto($p); $dif = []; $falta = [];
    $plano = ' ' . $e['plano'] . ' '; $marca = null;
    if ($marcaDada !== '') $marca = (bool)array_intersect(partes_marca($marcaDada), partes_marca((string)$p['marca']));
    if (!$marca) foreach (partes_marca((string)$p['marca']) as $m) if (strpos($plano, " $m ") !== false) $marca = true;
    if ($marca === false) $dif[] = 'marca';
    if ($marca === null) $falta[] = 'marca';
    $nucleo = sin_marca($e['nucleo'], (string)$p['marca']);
    // «Oikos» en una tienda es la marca y en otra va en el nombre, bajo «Danone»: se quita de los dos lados
    if ($marcaDada !== '') { $nucleo = sin_marca($nucleo, $marcaDada); $f['nucleo'] = sin_marca($f['nucleo'], $marcaDada); }

    if ($e['gama'] !== $f['gama']) $dif[] = 'versión (' . (implode(' ', $e['gama']) ?: 'sin apellido') . ' / ' . (implode(' ', $f['gama']) ?: 'sin apellido') . ')';
    if ($e['otro'] !== $f['otro']) $dif[] = 'tipo de artículo (' . implode(' ', array_merge(array_diff($e['otro'], $f['otro']), array_diff($f['otro'], $e['otro']))) . ')';
    $excluyen = [];
    if ($f['modelo'] !== '') {
        // El modelo puede venir partido: «WH-1000XM5», «WH 1000 XM5»
        $w = explode(' ', $e['plano']); $esta = false;
        for ($i = 0; $i < count($w); $i++) for ($j = 1, $x = ''; $j <= 5 && $i + $j <= count($w); $j++) { $x .= $w[$i + $j - 1]; if ($x === $f['modelo']) $esta = true; }
        $mismoNombre = $esta;
        if (!$esta) $falta[] = 'modelo';
    } else {
        $a = $nucleo; $b = $f['nucleo'];
        foreach ([$e['color'], $f['color']] as $c) if ($c !== null) { unset($a[$c], $b[$c]); }
        unset($a[$f['envase']]);
        $mismoNombre = $a && $a == $b;
        if (!$mismoNombre) {
            $falta[] = 'que calce el nombre';
            // «entera» y «descremada» no son un dato que falta: son dos productos
            foreach (EXCLUYENTES as $grupo) { $x = array_intersect($grupo, $a); $y = array_intersect($grupo, $b); if ($x && $y && !array_intersect($x, $y)) $excluyen[] = [reset($x), reset($y)]; }
        }
    }
    $familia = $marca === true && $mismoNombre && !$dif;

    $medT = $e['medida']; $unT = $e['unidades'];
    if ($medT && $medT[1] === 'un' && $f['medida'] && $f['medida'][1] !== 'un') { $unT = $medT[0]; $medT = null; }
    if ($medT && $f['medida'] && $medT !== $f['medida']) $dif[] = 'contenido (' . $medT[0] . ' ' . $medT[1] . ' / ' . $f['medida'][0] . ' ' . $f['medida'][1] . ')';
    elseif ($e['medida_dudosa'] || $f['medida_dudosa'] || (bool)$medT !== (bool)$f['medida'] || (!$medT && $f['modelo'] === '')) $falta[] = 'contenido';
    if (($unT ?? 1) !== $f['unidades']) $dif[] = 'unidades (' . ($unT ?? 1) . ' / ' . $f['unidades'] . ')';
    foreach (['capacidad', 'color'] as $k) {
        if ($e[$k] !== null && $f[$k] !== null && $e[$k] !== $f[$k]) $dif[] = "$k ({$e[$k]} / {$f[$k]})";
        elseif ($e[$k] !== $f[$k]) $falta[] = $k;
    }
    if ($f['envase'] !== '') {
        $dice = array_filter(array_map('normalizar', ENVASES), function ($x) use ($plano) { return strpos($plano, " $x ") !== false; });
        if (strpos($plano, ' ' . $f['envase'] . ' ') === false) { if ($dice) $dif[] = 'envase'; else $falta[] = 'envase'; }
    }
    $u = count($nucleo + $f['nucleo']);
    $parecido = $u ? count(array_intersect_key($nucleo, $f['nucleo'])) / $u : 1.0; // la ficha y el título solo traen la marca
    if (!$marca) $parecido *= 0.5;
    return ['familia' => $familia, 'variante' => $dif ? 'distinta' : ($familia && !$falta ? 'exacta' : 'incompleta'), 'parecido' => $parecido, 'diferencias' => $dif, 'faltan' => $falta,
        'marca' => $marca, 'mismo_nombre' => $mismoNombre, 'excluyen' => $excluyen, 'unidades' => $unT];
}
function candidatos_texto(PDO $pdo, string $texto): array {
    $n = normalizar(normalizar_medidas($texto));
    $t = array_slice(array_unique(array_filter(explode(' ', $n), function ($w) { return strlen($w) >= 3; })), 0, 20);
    if (!$t) return [];
    $st = $pdo->prepare('SELECT p.*, MATCH(busqueda) AGAINST (?) AS punt FROM productos p WHERE activo = 1 AND MATCH(busqueda) AGAINST (?) ORDER BY punt DESC, id LIMIT 80');
    $x = implode(' ', $t); $st->execute([$x, $x]);
    return $st->fetchAll();
}
function limpiar_url(string $u): string { return rtrim((string)preg_replace('/#.*$/', '', trim($u)), '/'); }

/* Resuelve una publicación o una consulta. Entrada: titulo, marca, ean (todas opcionales). Los enlaces se leen antes, en inc/publicacion.php.
   nivel: variante (se sabe cuál es) | familia (se sabe el producto, falta tamaño/color) | dudoso | ninguno */
function resolver(PDO $pdo, array $x): array {
    $r = ['nivel' => 'ninguno', 'producto' => null, 'canonico_id' => null, 'confianza' => 0.0, 'metodo' => null, 'motivo' => '', 'faltan' => [], 'candidatos' => [], 'conflicto' => false];
    $titulo = trim((string)($x['titulo'] ?? '')); $marca = trim((string)($x['marca'] ?? '')); $ean = (string)preg_replace('/\D/', '', (string)($x['ean'] ?? ''));
    if (strlen($ean) === 14 && $ean[0] === '0') $ean = substr($ean, 1);
    $e = $titulo !== '' ? extraer($titulo) : null;

    // Nivel 1: código de barras
    if ($ean !== '' && ean_valido($ean)) {
        $v = variantes_ean($ean);
        $st = $pdo->prepare('SELECT * FROM productos WHERE activo = 1 AND ean IN (' . signos($v) . ') LIMIT 1'); $st->execute($v);
        if ($p = $st->fetch()) {
            // Tiendas que copian el código de la unidad en la ficha del pack: el código no alcanza si el título dice otra cosa
            $c = $e ? comparar($e, $p) : ['diferencias' => []];
            $choca = array_values(preg_grep('/^(contenido|unidades|capacidad|color|tipo de artículo|versión)/u', $c['diferencias']));
            $r = array_merge($r, ['nivel' => $choca ? 'dudoso' : 'variante', 'producto' => $choca ? null : $p, 'canonico_id' => $choca ? null : $p['canonico_id'], 'metodo' => 'EXACT_GTIN',
                'confianza' => $choca ? CONFIANZA['tope_parecido'] : CONFIANZA['gtin'], 'conflicto' => (bool)$choca,
                'motivo' => $choca ? 'El código coincide, pero el título dice otra cosa: ' . implode(', ', $choca) . '.' : 'Mismo código de barras.']);
            $r['candidatos'] = [['producto' => $p, 'puntaje' => $r['confianza'], 'diferencias' => $choca, 'faltan' => []]];
            return $r;
        }
    }
    if (!$e) { $r['motivo'] = $ean !== '' ? 'Código sin ficha en el catálogo.' : 'Falta un título, un código o un enlace.'; return $r; }

    // Nivel 2: reglas de texto. Una sola diferencia de tamaño, color, versión o código impide unir
    $exactos = []; $familia = []; $lista = [];
    foreach (candidatos_texto($pdo, $marca . ' ' . $titulo) as $p) {
        $c = comparar($e, $p, $marca);
        if ($ean !== '' && ean_valido($ean) && $p['ean']) { $c['diferencias'][] = 'código de barras'; $c['variante'] = 'distinta'; }
        foreach ($c['excluyen'] as $x) { $c['diferencias'][] = 'variedad (' . $x[0] . ' / ' . $x[1] . ')'; $c['variante'] = 'distinta'; }
        if ($c['variante'] === 'exacta') $exactos[] = $p;
        if ($c['familia']) $familia[$p['canonico_id']][] = [$p, $c];
        $punt = $c['variante'] === 'exacta' ? CONFIANZA['reglas'] : ($c['variante'] === 'distinta' ? min(0.3, $c['parecido'] * 0.3) : ($c['familia'] ? CONFIANZA['familia'] : $c['parecido'] * CONFIANZA['tope_parecido']));
        if ($punt >= 0.2) $lista[] = ['producto' => $p, 'puntaje' => round($punt, 4), 'diferencias' => $c['diferencias'], 'faltan' => $c['faltan']];
    }
    usort($lista, function ($a, $b) { return [$b['puntaje'], $a['producto']['id']] <=> [$a['puntaje'], $b['producto']['id']]; });
    $r['candidatos'] = array_slice($lista, 0, 5);
    if (count($exactos) === 1) return array_merge($r, ['nivel' => 'variante', 'producto' => $exactos[0], 'canonico_id' => $exactos[0]['canonico_id'], 'metodo' => 'TEXT_RULES', 'confianza' => CONFIANZA['reglas'], 'motivo' => empty($exactos[0]['modelo']) ? 'Coinciden marca, nombre y medida.' : 'Coinciden marca, modelo y variante.']);
    if (count($exactos) > 1) {
        $cs = array_unique(array_column($exactos, 'canonico_id'));
        return array_merge($r, ['nivel' => count($cs) === 1 ? 'familia' : 'dudoso', 'canonico_id' => count($cs) === 1 ? $cs[0] : null, 'metodo' => 'TEXT_RULES', 'confianza' => count($cs) === 1 ? CONFIANZA['familia'] : CONFIANZA['tope_parecido'],
            'faltan' => ['código de barras'], 'motivo' => 'Hay ' . count($exactos) . ' presentaciones con esos mismos datos: falta el código de barras.']);
    }
    if (count($familia) === 1) {
        $cid = (string)array_key_first($familia); $faltan = [];
        foreach ($familia[$cid] as $f) if ($f[1]['variante'] !== 'distinta') $faltan = array_merge($faltan, $f[1]['faltan']);
        $faltan = array_values(array_unique($faltan));
        return array_merge($r, ['nivel' => 'familia', 'canonico_id' => $cid, 'metodo' => 'TEXT_RULES', 'confianza' => CONFIANZA['familia'], 'faltan' => $faltan,
            'motivo' => $faltan ? 'Es ese producto, pero falta: ' . implode(', ', $faltan) . '.' : 'Es ese producto, pero en una presentación que no está en el catálogo.']);
    }
    if ($lista) return array_merge($r, ['nivel' => 'dudoso', 'metodo' => 'SIMILAR_TEXT', 'confianza' => $lista[0]['puntaje'], 'motivo' => 'Solo se parece: no alcanza para afirmar que es el mismo.']);
    $r['motivo'] = 'No hay nada parecido en el catálogo.';
    return $r;
}

/* ---------- Publicaciones de comercios ---------- */
function registrar_coincidencia(PDO $pdo, int $oferta, ?array $p, float $conf, string $metodo, string $estado, string $motivo, array $candidatos = []): void {
    $u = usuario_actual();
    $det = ['motivo' => $motivo, 'candidatos' => array_map(function ($c) { return ['id' => $c['producto']['id'], 'puntaje' => $c['puntaje'], 'diferencias' => $c['diferencias'], 'faltan' => $c['faltan']]; }, $candidatos)];
    $pdo->prepare('INSERT INTO coincidencias (oferta_id, producto_id, canonico_id, confianza, metodo, estado, detalle, usuario_nombre, fecha) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$oferta, $p['id'] ?? null, $p['canonico_id'] ?? null, $conf, $metodo, $estado, json_encode($det, JSON_UNESCAPED_UNICODE), $u['nombre'] ?? 'Sistema', ahora()]);
}
/* El precio de una publicación en revisión espera aquí hasta que se confirme a qué producto pertenece */
function soltar_precio_pendiente(PDO $pdo, int $oferta, string $producto): void {
    $st = $pdo->prepare('SELECT precio_pendiente FROM ofertas WHERE id = ?'); $st->execute([$oferta]);
    $d = json_decode((string)$st->fetchColumn(), true);
    if (!is_array($d)) return;
    $st = $pdo->prepare('SELECT 1 FROM precios WHERE oferta_id = ? AND producto_id = ? AND capturado = ? AND precio_clp = ?');
    $st->execute([$oferta, $producto, $d['capturado'], $d['precio_clp']]);
    if (!$st->fetch()) guardar_precio(['oferta_id' => $oferta, 'producto_id' => $producto] + $d, usuario_actual() ?? ['id' => null]);
    $pdo->prepare('UPDATE ofertas SET precio_pendiente = NULL WHERE id = ?')->execute([$oferta]);
}
function vincular_oferta(PDO $pdo, int $oferta, string $producto, string $identidad): void {
    $pdo->prepare('UPDATE ofertas SET identidad = ?, actualizado = ? WHERE id = ?')->execute([$identidad, ahora(), $oferta]);
    // Los precios de un producto al que ya no pertenece dejan de ser válidos
    $pdo->prepare('DELETE FROM precios WHERE oferta_id = ? AND producto_id <> ?')->execute([$oferta, $producto]);
    $pdo->prepare('DELETE FROM oferta_productos WHERE oferta_id = ?')->execute([$oferta]);
    $pdo->prepare('INSERT INTO oferta_productos (oferta_id, producto_id) VALUES (?,?)')->execute([$oferta, $producto]);
    soltar_precio_pendiente($pdo, $oferta, $producto);
}
/* ¿El código que declara la tienda contradice el de la ficha? */
function codigos_chocan(?string $a, ?string $b): bool { return $a && $b && !in_array($b, variantes_ean($a), true); }

/* Valida una fila del archivo. Devuelve [datos, error] */
function fila_publicacion(array $r): array {
    $txt = function (string $k, int $max) use ($r) { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($r[$k] ?? ''))), 0, $max); };
    $d = ['comercio' => $txt('comercio', 120), 'titulo' => $txt('titulo', 255), 'url' => mb_substr(limpiar_url((string)($r['url'] ?? '')), 0, 500), 'marca' => $txt('marca', 80), 'sku' => $txt('sku', 100), 'rubro' => $txt('rubro', 60), 'categoria' => $txt('categoria', 40)];
    if ($d['comercio'] === '') return [null, 'Falta el comercio.'];
    if ($d['titulo'] === '') return [null, 'Falta el título.'];
    if (!preg_match('#^https?://[^/\s]+#i', $d['url'])) return [null, 'Falta el enlace de la publicación (http o https).'];
    $crudo = trim((string)($r['ean'] ?? '')); $d['ean'] = (string)preg_replace('/\D/', '', $crudo);
    if (preg_match('/^\d[.,]\d+E\+?\d+$/i', $crudo)) return [null, 'Excel cambió el código a notación científica. Da formato «Texto» a la columna ean.'];
    if ($d['ean'] !== '' && !ean_valido($d['ean'])) return [null, 'El código de barras no es válido. Corrígelo o déjalo vacío.'];
    $mon = strtoupper($txt('moneda', 10));
    if ($mon !== '' && $mon !== 'CLP') return [null, 'Por ahora solo se aceptan precios en CLP: comparar monedas distintas daría un resultado falso.'];
    $d['precio'] = null;
    if (trim((string)($r['precio_clp'] ?? '')) !== '') {
        list($p, $err) = validar_precio(['comuna' => $txt('comuna', 80) ?: 'Venta en línea', 'fuente_url' => $d['url']] + $r, ['id' => 0, 'producto_id' => '', 'url' => $d['url']]);
        if ($err) return [null, $err];
        unset($p['oferta_id'], $p['producto_id']); $d['precio'] = $p;
    }
    return [$d, null];
}
/* Código válido que no está en el catálogo: se crea la ficha, marcada sin verificar */
function crear_desde_publicacion(PDO $pdo, array $d): ?array {
    $e = extraer($d['titulo']); $m = $e['medida_dudosa'] ? null : $e['medida'];
    $f = ['ean' => $d['ean'], 'marca' => $d['marca'], 'nombre' => $d['titulo'], 'rubro' => $d['rubro'], 'categoria' => $d['categoria'], 'contenido' => $m ? (string)$m[0] : '', 'unidad' => $m[1] ?? '', 'unidades' => (string)($e['unidades'] ?? 1), 'fuente' => $d['comercio'], 'url' => $d['url']];
    list($p, $err) = fila_catalogo($f);
    if ($err) return null;
    $id = 'EAN-' . $p['ean'];
    $st = $pdo->prepare('SELECT 1 FROM productos WHERE id = ? OR ean = ?'); $st->execute([$id, $p['ean']]);
    if ($st->fetch()) return null; // existe, pero está desactivado: lo decide una persona
    $p += ['id' => $id, 'color' => $e['color'], 'capacidad' => $e['capacidad']];
    $pdo->prepare("INSERT INTO productos (id, rubro, categoria, marca, nombre, contenido, unidad, unidades, color, capacidad, ean, estado_ean, origen, busqueda, actualizado) VALUES (?,?,?,?,?,?,?,?,?,?,?,'sin_verificar','csv',?,?)")
        ->execute([$id, $p['rubro'], $p['categoria'], $p['marca'], $p['nombre'], $p['contenido'], $p['unidad'], $p['unidades'], $p['color'], $p['capacidad'], $p['ean'], texto_busqueda($p), ahora()]);
    $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url) VALUES (?,?,?)')->execute([$id, $p['fuente'], $p['url']]);
    asignar_canonicos($pdo, [$id]);
    return producto($id);
}
/* Guarda una publicación y decide. Devuelve: confirmada | creada | revision | sin_cambios */
function procesar_publicacion(PDO $pdo, array $d): string {
    $com = comercio_id($pdo, $d['comercio'], $d['url']);
    $st = $pdo->prepare('SELECT * FROM ofertas WHERE comercio_id = ? AND ' . ($d['sku'] !== '' ? '(sku_comercio = ? OR (sku_comercio IS NULL AND url IN (?, ?)))' : 'url IN (?, ?)') . ' ORDER BY id LIMIT 1');
    $st->execute($d['sku'] !== '' ? [$com, $d['sku'], $d['url'], $d['url'] . '/'] : [$com, $d['url'], $d['url'] . '/']);
    $o = $st->fetch() ?: null;
    $pp = $d['precio'] ? json_encode($d['precio'], JSON_UNESCAPED_UNICODE) : null;
    $st = $pdo->prepare('SELECT grupo FROM comercios WHERE id = ?'); $st->execute([$com]); $grupo = (string)$st->fetchColumn();
    $pdo->beginTransaction();
    try {
        if ($o) {
            $id = (int)$o['id'];
            $igual = $o['titulo'] === $d['titulo'] && (string)$o['ean'] === $d['ean'];
            $pdo->prepare('UPDATE ofertas SET titulo = ?, url = ?, ean = ?, marca = ?, sku_comercio = ?, precio_pendiente = COALESCE(?, precio_pendiente), actualizado = ? WHERE id = ?')
                ->execute([$d['titulo'], $d['url'], $d['ean'] ?: ($igual ? $o['ean'] : null), $d['marca'] ?: $o['marca'], $d['sku'] ?: $o['sku_comercio'], $pp, ahora(), $id]);
            // Misma publicación de antes: se respeta lo decidido y solo se suma el precio
            if ($igual && $o['identidad'] !== 'pendiente') {
                if (in_array($o['identidad'], ['mismo_ean', 'revisada', 'automatica'], true)) {
                    $s = $pdo->prepare('SELECT producto_id FROM oferta_productos WHERE oferta_id = ?'); $s->execute([$id]);
                    if ($pid = $s->fetchColumn()) soltar_precio_pendiente($pdo, $id, (string)$pid);
                }
                $pdo->commit(); return 'sin_cambios';
            }
        } else {
            $pdo->prepare("INSERT INTO ofertas (tienda, grupo, comercio_id, sku_comercio, identidad, ean, titulo, marca, url, precio_pendiente, actualizado) VALUES (?,?,?,?,'pendiente',?,?,?,?,?,?)")
                ->execute([$d['comercio'], $grupo, $com, $d['sku'] ?: null, $d['ean'] ?: null, $d['titulo'], $d['marca'] ?: null, $d['url'], $pp, ahora()]);
            $id = (int)$pdo->lastInsertId();
        }
        $r = resolver($pdo, ['titulo' => $d['titulo'], 'marca' => $d['marca'], 'ean' => $d['ean']]);
        $res = 'revision';
        if ($r['metodo'] === 'EXACT_GTIN' && !$r['conflicto']) {
            vincular_oferta($pdo, $id, $r['producto']['id'], 'mismo_ean');
            registrar_coincidencia($pdo, $id, $r['producto'], $r['confianza'], 'EXACT_GTIN', 'CONFIRMED', $r['motivo']);
            $res = 'confirmada';
        } elseif ($d['ean'] !== '' && $d['marca'] !== '' && !$r['conflicto'] && $r['nivel'] !== 'variante' && ($p = crear_desde_publicacion($pdo, $d))) {
            vincular_oferta($pdo, $id, $p['id'], 'mismo_ean');
            registrar_coincidencia($pdo, $id, $p, CONFIANZA['gtin'], 'NEW_PRODUCT', 'CONFIRMED', 'Código válido que no estaba en el catálogo: se creó la ficha sin verificar.');
            $res = 'creada';
        } else {
            $pdo->prepare("UPDATE ofertas SET identidad = 'pendiente' WHERE id = ?")->execute([$id]);
            $pdo->prepare('DELETE FROM oferta_productos WHERE oferta_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM precios WHERE oferta_id = ?')->execute([$id]);
            $mejor = $r['producto'] ?? ($r['candidatos'][0]['producto'] ?? null);
            registrar_coincidencia($pdo, $id, $mejor, $r['confianza'], $r['metodo'] ?? 'NO_MATCH', 'PENDING_REVIEW', $r['motivo'], $r['candidatos']);
        }
        $pdo->commit();
        return $res;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
/* Decisión de una persona sobre una publicación en revisión. Devuelve null o el error */
function decidir_publicacion(PDO $pdo, int $id, ?string $productoId): ?string {
    $o = oferta($id);
    if (!$o || $o['identidad'] !== 'pendiente') return 'Esa publicación ya fue revisada.';
    $st = $pdo->prepare('SELECT * FROM coincidencias WHERE oferta_id = ? ORDER BY id DESC LIMIT 1'); $st->execute([$id]); $prev = $st->fetch() ?: null;
    $p = null;
    if ($productoId !== null) {
        $p = producto($productoId);
        if (!$p || !$p['activo']) return 'No existe un producto activo con el código ' . $productoId . '.';
        if (codigos_chocan($o['ean'], $p['ean'])) return 'La tienda declara el código ' . $o['ean'] . ' y la ficha ' . $p['id'] . ' tiene ' . $p['ean'] . ': son presentaciones distintas.';
    }
    $pdo->beginTransaction();
    try {
        if ($p) vincular_oferta($pdo, $id, $p['id'], $o['ean'] && $p['ean'] ? 'mismo_ean' : 'revisada');
        else $pdo->prepare("UPDATE ofertas SET identidad = 'rechazada', actualizado = ? WHERE id = ?")->execute([ahora(), $id]);
        registrar_coincidencia($pdo, $id, $p ?: ($prev && $prev['producto_id'] ? ['id' => $prev['producto_id'], 'canonico_id' => $prev['canonico_id']] : null), $p ? 1.0 : 0.0, 'MANUAL', $p ? 'CONFIRMED' : 'REJECTED', $p ? 'Confirmada por una persona.' : 'Ninguna ficha corresponde.');
        registrar('publicacion', (string)$id, $p ? 'confirmar' : 'rechazar', 'Revisión de publicación: ' . mb_substr($o['titulo'], 0, 200), null, ['producto' => $p['id'] ?? null]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return null;
}

/* ---------- Ofertas para comparar ---------- */
/* Ofertas confirmadas de un canónico o de una sola variante, de la más barata a la más cara; sin precio al final */
function ofertas_canonicas(PDO $pdo, string $canonico, ?string $variante = null): array {
    $st = $pdo->prepare('SELECT o.id oferta_id, COALESCE(c.dias_vigencia, ' . DIAS_VIGENCIA . ") dias, o.tienda, o.url, o.identidad, p.*, p.id producto_id FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id JOIN productos p ON p.id = op.producto_id AND p.activo = 1
        LEFT JOIN comercios c ON c.id = o.comercio_id
        WHERE o.identidad IN ('mismo_ean', 'revisada', 'automatica') AND COALESCE(c.activo, 1) = 1 AND p.canonico_id = ?" . ($variante ? ' AND p.variante_id = ?' : '') . ' ORDER BY o.id');
    $st->execute($variante ? [$canonico, $variante] : [$canonico]);
    $pr = $pdo->prepare('SELECT precio_clp, tipo, stock, comuna, capturado, promos FROM precios WHERE oferta_id = ? AND producto_id = ? ORDER BY capturado DESC, id DESC LIMIT 1');
    $out = [];
    foreach ($st->fetchAll() as $o) {
        $pr->execute([$o['oferta_id'], $o['producto_id']]); $x = $pr->fetch() ?: null; $limite = date('Y-m-d H:i:s', time() - (int)$o['dias'] * 86400);
        $out[] = ['merchant' => $o['tienda'], 'variant_id' => $o['variante_id'], 'variant_name' => nombre_producto($o), 'gtin' => $o['ean'], 'price' => $x ? (int)$x['precio_clp'] : null, 'currency' => 'CLP', 'price_type' => $x['tipo'] ?? null,
            // «price» es siempre el de una unidad para cualquiera; acá van las ofertas con condiciones
            'conditional_offers' => array_map(function ($c) { return ['quantity' => $c['cantidad'], 'total' => $c['total'], 'unit_price' => $c['unidad'], 'eligibility' => ['todos' => 'ANYONE', 'club' => 'CLUB_UNIMARC', 'prime' => 'JUMBO_PRIME', 'tarjeta' => 'CENCOSUD_CARD'][$c['quien']] ?? 'OTHER']; }, promos_de($x['promos'] ?? null)),
            'in_stock' => ['disponible' => true, 'sin_stock' => false][$x['stock'] ?? ''] ?? null, 'location' => $x['comuna'] ?? null, 'captured_at' => $x ? date('c', strtotime($x['capturado'])) : null,
            'price_is_current' => $x ? $x['capturado'] >= $limite : null, 'match' => $o['identidad'] === 'mismo_ean' ? 'EXACT_GTIN' : ($o['identidad'] === 'automatica' ? 'AUTOMATIC' : 'MANUAL'), 'url' => $o['url']];
    }
    usort($out, function ($a, $b) { return [$a['price'] === null, $a['price'], $a['merchant']] <=> [$b['price'] === null, $b['price'], $b['merchant']]; });
    return $out;
}
/* La más barata con precio vigente y sin quiebre de stock. Solo tiene sentido dentro de una misma variante */
function mejor_oferta(array $ofertas): ?array {
    foreach ($ofertas as $o) if ($o['price'] !== null && $o['price_is_current'] && $o['in_stock'] !== false) return $o;
    return null;
}

/* ---------- Respuestas de la API para agentes ---------- */
function api_salir(int $codigo, array $cuerpo): void {
    http_response_code($codigo);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}
function api_inicio(array $metodos): string {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Cache-Control: no-store');
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($m === 'OPTIONS') { http_response_code(204); exit; }
    if (!in_array($m, $metodos, true)) { header('Allow: ' . implode(', ', $metodos)); api_salir(405, ['error' => 'Método no permitido. Usa ' . implode(' o ', $metodos) . '.']); }
    return $m;
}
function canonico_api(PDO $pdo, string $id): ?array {
    $st = $pdo->prepare('SELECT * FROM canonicos WHERE id = ?'); $st->execute([$id]);
    $c = $st->fetch();
    return $c ? ['canonical_id' => $c['id'], 'canonical_name' => $c['nombre'], 'brand' => $c['marca'], 'model' => $c['modelo'], 'category' => $c['categoria']] : null;
}
function variante_api(array $p): array {
    return ['variant_id' => $p['variante_id'], 'variant_name' => nombre_producto($p), 'usku_id' => $p['id'], 'gtin' => $p['ean'], 'gtin_status' => $p['estado_ean'],
        'content' => $p['contenido'] === null ? null : (int)$p['contenido'], 'content_unit' => $p['unidad'], 'pack_units' => (int)$p['unidades'], 'color' => $p['color'], 'storage_capacity' => $p['capacidad'], 'packaging' => $p['envase']];
}
