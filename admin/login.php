<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
iniciar_sesion();
if (usuario_actual()) redirigir('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
    if ($_SESSION['intentos'] > 5) sleep(min(10, $_SESSION['intentos'] - 5));
    $st = db()->prepare('SELECT id, pass_hash FROM usuarios WHERE email = ?');
    $st->execute([mb_strtolower(post('email'))]);
    $row = $st->fetch();
    if ($row && password_verify((string)($_POST['clave'] ?? ''), $row['pass_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['id'];
        $_SESSION['intentos'] = 0;
        if (password_needs_rehash($row['pass_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE usuarios SET pass_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['clave'], PASSWORD_DEFAULT), $row['id']]);
        }
        redirigir('index.php');
    }
    $error = 'Correo o contraseña incorrectos.';
}
cabecera('Entrar', null);
?>
<section class="login">
  <h1>Entrar al panel</h1>
  <?php if ($error): ?><div class="alert" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <label>Correo <input name="email" type="email" autocomplete="username" required value="<?= h(post('email')) ?>"></label>
    <label>Contraseña <input name="clave" type="password" autocomplete="current-password" required></label>
    <button class="u-btn">Entrar</button>
  </form>
  <p class="muted small">¿Olvidaste la contraseña? Revisa la sección «Recuperar acceso» de la guía.</p>
</section>
<?php pie();
