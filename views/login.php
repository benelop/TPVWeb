<?php
session_start();
// Si ya inició sesión, lo mandamos al panel principal
if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php');
    exit;
}
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center vh-100">

<div class="card shadow-sm p-4" style="width: 100%; max-width: 380px;">
    <h3 class="text-center fw-bold mb-1">TPVWeb</h3>
    <p class="text-center text-muted mb-4">Inicia sesión para continuar</p>

    <?php if ($error === 'inactivo'): ?>
        <div class="alert alert-warning py-2 text-center">Tu usuario ha sido desactivado. Contacta al administrador.</div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger py-2 text-center">Usuario o contraseña incorrectos.</div>
    <?php endif; ?>

    <form action="../controllers/auth.php" method="POST">
        <div class="mb-3">
            <label class="form-label">Usuario</label>
            <input type="text" name="usuario" class="form-control" required autofocus>
        </div>
        <div class="mb-3">
            <label class="form-label">Contraseña</label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">Entrar</button>
    </form>
</div>

</body>
</html>
