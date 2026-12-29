<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'proveedores');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $nombre   = trim($_POST['nombre'] ?? '');
        $ruc      = trim($_POST['identificacion_fiscal'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo   = trim($_POST['correo'] ?? '');
        $dir      = trim($_POST['direccion'] ?? '');

        try {
            $stmt = $pdo->prepare("INSERT INTO proveedores (nombre, identificacion_fiscal, telefono, correo, direccion) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$nombre, $ruc ?: null, $telefono, $correo, $dir]);
            header('Location: ../views/proveedores.php?msg=creado');
        } catch (PDOException $e) {
            header('Location: ../views/proveedores.php?error=duplicado');
        }
        exit;
    }

    if ($accion === 'editar') {
        $id       = (int)($_POST['id'] ?? 0);
        $nombre   = trim($_POST['nombre'] ?? '');
        $ruc      = trim($_POST['identificacion_fiscal'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo   = trim($_POST['correo'] ?? '');
        $dir      = trim($_POST['direccion'] ?? '');

        if ($id > 0 && $nombre !== '') {
            try {
                $stmt = $pdo->prepare("
                    UPDATE proveedores
                    SET nombre = ?, identificacion_fiscal = ?, telefono = ?, correo = ?, direccion = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nombre, $ruc ?: null, $telefono, $correo, $dir, $id]);
                header('Location: ../views/proveedores.php?msg=actualizado');
            } catch (PDOException $e) {
                header('Location: ../views/proveedores.php?error=duplicado');
            }
            exit;
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM proveedores WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: ../views/proveedores.php?msg=eliminado');
        } catch (PDOException $e) {
            // Si ya tiene compras asociadas, MySQL protege la integridad referencial
            header('Location: ../views/proveedores.php?error=en_uso');
        }
        exit;
    }
}

header('Location: ../views/proveedores.php');
exit;
