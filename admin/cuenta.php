<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
$u = requerir_sesion();
$pdo = db();
$errores = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('accion') === 'clave') {
        $st = $pdo->prepare('SELECT pass_hash FROM usuarios WHERE id = ?'); $st->execute([$u['id']]);
        if (!password_verify((string)($_POST['actual'] ?? ''), (string)$st->fetchColumn())) $errores[] = 'La contraseña actual no es correcta.';
        elseif (mb_strlen((string)($_POST['nueva'] ?? '')) < 10) $errores[] = 'La nueva contraseña debe tener al menos 10 caracteres.';
        elseif ($_POST['nueva'] !== ($_POST['nueva2'] ?? '')) $errores[] = 'Las contraseñas nuevas no coinciden.';
        else {
            $pdo->prepare('UPDATE usuarios SET pass_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['nueva'], PASSWORD_DEFAULT), $u['id']]);
            registrar('usuario', (string)$u['id'], 'clave', 'Cambio de contraseña');
            aviso('Contraseña actualizada.'); redirigir('cuenta.php');
        }
    } elseif (post('accion') === 'invitar') {
        $email = mb_strtolower(post('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || post('nombre') === '') $errores[] = 'Indica nombre y un correo válido.';
        elseif (mb_strlen((string)($_POST['clave'] ?? '')) < 10) $errores[] = 'La contraseña inicial debe tener al menos 10 caracteres.';
        else {
            try {
                $pdo->prepare('INSERT INTO usuarios (email, nombre, pass_hash, creado) VALUES (?,?,?,?)')->execute([$email, post('nombre'), password_hash((string)$_POST['clave'], PASSWORD_DEFAULT), ahora()]);
                registrar('usuario', $email, 'crear', 'Nuevo usuario del panel', null, ['email' => $email, 'nombre' => post('nombre')]);
                aviso('Usuario creado. Entrégale la contraseña inicial por un canal privado y pídele cambiarla.'); redirigir('cuenta.php');
            } catch (PDOException $e) { $errores[] = 'Ya existe un usuario con ese correo.'; }
        }
    } elseif (post('accion') === 'quitar' && (int)post('uid') !== (int)$u['id']) {
        $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([(int)post('uid')]);
        registrar('usuario', post('uid'), 'borrar', 'Acceso retirado');
        aviso('Acceso retirado.'); redirigir('cuenta.php');
    }
}
$usuarios = $pdo->query('SELECT id, nombre, email, creado FROM usuarios ORDER BY id')->fetchAll();
cabecera('Cuenta', $u, 'cuenta');
?>
<h1>Cuenta</h1>
<?php if ($errores): ?><div class="alert" role="alert"><?php foreach ($errores as $e) echo '<p>' . h($e) . '</p>'; ?></div><?php endif; ?>
<div class="grid2">
  <form method="post" class="form card"><?= csrf_campo() ?><input type="hidden" name="accion" value="clave">
    <h2>Cambiar mi contraseña</h2>
    <label>Contraseña actual <input type="password" name="actual" autocomplete="current-password" required></label>
    <label>Nueva (mínimo 10) <input type="password" name="nueva" minlength="10" autocomplete="new-password" required></label>
    <label>Repite la nueva <input type="password" name="nueva2" minlength="10" autocomplete="new-password" required></label>
    <button class="u-btn">Cambiar contraseña</button>
  </form>
  <div class="card">
    <h2>Personas con acceso</h2>
    <table class="tbl"><tbody><?php foreach ($usuarios as $x): ?><tr><td><b><?= h($x['nombre']) ?></b><br><span class="muted small"><?= h($x['email']) ?></span></td><td><?php if ((int)$x['id'] !== (int)$u['id']): ?><form method="post" class="inline" onsubmit="return confirm('¿Quitar el acceso?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="quitar"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>"><button class="linkbtn">Quitar</button></form><?php else: ?><span class="muted small">Tú</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
    <form method="post" class="form"><?= csrf_campo() ?><input type="hidden" name="accion" value="invitar">
      <h3>Agregar persona</h3>
      <label>Nombre <input name="nombre" required></label>
      <label>Correo <input name="email" type="email" required></label>
      <label>Contraseña inicial <input name="clave" type="password" minlength="10" autocomplete="new-password" required></label>
      <button class="u-btn u-btn--line">Agregar</button>
    </form>
  </div>
</div>
<?php pie();
