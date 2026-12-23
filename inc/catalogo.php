<?php
/* USKU · catálogo grande: búsqueda en el servidor y carga masiva por tandas */
declare(strict_types=1);

const RUBROS = ['Lácteos y huevos', 'Despensa', 'Desayuno y café', 'Dulces y snacks', 'Bebidas', 'Vinos, cervezas y licores', 'Panadería',
    'Carnes y embutidos', 'Pescados y mariscos', 'Frutas y verduras', 'Congelados', 'Suplementos', 'Bebé', 'Cuidado personal', 'Limpieza y hogar', 'Farmacia', 'Mascotas', 'Electrónica y tecnología', 'Por clasificar'];
const ORIGENES = ['manual' => 'Revisado en el panel', 'abierto' => 'Base abierta, sin verificar', 'csv' => 'Carga masiva, sin verificar', 'tienda' => 'Leído de una tienda, sin verificar'];
const POR_PAGINA = 50;
const TANDA = 400;

function rubro_de_categoria(string $cat): string {
    $m = ['leche' => 'Lácteos y huevos', 'aceite' => 'Despensa', 'arroz' => 'Despensa', 'pañales' => 'Bebé'];
    return $m[mb_strtolower($cat)] ?? 'Por clasificar';
}
/* Minúsculas, sin tildes ni signos: así «Néctar» y «nectar» se encuentran igual */
function normalizar(string $t): string {
    $t = strtr(mb_strtolower($t), ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c', "'" => '', '’' => '']);
    return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $t));
}
/* «1,5 litros», «1.5 L» y «1500 ml» quedan como el mismo término */
function normalizar_medidas(string $t): string {
    return (string)preg_replace_callback('/(\d+(?:[.,]\d+)?)\s*(kilos?|kgs?|gramos?|grs?|g|ml|cc|cl|litros?|lts?|l)\b/iu', function ($m) {
        $n = (float)str_replace(',', '.', $m[1]); $u = mb_strtolower($m[2]);
        if ($u[0] === 'k') return ' ' . (int)round($n * 1000) . 'g ';
        if ($u[0] === 'g') return ' ' . (int)round($n) . 'g ';
        if ($u === 'cl') return ' ' . (int)round($n * 10) . 'ml ';
        return ' ' . (int)round($u[0] === 'l' ? $n * 1000 : $n) . 'ml ';
    }, $t);
}
function texto_busqueda(array $p): string {
    $medida = !empty($p['contenido']) ? $p['contenido'] . ($p['unidad'] ?? '') : '';
    $lact = ($p['linea'] ?? '') === 'zerolacto' ? 'sin lactosa' : '';
    $partes = [$p['marca'], $p['nombre'] ?? '', $p['categoria'], $p['variedad'] ?? '', $p['grasa'] ?? '', $p['linea'] ?? '', $lact, $p['sabor'] ?? '', $p['envase'] ?? '', $p['modelo'] ?? '', compacto((string)($p['modelo'] ?? '')), $p['color'] ?? '', $p['capacidad'] ?? '', $medida];
    // El código va aparte: «7802… CL-LCH» se leería como centilitros
    $t = normalizar(normalizar_medidas(implode(' ', $partes))) . ' ' . normalizar(($p['ean'] ?? '') . ' ' . ($p['id'] ?? ''));
    return mb_substr(implode(' ', array_unique(explode(' ', $t))), 0, 500);
}

/* Un mismo código puede leerse con 12 dígitos (UPC) o con un cero delante (EAN-13) */
function variantes_ean(string $ean): array {
    $v = [$ean];
    if (strlen($ean) === 12) $v[] = '0' . $ean;
    if (strlen($ean) === 13 && $ean[0] === '0') $v[] = substr($ean, 1);
    return $v;
}
function id_por_ean(string $ean, bool $soloActivos = true): ?string {
    $v = variantes_ean($ean);
    $st = db()->prepare('SELECT id FROM productos WHERE ean IN (' . implode(',', array_fill(0, count($v), '?')) . ')' . ($soloActivos ? ' AND activo = 1' : '') . ' LIMIT 1');
    $st->execute($v);
    $id = $st->fetchColumn();
    return $id === false ? null : (string)$id;
}

/* Condición SQL para que cada palabra de la consulta aparezca en el producto */
function condicion_busqueda(string $q): array {
    // El índice de texto de MySQL ignora palabras de menos de 3 letras y estas: van aparte con LIKE
    $vacias = ['de', 'del', 'la', 'las', 'el', 'los', 'con', 'y', 'en', 'un', 'una', 'al', 'a', 'para', 'por'];
    $noIndexadas = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'und', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'www'];
    $terminos = array_slice(array_values(array_unique(array_filter(explode(' ', normalizar(normalizar_medidas($q)))))), 0, 10);
    $utiles = array_values(array_diff($terminos, $vacias)) ?: $terminos;
    $match = []; $sql = []; $args = [];
    foreach ($utiles as $t) {
        // Plurales simples: «galletas» también encuentra «galleta»
        $raiz = strlen($t) > 4 && !preg_match('/\d/', $t) ? (string)preg_replace('/s$/', '', $t) : $t;
        if (strlen($raiz) >= 3 && !in_array($raiz, $noIndexadas, true)) $match[] = '+' . $raiz . '*';
        else { $sql[] = "CONCAT(' ', p.busqueda, ' ') LIKE ?"; $args[] = '% ' . $raiz . ' %'; }
    }
    if ($match) { array_unshift($sql, 'MATCH(p.busqueda) AGAINST (? IN BOOLEAN MODE)'); array_unshift($args, implode(' ', $match)); }
    return [$sql, $args, $utiles];
}

/* Filtros: q, rubro, categoria, marca, origen. Devuelve [total, filas] */
function buscar_productos(array $f, int $pagina = 1, int $por = POR_PAGINA, array $extra = []): array {
    $w = $extra ?: ['p.activo = 1']; $a = []; $orden = 'p.marca, p.nombre, p.id'; $ordenArgs = [];
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        list($sql, $args, $terminos) = condicion_busqueda($q);
        if (!$terminos) return [0, []];
        $w = array_merge($w, $sql); $a = array_merge($a, $args);
        // Primero los que empiezan con lo buscado; entre ellos, los que tienen precio reciente en más tiendas; luego lo revisado y los nombres más cortos
        $orden = "(p.categoria LIKE ? OR p.nombre LIKE ? OR p.marca LIKE ?) DESC, (SELECT LEAST(COUNT(DISTINCT pr.oferta_id), 3) FROM precios pr WHERE pr.producto_id = p.id AND pr.capturado >= ?) DESC, (p.origen = 'manual') DESC, CHAR_LENGTH(p.busqueda), p.id";
        $ordenArgs = array_merge(array_fill(0, 3, $terminos[0] . '%'), [date('Y-m-d H:i:s', time() - 3 * 86400)]);
    }
    foreach (['rubro', 'categoria', 'marca', 'origen'] as $c) if (($f[$c] ?? '') !== '') { $w[] = "p.$c = ?"; $a[] = $f[$c]; }
    $where = implode(' AND ', $w);
    $st = db()->prepare("SELECT COUNT(*) FROM productos p WHERE $where");
    $st->execute($a);
    $total = (int)$st->fetchColumn();
    if (!$total) return [0, []];
    $desde = max(0, $pagina - 1) * $por;
    $st = db()->prepare("SELECT p.*, (SELECT COUNT(*) FROM oferta_productos op JOIN ofertas o ON o.id = op.oferta_id WHERE op.producto_id = p.id AND o.identidad IN ('mismo_ean', 'revisada', 'automatica')) AS confirmadas
        FROM productos p WHERE $where ORDER BY $orden LIMIT $por OFFSET $desde");
    $st->execute(array_merge($a, $ordenArgs));
    return [$total, $st->fetchAll()];
}
function rubros_con_total(): array {
    $r = db()->query('SELECT rubro, COUNT(*) n FROM productos WHERE activo = 1 GROUP BY rubro')->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    foreach (array_merge(RUBROS, array_diff(array_keys($r), RUBROS)) as $k) if (!empty($r[$k])) $out[] = ['rubro' => (string)$k, 'total' => (int)$r[$k]];
    return $out;
}

/* ---------- Carga masiva ---------- */
function carpeta_cargas(): string {
    $d = USKU_ROOT . '/inc/cargas';
    if (!is_dir($d) && !@mkdir($d, 0750, true)) throw new RuntimeException('No se pudo crear la carpeta inc/cargas. Dale permisos 755 a la carpeta inc.');
    return $d;
}
/* Valida y ordena una fila. Devuelve [datos, error] */
function fila_catalogo(array $r): array {
    $ean = (string)preg_replace('/\D/', '', (string)($r['ean'] ?? ''));
    $txt = function (string $k, int $max) use ($r) { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($r[$k] ?? ''))), 0, $max); };
    if (preg_match('/^\d[.,]\d+E\+?\d+$/i', trim((string)($r['ean'] ?? '')))) return [null, 'Excel cambió el código a notación científica. Da formato «Texto» a la columna ean.'];
    if (!ean_valido($ean)) return [null, 'El código de barras no es válido.'];
    $p = ['ean' => $ean, 'marca' => $txt('marca', 80), 'nombre' => $txt('nombre', 160), 'rubro' => $txt('rubro', 60), 'categoria' => mb_strtolower($txt('categoria', 40))];
    if ($p['marca'] === '') return [null, 'Falta la marca.'];
    if ($p['nombre'] === '') return [null, 'Falta el nombre.'];
    $rub = null;
    foreach (RUBROS as $x) if (normalizar($x) === normalizar($p['rubro'])) $rub = $x;
    if ($p['rubro'] !== '' && $rub === null) return [null, 'El rubro «' . $p['rubro'] . '» no existe. Usa uno de la lista.'];
    $p['rubro'] = $rub ?? 'Por clasificar';
    if ($p['categoria'] === '') $p['categoria'] = 'por clasificar';
    $c = trim((string)($r['contenido'] ?? '')); $u = mb_strtolower(trim((string)($r['unidad'] ?? '')));
    $factor = ['l' => ['ml', 1000], 'cc' => ['ml', 1], 'kg' => ['g', 1000], 'gr' => ['g', 1], 'unidades' => ['un', 1]][$u] ?? [$u, 1];
    if ($c === '') { $p['contenido'] = null; $p['unidad'] = null; }
    else {
        if (!preg_match('/^\d+([.,]\d+)?$/', $c)) return [null, 'El contenido debe ser un número.'];
        $n = (int)round((float)str_replace(',', '.', $c) * $factor[1]);
        if ($n < 1 || $n > 1000000) return [null, 'El contenido está fuera de rango.'];
        if (!isset(UNIDADES_MEDIDA[$factor[0]])) return [null, 'La unidad debe ser ml, L, g, kg o un.'];
        $p['contenido'] = $n; $p['unidad'] = $factor[0];
    }
    $un = trim((string)($r['unidades'] ?? ''));
    if ($un !== '' && (!ctype_digit($un) || (int)$un < 1 || (int)$un > 500)) return [null, 'Las unidades deben ser un número entre 1 y 500.'];
    $p['unidades'] = $un === '' ? 1 : (int)$un;
    $p['fuente'] = $txt('fuente', 120); $p['url'] = $txt('url', 500);
    if (!preg_match('#^https?://#i', $p['url'])) return [null, 'Falta el enlace de la fuente (http o https).'];
    if ($p['fuente'] === '') $p['fuente'] = (string)(parse_url($p['url'], PHP_URL_HOST) ?: 'Fuente');
    return [$p, null];
}
/* CSV de la persona a un archivo intermedio ya validado, una fila por línea. Devuelve el resumen */
function preparar_archivo(string $ruta, string $destino, array $alias, array $obligatorias, callable $validar, callable $clave, string $repetido): array {
    $txt = (string)file_get_contents($ruta);
    $txt = (string)preg_replace('/^\xEF\xBB\xBF/', '', $txt);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $in = fopen('php://temp', 'r+'); fwrite($in, $txt); unset($txt); rewind($in);
    $primera = (string)fgets($in); rewind($in);
    $sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
    $cab = array_map(function ($c) { return str_replace(' ', '_', normalizar((string)$c)); }, (array)fgetcsv($in, 0, $sep, '"', '\\'));
    $cab = array_map(function ($c) use ($alias) { return $alias[$c] ?? $c; }, $cab);
    $faltan = array_diff(array_keys($obligatorias), $cab);
    if ($faltan) return ['error' => 'Faltan columnas: ' . implode(', ', array_map(function ($c) use ($obligatorias) { return $obligatorias[$c]; }, $faltan)) . '. Descarga la plantilla.'];
    $out = fopen($destino, 'w'); $res = ['validas' => 0, 'rechazadas' => 0, 'filas' => []]; $n = 1; $vistos = [];
    while (($c = fgetcsv($in, 0, $sep, '"', '\\')) !== false) {
        $n++;
        if ($c === [null] || trim(implode('', $c)) === '') continue;
        $r = [];
        foreach ($cab as $k => $h) $r[$h] = $c[$k] ?? '';
        list($p, $err) = $validar($r);
        if (!$err && isset($vistos[$clave($p)])) $err = $repetido . ' (fila ' . $vistos[$clave($p)] . ').';
        if ($err) { $res['rechazadas']++; if (count($res['filas']) < 50) $res['filas'][] = [$n, trim((string)($r['ean'] ?? '') . ' ' . (string)($r['nombre'] ?? $r['titulo'] ?? '')), $err]; continue; }
        $vistos[$clave($p)] = $n;
        fwrite($out, json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        $res['validas']++;
    }
    fclose($out); fclose($in);
    return $res;
}
function preparar_csv(string $ruta, string $destino): array {
    return preparar_archivo($ruta, $destino,
        ['gtin' => 'ean', 'codigo_de_barras' => 'ean', 'producto' => 'nombre', 'titulo' => 'nombre', 'fuente_url' => 'url', 'enlace' => 'url', 'fuente_nombre' => 'fuente'],
        ['ean' => 'ean', 'marca' => 'marca', 'nombre' => 'nombre', 'url' => 'fuente_url'], 'fila_catalogo', function ($p) { return $p['ean']; }, 'El código se repite en el archivo');
}
function preparar_publicaciones(string $ruta, string $destino): array {
    return preparar_archivo($ruta, $destino,
        ['gtin' => 'ean', 'codigo_de_barras' => 'ean', 'tienda' => 'comercio', 'nombre' => 'titulo', 'producto' => 'titulo', 'enlace' => 'url', 'fuente_url' => 'url', 'precio' => 'precio_clp', 'sku_comercio' => 'sku', 'fecha' => 'capturado'],
        ['comercio' => 'comercio', 'titulo' => 'titulo', 'url' => 'url'], 'fila_publicacion', function ($p) { return mb_strtolower($p['comercio']) . '|' . ($p['sku'] ?: $p['url']); }, 'La publicación se repite en el archivo');
}

/* Carga una tanda desde la posición indicada. Repetirla no duplica nada.
   Lo creado o corregido en el panel nunca se toca; lo desactivado sigue desactivado. */
function cargar_tanda(string $archivo, int $pos, string $origen): array {
    $pdo = db();
    $f = fopen($archivo, 'r');
    if (!$f) throw new RuntimeException('No se encontró el archivo de productos.');
    fseek($f, $pos);
    $filas = [];
    while (count($filas) < TANDA && ($l = fgets($f)) !== false) { $p = json_decode($l, true); if (is_array($p)) $filas[$p['ean']] = $p; }
    $sig = ftell($f); $fin = $filas === [] || $sig >= filesize($archivo);
    fclose($f);
    $r = ['nuevos' => 0, 'actualizados' => 0, 'respetados' => 0, 'pos' => $sig, 'fin' => $fin];
    if (!$filas) return $r;

    $eans = [];
    foreach ($filas as $e => $_) foreach (variantes_ean((string)$e) as $v) $eans[] = $v;
    $st = $pdo->prepare('SELECT ean, id, origen FROM productos WHERE ean IN (' . implode(',', array_fill(0, count($eans), '?')) . ')');
    $st->execute($eans);
    $hay = [];
    foreach ($st as $x) $hay[$x['ean']] = $x;

    $now = ahora(); $pv = []; $fv = []; $ids = [];
    foreach ($filas as $e => $p) {
        $ex = null;
        foreach (variantes_ean((string)$e) as $v) if (isset($hay[$v])) $ex = $hay[$v];
        // Tampoco la base abierta reemplaza lo que la persona cargó con su propio archivo
        if ($ex && ($ex['origen'] === 'manual' || ($ex['origen'] === 'csv' && $origen === 'abierto'))) { $r['respetados']++; continue; }
        $r[$ex ? 'actualizados' : 'nuevos']++;
        $id = $ex ? $ex['id'] : 'EAN-' . $p['ean'];
        $p['id'] = $id; if ($ex) $p['ean'] = $ex['ean'];
        array_push($pv, $id, $p['rubro'], $p['categoria'], $p['marca'], $p['nombre'], $p['contenido'], $p['unidad'], $p['unidades'], $p['ean'], 'sin_verificar', $origen, texto_busqueda($p), $now);
        array_push($fv, $id, $p['fuente'], $p['url']);
        $ids[] = $id;
    }
    if ($ids) {
        $n = count($ids);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO productos (id, rubro, categoria, marca, nombre, contenido, unidad, unidades, ean, estado_ean, origen, busqueda, actualizado) VALUES ' . implode(',', array_fill(0, $n, '(?,?,?,?,?,?,?,?,?,?,?,?,?)')) .
                ' ON DUPLICATE KEY UPDATE rubro=VALUES(rubro), categoria=VALUES(categoria), marca=VALUES(marca), nombre=VALUES(nombre), contenido=VALUES(contenido), unidad=VALUES(unidad), unidades=VALUES(unidades), origen=VALUES(origen), busqueda=VALUES(busqueda), actualizado=VALUES(actualizado)')->execute($pv);
            $pdo->prepare('DELETE FROM fuentes WHERE producto_id IN (' . implode(',', array_fill(0, $n, '?')) . ')')->execute($ids);
            $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url) VALUES ' . implode(',', array_fill(0, $n, '(?,?,?)')))->execute($fv);
            asignar_canonicos($pdo, $ids);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }
    return $r;
}
