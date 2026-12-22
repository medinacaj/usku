<?php
/* USKU · instalador. Se bloquea solo una vez creado inc/config.php */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$cfgFile = __DIR__ . '/inc/config.php';
$instalado = is_file($cfgFile);
$errores = [];
$ok = false;
$v = ['db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'nombre' => '', 'email' => ''];

if (!$instalado && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = post($k);
    $pass = (string)($_POST['db_pass'] ?? '');
    $clave = (string)($_POST['clave'] ?? '');
    if ($v['db_name'] === '' || $v['db_user'] === '') $errores[] = 'Completa el nombre de la base de datos y su usuario.';
    if ($v['nombre'] === '') $errores[] = 'Escribe tu nombre.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo del administrador no es válido.';
    if (mb_strlen($clave) < 10) $errores[] = 'La contraseña del panel debe tener al menos 10 caracteres.';
    if ($clave !== (string)($_POST['clave2'] ?? '')) $errores[] = 'Las contraseñas del panel no coinciden.';
    if (!is_writable(__DIR__ . '/inc')) $errores[] = 'La carpeta inc no permite escribir. En el Administrador de archivos, dale permisos 755.';

    if (!$errores) {
        try {
            $pdo = db_connect($v['db_host'], $v['db_name'], $v['db_user'], $pass);
        } catch (Throwable $e) {
            $errores[] = 'No se pudo conectar a la base de datos. Revisa el nombre, el usuario, la contraseña y que el usuario esté asignado a la base en cPanel. Detalle: ' . $e->getMessage();
        }
    }
    if (!$errores) {
        try {
            foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/inc/schema.sql')))) as $sql) $pdo->exec($sql);
            migrar($pdo);
            if ((int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn() === 0) {
                $pdo->beginTransaction();
                cargar_semilla($pdo);
                completar_comercios($pdo);
                asignar_canonicos($pdo);
                $pdo->commit();
            }
            $st = $pdo->prepare('INSERT INTO usuarios (email, nombre, pass_hash, creado) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), pass_hash = VALUES(pass_hash)');
            $st->execute([mb_strtolower($v['email']), $v['nombre'], password_hash($clave, PASSWORD_DEFAULT), ahora()]);
            $cfg = "<?php\n// Generado por install.php el " . ahora() . ". No compartas este archivo.\nreturn " . var_export([
                'db_host' => $v['db_host'], 'db_name' => $v['db_name'], 'db_user' => $v['db_user'], 'db_pass' => $pass,
            ], true) . ";\n";
            if (file_put_contents($cfgFile, $cfg, LOCK_EX) === false) throw new RuntimeException('No se pudo escribir inc/config.php.');
            @chmod($cfgFile, 0640);
            $ok = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'La instalación se detuvo: ' . $e->getMessage();
        }
    }
}

function cargar_semilla(PDO $pdo): void {
    $s = json_decode(file_get_contents(__DIR__ . '/inc/seed.json'), true);
    $now = ahora();
    $ip = $pdo->prepare('INSERT INTO productos (id, categoria, marca, grasa, linea, lactosa, sabor, contenido, unidad, unidades, envase, envase_candidato, ean, estado_ean, pack_tienda, activo, actualizado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)');
    $if = $pdo->prepare('INSERT INTO fuentes (producto_id, nombre, url, orden) VALUES (?,?,?,?)');
    foreach ($s['catalogo'] as $p) {
        $ip->execute([$p['id'], 'leche', $p['marca'], $p['grasa'], $p['linea'], $p['lactosa'] ? 1 : 0, $p['sabor'] ?? null, $p['ml'], 'ml', $p['unidades'], $p['envase'] ?? null, $p['envaseCandidato'] ?? null, $p['ean'] ?? null, $p['estadoEan'] ?? null, !empty($p['packTienda']) ? 1 : 0, $now]);
        $pdo->prepare('UPDATE productos SET rubro = ?, busqueda = ? WHERE id = ?')->execute(['Lácteos y huevos', texto_busqueda(['categoria' => 'leche', 'contenido' => $p['ml'], 'unidad' => 'ml'] + $p), $p['id']]);
        foreach ($p['fuentes'] as $i => $f) $if->execute([$p['id'], $f['nombre'], $f['url'], $i]);
    }
    $io = $pdo->prepare('INSERT INTO ofertas (tienda, grupo, identidad, ean, titulo, url, nota, actualizado) VALUES (?,?,?,?,?,?,?,?)');
    $iop = $pdo->prepare('INSERT INTO oferta_productos (oferta_id, producto_id) VALUES (?,?)');
    foreach ($s['observaciones'] as $o) {
        $io->execute([$o['tienda'], $o['grupo'], $o['identidad'], $o['ean'] ?? null, $o['titulo'], $o['url'], $o['nota'] ?? null, $now]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($o['para'] as $pid) $iop->execute([$oid, $pid]);
    }
    $ir = $pdo->prepare('INSERT INTO referencias_externas (ean, descripcion, url) VALUES (?,?,?)');
    foreach ($s['fueraDeRecuento'] as $r) $ir->execute([$r['ean'], $r['descripcion'], $r['url']]);
    $pdo->prepare('INSERT INTO historial (usuario_id, usuario_nombre, entidad, entidad_id, accion, motivo, fecha) VALUES (NULL, "Instalador", "sistema", "piloto", "carga", ?, ?)')
        ->execute(['Carga inicial: 20 presentaciones y 9 observaciones del piloto Chile (evidencia al 19 dic 2026).', $now]);
}
?><!doctype html>
<html lang="es-CL"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Instalar USKU</title><link rel="icon" href="assets/marca/USKU-Icono.svg"><link rel="stylesheet" href="assets/ui/usku.css"><link rel="stylesheet" href="assets/css/admin.css"></head>
<body class="usku"><main class="install">
<img class="u-sign" src="assets/marca/USKU-Logo.svg" alt="USKU">
<?php if ($instalado && !$ok): ?>
  <h1>USKU ya está instalado</h1>
  <p>Por seguridad, el instalador no vuelve a ejecutarse. Puedes borrar <b>install.php</b> desde el Administrador de archivos.</p>
  <p class="btns"><a class="u-btn" href="./">Ir al sitio</a> <a class="u-btn u-btn--line" href="admin/">Ir al panel</a></p>
<?php elseif ($ok): ?>
  <h1>Instalación lista</h1>
  <p>Se crearon las tablas, se cargaron las 20 presentaciones del piloto y tu cuenta de administrador. Para sumar miles de productos, entra al panel y abre <b>Carga masiva</b>.</p>
  <div class="note"><b>Último paso:</b> borra el archivo <b>install.php</b> desde el Administrador de archivos de cPanel.</div>
  <p class="btns"><a class="u-btn" href="admin/">Entrar al panel</a> <a class="u-btn u-btn--line" href="./">Ver el sitio</a></p>
<?php else: ?>
  <h1>Instalar USKU</h1>
  <p class="muted">Necesitas los datos de la base de datos MySQL que creaste en cPanel. Si no la tienes, sigue el paso 2 de la guía.</p>
  <?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <fieldset><legend>1. Base de datos</legend>
      <label>Servidor <input name="db_host" value="<?= h($v['db_host']) ?>" required><small>Casi siempre es <code>localhost</code>.</small></label>
      <label>Nombre de la base <input name="db_name" value="<?= h($v['db_name']) ?>" required placeholder="usuario_usku"><small>En cPanel aparece con un prefijo, por ejemplo <code>micuenta_usku</code>.</small></label>
      <label>Usuario de la base <input name="db_user" value="<?= h($v['db_user']) ?>" required placeholder="micuenta_admin"></label>
      <label>Contraseña de la base <input name="db_pass" type="password"></label>
    </fieldset>
    <fieldset><legend>2. Tu cuenta del panel</legend>
      <label>Tu nombre <input name="nombre" value="<?= h($v['nombre']) ?>" required></label>
      <label>Correo <input name="email" type="email" value="<?= h($v['email']) ?>" required></label>
      <label>Contraseña (mínimo 10 caracteres) <input name="clave" type="password" minlength="10" required></label>
      <label>Repite la contraseña <input name="clave2" type="password" minlength="10" required></label>
    </fieldset>
    <button class="u-btn">Instalar</button>
  </form>
<?php endif; ?>
</main></body></html>
