<?php
/* USKU · lectura automática de ofertas.
   Solo entran tiendas que publican una API de catálogo y permiten su uso automático (ai.txt y openapi.json de cada sitio).
   Si una tienda bloquea o cambia su política, la lectura se detiene: no se buscan rodeos. */
declare(strict_types=1);

const TIENDAS_AUTO = [
    'jumbo' => ['nombre' => 'Jumbo', 'grupo' => 'Cencosud', 'base' => 'https://www.jumbo.cl', 'prefijo' => 'JU-'],
    'santaisabel' => ['nombre' => 'Santa Isabel', 'grupo' => 'Cencosud', 'base' => 'https://www.santaisabel.cl', 'prefijo' => 'SI-'],
];
/* Categoría de la tienda → rubro de USKU. Una que no exista en la tienda responde vacía y no molesta */
const COLECCIONES_AUTO = [
    'lacteos-huevos-y-congelados' => 'Lácteos y huevos', 'despensa' => 'Despensa', 'licores-bebidas-y-aguas' => 'Bebidas', 'botilleria' => 'Vinos, cervezas y licores',
    'limpieza' => 'Limpieza y hogar', 'belleza-y-cuidado-personal' => 'Cuidado personal', 'cuidado-personal-y-bebe' => 'Cuidado personal', 'mi-bebe' => 'Bebé', 'farmacia' => 'Farmacia',
    'quesos-y-fiambres' => 'Carnes y embutidos', 'carnes-y-pescados' => 'Carnes y embutidos', 'panaderia-y-pasteleria' => 'Panadería', 'frutas-y-verduras' => 'Frutas y verduras', 'mascotas' => 'Mascotas',
];
const ORDENES_AUTO = ['OrderByTopSaleDESC', 'OrderByNameASC', 'OrderByPriceASC', 'OrderByPriceDESC', 'OrderByBestDiscountDESC'];
const HORAS_ENTRE_LECTURAS = 22;
const DIAS_VIGENCIA_AUTO = 3; // lo leído a diario caduca pronto: si la tienda deja de responder, su precio no compite
const PAUSA_AUTO = 2;         // segundos entre consultas a una misma tienda
class TiendaNoDisponible extends RuntimeException {}

/* ---------- Conexión ---------- */
/* Devuelve [estado HTTP, cuerpo]. En las pruebas, $GLOBALS['USKU_RED'] reemplaza la red */
function pedir_tienda(string $url, ?array $json = null): array {
    if (isset($GLOBALS['USKU_RED'])) return $GLOBALS['USKU_RED']($url, $json);
    if (!function_exists('curl_init')) throw new RuntimeException('Falta la extensión curl de PHP. Actívala en cPanel → «Select PHP Version».');
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'PriceComparisonBot/1.0', CURLOPT_HTTPHEADER => $json === null ? ['Accept: text/plain, */*'] : ['Accept: application/json', 'Content-Type: application/json']]);
    if ($json !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
    $b = curl_exec($c); $e = curl_error($c); $n = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    if ($b === false) throw new TiendaNoDisponible('Sin conexión: ' . $e);
    return [$n, (string)$b];
}
/* La política puede cambiar: se vuelve a leer cada semana. true = permitido */
function politica_permite(string $aiTxt): bool {
    $general = ''; $dentro = false; $hay = false;
    foreach (preg_split('/\R/', $aiTxt) ?: [] as $l) {
        if (preg_match('/^\s*user-agent:\s*(.+?)\s*$/i', $l, $m)) { $dentro = $m[1] === '*'; $hay = $hay || $dentro; continue; }
        if ($dentro) $general .= $l . "\n";
    }
    return (bool)preg_match('/^\s*scraping:\s*allow/im', $hay ? $general : $aiTxt);
}
function consultar_catalogo(array $t, string $coleccion, string $marca, string $orden): array {
    $q = ['collections' => [$coleccion], 'from' => 0, 'to' => 100, 'orderBy' => $orden];
    if ($marca !== '') $q['brands'] = [$marca];
    list($n, $b) = pedir_tienda($t['base'] . '/api/catalog', $q);
    if (in_array($n, [401, 403, 429], true)) throw new TiendaNoDisponible("La tienda rechazó la lectura (código $n).");
    if ($n >= 500) throw new TiendaNoDisponible("La tienda tiene un problema (código $n).");
    $d = json_decode($b, true);
    if ($n !== 200 || !is_array($d) || !isset($d['products']) || !is_array($d['products'])) throw new RuntimeException("Respuesta inesperada de la tienda (código $n).");
    return ['productos' => $d['products'], 'total' => (int)($d['totalProducts'] ?? count($d['products']))];
}
/* Producto de la tienda → publicación. null si no trae lo mínimo */
function publicacion_de_tienda(array $x, array $t, string $rubro, string $coleccion): ?array {
    $s = function (string $k) use ($x): string { return isset($x[$k]) && is_scalar($x[$k]) ? trim((string)$x[$k]) : ''; };
    $sku = $s('sku') ?: $s('productId'); $url = $s('link'); $precio = $s('price');
    if ($url !== '' && $url[0] === '/') $url = $t['base'] . $url;
    // El enlace debe ser de la misma tienda
    if (strcasecmp(preg_replace('/^www\./', '', (string)parse_url($url, PHP_URL_HOST)), preg_replace('/^www\./', '', (string)parse_url($t['base'], PHP_URL_HOST))) !== 0) return null;
    if ($sku === '' || !preg_match('/^[\w-]{1,12}$/', $sku) || $s('productName') === '' || !is_numeric($precio) || (float)$precio < 1) return null;
    $lista = is_numeric($s('listPrice')) ? (float)$s('listPrice') : 0;
    $nombre = $s('productName'); $n = ' ' . normalizar($nombre) . ' ';
    if ($rubro === 'Lácteos y huevos' && preg_match('/ (congelad\w*|helados?|nuggets?|hamburguesas?|hielo|apanad\w*) /', $n)) $rubro = 'Congelados';
    if ($rubro === 'Bebidas' && preg_match('/ (cervezas?|vinos?|pisco|ron|whisky|vodka|gin|espumante|champagne|sidra|tequila|licor|aperitivo) /', $n)) $rubro = 'Vinos, cervezas y licores';
    if ($rubro === 'Cuidado personal' && preg_match('/ (panales|panal|bebe) /', $n) && strpos($n, ' adulto') === false) $rubro = 'Bebé';
    list($d, $err) = fila_publicacion(['comercio' => $t['nombre'], 'titulo' => $nombre, 'url' => $url, 'marca' => $s('brand'), 'sku' => $sku, 'ean' => ean_valido($s('ean')) ? $s('ean') : '',
        'precio_clp' => (string)(int)round((float)$precio), 'tipo' => $lista > (float)$precio ? 'promocional' : 'normal',
        'stock' => isset($x['available']) ? ($x['available'] ? 'disponible' : 'sin_stock') : 'sin_dato', 'capturado' => ahora(), 'rubro' => $rubro, 'categoria' => str_replace('-', ' ', $coleccion)]);
    return $err ? null : $d;
}

/* ---------- Guardar sin pedir revisión ---------- */
/* Mismo precio que la última vez: solo se renueva la fecha. Así el historial guarda cambios y no copias diarias */
function anotar_precio(PDO $pdo, int $oferta, string $producto, ?array $d): void {
    if (!$d) return;
    $st = $pdo->prepare('SELECT id, precio_clp, tipo, stock, comuna FROM precios WHERE oferta_id = ? AND producto_id = ? ORDER BY capturado DESC, id DESC LIMIT 1');
    $st->execute([$oferta, $producto]); $u = $st->fetch();
    if ($u && (int)$u['precio_clp'] === $d['precio_clp'] && $u['tipo'] === $d['tipo'] && $u['stock'] === $d['stock'] && $u['comuna'] === $d['comuna']) $pdo->prepare('UPDATE precios SET capturado = ? WHERE id = ?')->execute([$d['capturado'], $u['id']]);
    else guardar_precio(['oferta_id' => $oferta, 'producto_id' => $producto] + $d, ['id' => null]);
}
function sin_contradiccion(array $d, array $p, float $minimo): bool {
    $c = comparar(extraer($d['titulo']), $p, $d['marca']);
    return !$c['diferencias'] && $c['parecido'] >= $minimo;
}
/* Ficha propia para lo que no se puede unir con certeza. Ante la duda se separa: un duplicado se corrige, un precio mezclado engaña */
function ficha_de_tienda(PDO $pdo, array $d, string $id): array {
    // La ficha ya la usa otra tienda, o alguien la corrigió a mano y ahora dice otra cosa: no se pisa, se abre otra
    $s = $pdo->prepare("SELECT p.*, (SELECT COUNT(*) FROM oferta_productos op JOIN ofertas o ON o.id = op.oferta_id WHERE op.producto_id = p.id AND NOT (o.tienda = ? AND o.sku_comercio = ?)) otras FROM productos p WHERE p.id = ?");
    $s->execute([$d['comercio'], $d['sku'], $id]); $x = $s->fetch();
    if ($x && !sin_contradiccion($d, $x, 0.0) && ((int)$x['otras'] > 0 || $x['origen'] !== 'tienda')) $id .= '-' . substr(sha1($d['titulo']), 0, 4);
    $e = extraer($d['titulo']); $m = $e['medida_dudosa'] ? null : $e['medida'];
    if ($m && ($m[0] < 1 || $m[0] > 1000000)) $m = null;
    $p = ['id' => $id, 'rubro' => $d['rubro'] ?: 'Por clasificar', 'categoria' => mb_substr($d['categoria'] ?: 'por clasificar', 0, 40), 'marca' => $d['marca'] ?: 'Sin marca', 'nombre' => mb_substr($d['titulo'], 0, 160),
        'contenido' => $m[0] ?? null, 'unidad' => $m[1] ?? null, 'unidades' => max(1, min(500, (int)($e['unidades'] ?? 1))), 'color' => $e['color'], 'capacidad' => $e['capacidad']];
    $pdo->prepare("INSERT INTO productos (id, rubro, categoria, marca, nombre, contenido, unidad, unidades, color, capacidad, origen, busqueda, actualizado) VALUES (?,?,?,?,?,?,?,?,?,?,'tienda',?,?)
        ON DUPLICATE KEY UPDATE rubro = IF(origen = 'tienda', VALUES(rubro), rubro), marca = IF(origen = 'tienda', VALUES(marca), marca), nombre = IF(origen = 'tienda', VALUES(nombre), nombre), contenido = IF(origen = 'tienda', VALUES(contenido), contenido),
        unidad = IF(origen = 'tienda', VALUES(unidad), unidad), unidades = IF(origen = 'tienda', VALUES(unidades), unidades), color = IF(origen = 'tienda', VALUES(color), color), capacidad = IF(origen = 'tienda', VALUES(capacidad), capacidad), busqueda = IF(origen = 'tienda', VALUES(busqueda), busqueda)")
        ->execute([$id, $p['rubro'], $p['categoria'], $p['marca'], $p['nombre'], $p['contenido'], $p['unidad'], $p['unidades'], $p['color'], $p['capacidad'], texto_busqueda($p), ahora()]);
    $pdo->prepare('DELETE FROM fuentes WHERE producto_id = ? AND nombre = ?')->execute([$id, $d['comercio']]);
    $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url) VALUES (?,?,?)')->execute([$id, $d['comercio'], $d['url']]);
    asignar_canonicos($pdo, [$id]);
    return (array)producto($id);
}
/* Decide sola a qué producto pertenece. Devuelve: precio | unida | ficha | omitida */
function guardar_automatica(PDO $pdo, array $d, array $t): string {
    $com = comercio_id($pdo, $d['comercio'], $d['url'], $t['grupo']);
    $st = $pdo->prepare('SELECT * FROM ofertas WHERE comercio_id = ? AND (sku_comercio = ? OR (sku_comercio IS NULL AND url IN (?, ?))) ORDER BY sku_comercio IS NULL, id LIMIT 1');
    $st->execute([$com, $d['sku'], $d['url'], $d['url'] . '/']); $o = $st->fetch() ?: null;
    $pdo->beginTransaction();
    try {
        $actual = null; $id = $o ? (int)$o['id'] : 0;
        if ($o) {
            $s = $pdo->prepare('SELECT p.* FROM oferta_productos op JOIN productos p ON p.id = op.producto_id WHERE op.oferta_id = ?'); $s->execute([$id]); $ps = $s->fetchAll();
            // Lo que una persona rechazó o dejó como ambiguo no se vuelve a decidir solo
            if ($o['identidad'] === 'rechazada' || $o['identidad'] === 'ambigua') { $pdo->commit(); return 'omitida'; }
            if (count($ps) === 1 && $ps[0]['activo'] && in_array($o['identidad'], ['mismo_ean', 'revisada', 'automatica'], true)) $actual = $ps[0];
            if ($actual && ($o['titulo'] === $d['titulo'] || ($o['identidad'] !== 'automatica' && sin_contradiccion($d, $actual, 0.0)))) {
                $pdo->prepare('UPDATE ofertas SET titulo = ?, url = ?, sku_comercio = ?, actualizado = ? WHERE id = ?')->execute([$d['titulo'], $d['url'], $d['sku'], ahora(), $id]);
                anotar_precio($pdo, $id, $actual['id'], $d['precio']);
                $pdo->commit(); return 'precio';
            }
            $pdo->prepare('UPDATE ofertas SET titulo = ?, url = ?, ean = ?, marca = ?, sku_comercio = ?, precio_pendiente = NULL, actualizado = ? WHERE id = ?')->execute([$d['titulo'], $d['url'], $d['ean'] ?: null, $d['marca'] ?: null, $d['sku'], ahora(), $id]);
        } else {
            $pdo->prepare("INSERT INTO ofertas (tienda, grupo, comercio_id, sku_comercio, identidad, ean, titulo, marca, url, actualizado) VALUES (?,?,?,?,'automatica',?,?,?,?,?)")
                ->execute([$d['comercio'], $t['grupo'], $com, $d['sku'], $d['ean'] ?: null, $d['titulo'], $d['marca'] ?: null, $d['url'], ahora()]);
            $id = (int)$pdo->lastInsertId();
        }
        // Dos artículos distintos de una misma tienda no pueden ser la misma ficha
        $ocupada = function (string $pid) use ($pdo, $com, $id): bool {
            $s = $pdo->prepare("SELECT 1 FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id WHERE op.producto_id = ? AND o.comercio_id = ? AND o.id <> ? AND o.sku_comercio IS NOT NULL AND o.identidad IN ('mismo_ean','revisada','automatica') LIMIT 1");
            $s->execute([$pid, $com, $id]); return (bool)$s->fetchColumn();
        };
        $r = resolver($pdo, ['titulo' => $d['titulo'], 'marca' => $d['marca'], 'ean' => $d['ean']]);
        $p = null; $met = 'NEW_PRODUCT'; $conf = 1.0; $mot = 'Sin una coincidencia segura: quedó con ficha propia.'; $ident = 'automatica'; $res = 'unida';
        if ($r['nivel'] === 'variante' && !$ocupada($r['producto']['id'])) {
            $p = $r['producto']; $met = $r['metodo']; $conf = $r['confianza']; $mot = $r['motivo']; if ($met === 'EXACT_GTIN') $ident = 'mismo_ean';
        }
        if (!$p) {
            // Tiendas del mismo grupo suelen compartir código interno. Solo vale si además marca, medida y nombre no se contradicen
            $s = $pdo->prepare("SELECT p.* FROM ofertas o JOIN oferta_productos op ON op.oferta_id = o.id JOIN productos p ON p.id = op.producto_id AND p.activo = 1 WHERE o.grupo = ? AND o.sku_comercio = ? AND o.comercio_id <> ? AND o.identidad IN ('mismo_ean','revisada','automatica') LIMIT 1");
            $s->execute([$t['grupo'], $d['sku'], $com]); $x = $s->fetch();
            if ($x && $d['marca'] !== '' && sin_contradiccion($d, $x, 0.5) && !$ocupada($x['id'])) { $p = $x; $met = 'GROUP_SKU'; $conf = CONFIANZA['reglas']; $mot = 'Mismo código interno del grupo, sin diferencias de marca, medida ni nombre.'; }
        }
        if (!$p) {
            $p = ficha_de_tienda($pdo, $d, $t['prefijo'] . $d['sku']); $res = 'ficha';
            if (!$p['activo']) { $pdo->prepare("UPDATE ofertas SET identidad = 'rechazada' WHERE id = ?")->execute([$id]); $pdo->commit(); return 'omitida'; }
        }
        vincular_oferta($pdo, $id, $p['id'], $ident);
        anotar_precio($pdo, $id, $p['id'], $d['precio']);
        registrar_coincidencia($pdo, $id, $p, $conf, $met, 'CONFIRMED', $mot, $res === 'ficha' ? $r['candidatos'] : []);
        $pdo->commit();
        return $res;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}

/* ---------- Turnos de lectura ---------- */
function preparar_lecturas(PDO $pdo): void {
    $a = $pdo->prepare('INSERT IGNORE INTO tiendas_auto (clave, activa) VALUES (?, 0)');
    $b = $pdo->prepare('INSERT IGNORE INTO lecturas (tienda, coleccion, marca, rubro) VALUES (?,?,?,?)');
    foreach (TIENDAS_AUTO as $k => $_) { $a->execute([$k]); foreach (COLECCIONES_AUTO as $c => $rub) $b->execute([$k, $c, '', $rub]); }
}
/* Una lectura = una categoría, o una marca dentro de ella. La API entrega hasta 100 productos por consulta:
   cuando hay más, se piden otros órdenes y la categoría se divide por marca */
function ejecutar_lectura(PDO $pdo, array $l, array $t, float $hasta): array {
    $vistos = []; $marcas = []; $r = ['precio' => 0, 'unida' => 0, 'ficha' => 0, 'omitida' => 0]; $total = 0;
    foreach (ORDENES_AUTO as $i => $orden) {
        if ($i > 0) { if (count($vistos) >= $total || microtime(true) > $hasta) break; if (!isset($GLOBALS['USKU_RED'])) sleep(PAUSA_AUTO); }
        $x = consultar_catalogo($t, $l['coleccion'], $l['marca'], $orden); $total = $x['total'];
        foreach ($x['productos'] as $crudo) {
            if (!is_array($crudo) || !($d = publicacion_de_tienda($crudo, $t, $l['rubro'], $l['coleccion']))) { $r['omitida'] += $i === 0 ? 1 : 0; continue; }
            if (isset($vistos[$d['sku']])) continue;
            $vistos[$d['sku']] = 1; if ($d['marca'] !== '') $marcas[$d['marca']] = 1;
            $r[guardar_automatica($pdo, $d, $t)]++;
        }
        if (!$x['productos']) break;
    }
    $pdo->prepare('UPDATE comercios SET dias_vigencia = ? WHERE nombre = ? AND dias_vigencia IS NULL')->execute([DIAS_VIGENCIA_AUTO, $t['nombre']]);
    if ($l['marca'] === '' && count($vistos) < $total) {
        $b = $pdo->prepare('INSERT IGNORE INTO lecturas (tienda, coleccion, marca, rubro) VALUES (?,?,?,?)');
        foreach (array_keys($marcas) as $m) $b->execute([$l['tienda'], $l['coleccion'], (string)$m, $l['rubro']]);
    }
    $pdo->prepare('UPDATE lecturas SET ultima = ?, total = ?, leidos = ?, error = NULL WHERE id = ?')->execute([ahora(), $total, count($vistos), $l['id']]);
    return $r;
}
/* Avanza hasta agotar el tiempo. Devuelve lo hecho; se puede cortar en cualquier momento y sigue en la próxima */
function leer_ofertas(PDO $pdo, int $segundos, ?string $solo = null): array {
    $r = ['precio' => 0, 'unida' => 0, 'ficha' => 0, 'omitida' => 0, 'lecturas' => 0, 'error' => null, 'ocupado' => false];
    $candado = substr('usku_ofertas_' . $pdo->query('SELECT DATABASE()')->fetchColumn(), 0, 60);
    $st = $pdo->prepare('SELECT GET_LOCK(?, 0)'); $st->execute([$candado]);
    if ((int)$st->fetchColumn() !== 1) { $r['ocupado'] = true; return $r; }
    $hasta = microtime(true) + $segundos;
    try {
        preparar_lecturas($pdo);
        do {
            $sql = "SELECT l.*, a.politica FROM lecturas l JOIN tiendas_auto a ON a.clave = l.tienda WHERE a.activa = 1 AND (a.pausa IS NULL OR a.pausa < ?) AND (l.ultima IS NULL OR l.ultima < ?)" . ($solo ? ' AND l.tienda = ?' : '') . ' ORDER BY l.ultima IS NOT NULL, l.ultima, l.marca, l.id LIMIT 1';
            $st = $pdo->prepare($sql); $st->execute(array_merge([ahora(), date('Y-m-d H:i:s', time() - HORAS_ENTRE_LECTURAS * 3600)], $solo ? [$solo] : [])); $l = $st->fetch();
            if (!$l || !isset(TIENDAS_AUTO[$l['tienda']])) break;
            $t = TIENDAS_AUTO[$l['tienda']];
            try {
                if (!$l['politica'] || $l['politica'] < date('Y-m-d H:i:s', time() - 7 * 86400)) {
                    list($n, $b) = pedir_tienda($t['base'] . '/ai.txt');
                    if ($n !== 200) throw new TiendaNoDisponible("No se pudo leer la política de uso de la tienda (código $n).");
                    if (!politica_permite($b)) {
                        $r['error'] = $t['nombre'] . ' ya no autoriza la lectura automática en su política de uso. Se desactivó.';
                        $pdo->prepare('UPDATE tiendas_auto SET activa = 0, error = ? WHERE clave = ?')->execute([$r['error'], $l['tienda']]);
                        continue;
                    }
                    $pdo->prepare('UPDATE tiendas_auto SET politica = ? WHERE clave = ?')->execute([ahora(), $l['tienda']]);
                }
                foreach (ejecutar_lectura($pdo, $l, $t, $hasta) as $k => $n) $r[$k] += $n;
                $r['lecturas']++;
                $pdo->prepare('UPDATE tiendas_auto SET ultima = ?, fallos = 0, pausa = NULL, error = NULL WHERE clave = ?')->execute([ahora(), $l['tienda']]);
            } catch (TiendaNoDisponible $e) {
                // Espera cada vez más: 1 h, 4 h y luego un día. Nunca insiste
                $f = (int)$pdo->query('SELECT fallos FROM tiendas_auto WHERE clave = ' . $pdo->quote($l['tienda']))->fetchColumn() + 1;
                $pdo->prepare('UPDATE tiendas_auto SET fallos = ?, pausa = ?, error = ? WHERE clave = ?')->execute([$f, date('Y-m-d H:i:s', time() + ([1 => 3600, 2 => 14400][$f] ?? 86400)), mb_substr($e->getMessage(), 0, 500), $l['tienda']]);
                if ($f === 3) $r['error'] = $t['nombre'] . ': ' . $e->getMessage() . ' Se reintenta una vez al día.';
            } catch (RuntimeException $e) {
                if ($e instanceof PDOException) throw $e;
                $pdo->prepare('UPDATE lecturas SET ultima = ?, error = ? WHERE id = ?')->execute([ahora(), mb_substr($e->getMessage(), 0, 500), $l['id']]);
            }
            if (!isset($GLOBALS['USKU_RED'])) sleep(PAUSA_AUTO);
        } while (microtime(true) < $hasta);
    } finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$candado]); }
    return $r;
}
