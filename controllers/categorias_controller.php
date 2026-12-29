<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'categorias');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $nombre      = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');

        if ($nombre !== '') {
            try {
                $stmt = $pdo->prepare("INSERT INTO categorias (nombre, descripcion) VALUES (?, ?)");
                $stmt->execute([$nombre, $descripcion ?: null]);
                header('Location: ../views/categorias.php?msg=creado');
            } catch (PDOException $e) {
                header('Location: ../views/categorias.php?error=duplicado');
            }
            exit;
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM categorias WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: ../views/categorias.php?msg=eliminado');
        } catch (PDOException $e) {
            // MySQL impide borrar si ya hay productos usando esta categoría
            header('Location: ../views/categorias.php?error=en_uso');
        }
        exit;
    }
}

header('Location: ../views/categorias.php');
exit;
