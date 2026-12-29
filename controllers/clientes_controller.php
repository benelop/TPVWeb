<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';

$esAjax = (($_POST['ajax'] ?? '') === '1');

if ($esAjax) {
    // Desde el TPV un cajero con permiso 'tpv' también puede dar de alta un cliente rápido
    if (!isset($_SESSION['usuario_id']) || (!tienePermiso($pdo, 'clientes') && !tienePermiso($pdo, 'tpv'))) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes permiso para registrar clientes.']);
        exit;
    }
} else {
    requerirPermisoControlador($pdo, 'clientes');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $nombre         = trim($_POST['nombre'] ?? '');
        $identificacion = trim($_POST['identificacion'] ?? '');
        $telefono       = trim($_POST['telefono'] ?? '');
        $correo         = trim($_POST['correo'] ?? '');

        if ($nombre === '') {
            if ($esAjax) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => 'El nombre del cliente es obligatorio.']);
                exit;
            }
            header('Location: ../views/clientes.php?error=nombre_requerido');
            exit;
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO clientes (nombre, identificacion, telefono, correo)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$nombre, $identificacion ?: null, $telefono ?: null, $correo ?: null]);
            $nuevoId = (int)$pdo->lastInsertId();

            if ($esAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'ok' => true,
                    'cliente' => [
                        'id' => $nuevoId,
                        'nombre' => $nombre
                    ]
                ]);
                exit;
            }

            header('Location: ../views/clientes.php?msg=creado');
        } catch (PDOException $e) {
            if ($esAjax) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => 'No se pudo registrar el cliente (posible identificación duplicada).']);
                exit;
            }
            header('Location: ../views/clientes.php?error=duplicado');
        }
        exit;
    }

    if ($accion === 'editar') {
        $id             = (int)($_POST['id'] ?? 0);
        $nombre         = trim($_POST['nombre'] ?? '');
        $identificacion = trim($_POST['identificacion'] ?? '');
        $telefono       = trim($_POST['telefono'] ?? '');
        $correo         = trim($_POST['correo'] ?? '');

        if ($id > 0 && $nombre !== '') {
            try {
                $stmt = $pdo->prepare("
                    UPDATE clientes
                    SET nombre = ?, identificacion = ?, telefono = ?, correo = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nombre, $identificacion ?: null, $telefono ?: null, $correo ?: null, $id]);
                header('Location: ../views/clientes.php?msg=actualizado');
            } catch (PDOException $e) {
                header('Location: ../views/clientes.php?error=duplicado');
            }
            exit;
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === 1) {
            header('Location: ../views/clientes.php?error=consumidor_final');
            exit;
        }

        try {
            $stmt = $pdo->prepare("DELETE FROM clientes WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: ../views/clientes.php?msg=eliminado');
        } catch (PDOException $e) {
            header('Location: ../views/clientes.php?error=en_uso');
        }
        exit;
    }
}

header('Location: ../views/clientes.php');
exit;
