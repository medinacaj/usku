<?php
declare(strict_types=1);
require __DIR__ . '/_layout.php';
iniciar_sesion();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $_SESSION = [];
    session_destroy();
}
redirigir('login.php');
