<?php
/* USKU · cambios de estructura de la base. Solo agrega: nunca borra datos.
   Se ejecuta solo la primera vez que alguien abre el sitio después de actualizar. */
declare(strict_types=1);

const ESQUEMA = 7;

function esquema_actual(PDO $pdo): int {
    try {
        return (int)$pdo->query("SELECT valor FROM ajustes WHERE clave = 'esquema'")->fetchColumn();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') return 3; // la tabla ajustes nació en la versión 0.4
        throw $e;
    }
}

function migrar(PDO $pdo): void {
    if (esquema_actual($pdo) >= ESQUEMA) return;
    // Un solo proceso migra; los demás esperan
    $candado = 'usku_migrar_' . $pdo->query('SELECT DATABASE()')->fetchColumn();
    $st = $pdo->prepare('SELECT GET_LOCK(?, 60)');
    $st->execute([substr($candado, 0, 60)]);
    if ((int)$st->fetchColumn() !== 1) throw new RuntimeException('La base se está actualizando. Recarga en un minuto.');
    try {
        if (esquema_actual($pdo) < 4) migrar_4($pdo);
        if (esquema_actual($pdo) < 5) migrar_5($pdo);
        if (esquema_actual($pdo) < 6) migrar_6($pdo);
        if (esquema_actual($pdo) < 7) migrar_7($pdo);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([substr($candado, 0, 60)]);
    }
}

function esquema_tiene(PDO $pdo, string $tabla, string $que, string $nombre): bool {
    $vista = $que === 'columna' ? 'COLUMNS' : 'STATISTICS';
    $campo = $que === 'columna' ? 'COLUMN_NAME' : 'INDEX_NAME';
    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.$vista WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND $campo = ?");
    $st->execute([$tabla, $nombre]);
    return (int)$st->fetchColumn() > 0;
}

function migrar_4(PDO $pdo): void {
    $tiene = function (string $tabla, string $que, string $nombre) use ($pdo): bool { return esquema_tiene($pdo, $tabla, $que, $nombre); };
    $columnas = [
        'nombre' => 'VARCHAR(160) NULL AFTER marca',
        'rubro' => "VARCHAR(60) NOT NULL DEFAULT 'Por clasificar' AFTER id",
        'origen' => "VARCHAR(12) NOT NULL DEFAULT 'manual'",
        'busqueda' => "VARCHAR(500) NOT NULL DEFAULT ''",
    ];
    // Paso a paso y con revisión previa: si el hosting corta a la mitad, al recargar continúa
    foreach ($columnas as $c => $def) if (!$tiene('productos', 'columna', $c)) $pdo->exec("ALTER TABLE productos ADD COLUMN $c $def");
    $pdo->exec('ALTER TABLE productos MODIFY contenido INT UNSIGNED NULL, MODIFY unidad VARCHAR(3) NULL');
    $indices = [
        'k_rubro' => 'INDEX k_rubro (activo, rubro, categoria)',
        'k_marca' => 'INDEX k_marca (marca)',
        'k_origen' => 'INDEX k_origen (origen, activo)',
        'ft_busqueda' => 'FULLTEXT INDEX ft_busqueda (busqueda)',
    ];
    foreach ($indices as $i => $def) if (!$tiene('productos', 'índice', $i)) $pdo->exec("ALTER TABLE productos ADD $def");
    $up = $pdo->prepare('UPDATE productos SET rubro = ?, busqueda = ? WHERE id = ?');
    foreach ($pdo->query("SELECT * FROM productos WHERE busqueda = ''")->fetchAll() as $p) {
        $p['rubro'] = rubro_de_categoria($p['categoria']);
        $up->execute([$p['rubro'], texto_busqueda($p), $p['id']]);
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS ajustes (clave VARCHAR(40) PRIMARY KEY, valor VARCHAR(500) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    guardar_ajuste($pdo, 'esquema', '4');
}

/* 0.5: ID canónico, variantes, comercios, publicaciones en revisión y registro de coincidencias */
function migrar_5(PDO $pdo): void {
    @set_time_limit(300);
    $fin = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS canonicos (id CHAR(36) PRIMARY KEY, clave CHAR(40) NOT NULL UNIQUE, marca VARCHAR(80) NOT NULL, modelo VARCHAR(80) NULL, nombre VARCHAR(255) NOT NULL,
        categoria VARCHAR(40) NOT NULL, descripcion TEXT NULL, creado DATETIME NOT NULL, actualizado DATETIME NOT NULL$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS comercios (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE, dominio VARCHAR(255) NOT NULL DEFAULT '', grupo VARCHAR(120) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1, creado DATETIME NOT NULL$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS coincidencias (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, oferta_id INT UNSIGNED NOT NULL, producto_id VARCHAR(20) NULL, canonico_id CHAR(36) NULL,
        confianza DECIMAL(5,4) NOT NULL, metodo VARCHAR(30) NOT NULL, estado VARCHAR(20) NOT NULL, detalle TEXT NULL, usuario_nombre VARCHAR(120) NOT NULL, fecha DATETIME NOT NULL,
        KEY k_oferta (oferta_id, id), CONSTRAINT fk_coin_oferta FOREIGN KEY (oferta_id) REFERENCES ofertas(id) ON DELETE CASCADE$fin");
    $columnas = [
        ['productos', 'modelo', 'VARCHAR(80) NULL'], ['productos', 'color', 'VARCHAR(40) NULL'], ['productos', 'capacidad', 'VARCHAR(20) NULL'],
        ['productos', 'canonico_id', 'CHAR(36) NULL'], ['productos', 'variante_id', 'CHAR(36) NULL'],
        ['ofertas', 'comercio_id', 'INT UNSIGNED NULL'], ['ofertas', 'sku_comercio', 'VARCHAR(100) NULL'], ['ofertas', 'marca', 'VARCHAR(80) NULL'], ['ofertas', 'precio_pendiente', 'TEXT NULL'],
    ];
    foreach ($columnas as $c) if (!esquema_tiene($pdo, $c[0], 'columna', $c[1])) $pdo->exec("ALTER TABLE {$c[0]} ADD COLUMN {$c[1]} {$c[2]}");
    $indices = [
        ['productos', 'k_canonico', 'INDEX k_canonico (canonico_id)'], ['productos', 'uq_variante', 'UNIQUE INDEX uq_variante (variante_id)'],
        ['ofertas', 'k_comercio', 'INDEX k_comercio (comercio_id, sku_comercio)'], ['ofertas', 'k_url', 'INDEX k_url (url(180))'], ['ofertas', 'k_identidad', 'INDEX k_identidad (identidad)'],
    ];
    foreach ($indices as $i) if (!esquema_tiene($pdo, $i[0], 'índice', $i[1])) $pdo->exec("ALTER TABLE {$i[0]} ADD {$i[2]}");
    completar_comercios($pdo);
    asignar_canonicos($pdo);
    guardar_ajuste($pdo, 'esquema', '5');
}

/* 0.6: lectura automática de ofertas */
function migrar_6(PDO $pdo): void {
    $fin = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS tiendas_auto (clave VARCHAR(20) PRIMARY KEY, activa TINYINT(1) NOT NULL DEFAULT 0, ultima DATETIME NULL, politica DATETIME NULL, pausa DATETIME NULL, fallos INT NOT NULL DEFAULT 0, error VARCHAR(500) NULL$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lecturas (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tienda VARCHAR(20) NOT NULL, rama VARCHAR(60) NOT NULL, pagina INT NOT NULL DEFAULT 1, coleccion VARCHAR(20) NOT NULL DEFAULT '',
        leidos INT NOT NULL DEFAULT 0, ultima DATETIME NULL, error VARCHAR(500) NULL, UNIQUE KEY uq_lectura (tienda, rama)$fin");
    if (!esquema_tiene($pdo, 'comercios', 'columna', 'dias_vigencia')) $pdo->exec('ALTER TABLE comercios ADD COLUMN dias_vigencia INT NULL');
    if (!esquema_tiene($pdo, 'ofertas', 'índice', 'k_grupo_titulo')) $pdo->exec('ALTER TABLE ofertas ADD INDEX k_grupo_titulo (titulo(80)), ADD INDEX k_sku (sku_comercio)');
    if (!esquema_tiene($pdo, 'precios', 'índice', 'k_oferta_fecha')) $pdo->exec('ALTER TABLE precios ADD INDEX k_oferta_fecha (oferta_id, capturado)');
    preparar_lecturas($pdo);
    guardar_ajuste($pdo, 'esquema', '6');
}

/* 0.12: ofertas de socios y por cantidad, junto al precio de una unidad */
function migrar_7(PDO $pdo): void {
    if (!esquema_tiene($pdo, 'precios', 'columna', 'promos')) $pdo->exec('ALTER TABLE precios ADD COLUMN promos VARCHAR(600) NULL');
    preparar_lecturas($pdo);
    guardar_ajuste($pdo, 'esquema', '7');
}

function guardar_ajuste(PDO $pdo, string $clave, string $valor): void {
    $pdo->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')->execute([$clave, $valor]);
}
function ajuste(string $clave): ?string {
    $st = db()->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $st->execute([$clave]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}
