<?php
/* USKU · cambios de estructura de la base. Solo agrega: nunca borra datos.
   Se ejecuta solo la primera vez que alguien abre el sitio después de actualizar. */
declare(strict_types=1);

const ESQUEMA = 4;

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
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([substr($candado, 0, 60)]);
    }
}

function migrar_4(PDO $pdo): void {
    $tiene = function (string $tabla, string $que, string $nombre) use ($pdo): bool {
        $vista = $que === 'columna' ? 'COLUMNS' : 'STATISTICS';
        $campo = $que === 'columna' ? 'COLUMN_NAME' : 'INDEX_NAME';
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.$vista WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND $campo = ?");
        $st->execute([$tabla, $nombre]);
        return (int)$st->fetchColumn() > 0;
    };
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

function guardar_ajuste(PDO $pdo, string $clave, string $valor): void {
    $pdo->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')->execute([$clave, $valor]);
}
function ajuste(string $clave): ?string {
    $st = db()->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $st->execute([$clave]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}
