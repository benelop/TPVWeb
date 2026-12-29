<?php
require_once __DIR__ . '/permisos.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_validar(bool $esJson = false): void
{
    $esperado = (string)($_SESSION['csrf_token'] ?? '');
    $recibido = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    if ($esperado === '' || $recibido === '' || !hash_equals($esperado, $recibido)) {
        http_response_code(403);
        if ($esJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido o expirado. Recarga la página.']);
            exit;
        }
        exit('Token de seguridad inválido o expirado. Recarga la página e intenta nuevamente.');
    }
}

function requerirPermisoControlador(PDO $pdo, string $modulo, bool $esJson = false): void
{
    if (!isset($_SESSION['usuario_id'])) {
        http_response_code(401);
        if ($esJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Sesión expirada. Inicia sesión nuevamente.']);
            exit;
        }
        header('Location: ../views/login.php');
        exit;
    }

    $stmt = $pdo->prepare("SELECT rol, activo FROM usuarios WHERE id = ?");
    $stmt->execute([(int)$_SESSION['usuario_id']]);
    $u = $stmt->fetch();

    if (!$u || (int)$u['activo'] !== 1) {
        session_destroy();
        http_response_code(401);
        if ($esJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Usuario inactivo.']);
            exit;
        }
        header('Location: ../views/login.php?error=inactivo');
        exit;
    }

    $_SESSION['usuario_rol'] = $u['rol'];

    if (!tienePermiso($pdo, $modulo, $u['rol'])) {
        http_response_code(403);
        if ($esJson) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'No tienes permiso para realizar esta acción.']);
            exit;
        }
        header('Location: ../views/dashboard.php?error=sin_permiso');
        exit;
    }
}
