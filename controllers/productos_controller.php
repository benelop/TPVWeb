<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'productos');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $id_categoria    = (int)($_POST['id_categoria'] ?? 1);
        $codigo_barras   = trim($_POST['codigo_barras'] ?? '');
        $nombre          = trim($_POST['nombre'] ?? '');
        $moneda          = ($_POST['moneda'] ?? 'NIO') === 'USD' ? 'USD' : 'NIO';
        $costo_promedio  = (float)($_POST['costo_promedio'] ?? 0);
        $margen_ganancia = (float)($_POST['margen_ganancia'] ?? 0);
        $precio_venta    = (float)($_POST['precio_venta'] ?? 0);
        $stock_minimo    = (float)($_POST['stock_minimo'] ?? 5);

        try {
            $stmt = $pdo->prepare("
                INSERT INTO productos (id_categoria, codigo_barras, nombre, moneda, costo_promedio, margen_ganancia, precio_venta, stock_minimo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$id_categoria, $codigo_barras, $nombre, $moneda, $costo_promedio, $margen_ganancia, $precio_venta, $stock_minimo]);
            header('Location: ../views/productos.php?msg=creado');
        } catch (PDOException $e) {
            header('Location: ../views/productos.php?error=duplicado');
        }
        exit;
    }

    if ($accion === 'editar') {
        $id              = (int)($_POST['id'] ?? 0);
        $id_categoria    = (int)($_POST['id_categoria'] ?? 1);
        $codigo_barras   = trim($_POST['codigo_barras'] ?? '');
        $nombre          = trim($_POST['nombre'] ?? '');
        $moneda          = ($_POST['moneda'] ?? 'NIO') === 'USD' ? 'USD' : 'NIO';
        $costo_promedio  = (float)($_POST['costo_promedio'] ?? 0);
        $margen_ganancia = (float)($_POST['margen_ganancia'] ?? 0);
        $precio_venta    = (float)($_POST['precio_venta'] ?? 0);
        $stock_minimo    = (float)($_POST['stock_minimo'] ?? 5);

        if ($id <= 0) {
            header('Location: ../views/productos.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE productos
                SET id_categoria = ?, codigo_barras = ?, nombre = ?, moneda = ?,
                    costo_promedio = ?, margen_ganancia = ?, precio_venta = ?, stock_minimo = ?
                WHERE id = ?
            ");
            $stmt->execute([$id_categoria, $codigo_barras, $nombre, $moneda, $costo_promedio, $margen_ganancia, $precio_venta, $stock_minimo, $id]);
            header('Location: ../views/productos.php?msg=actualizado');
        } catch (PDOException $e) {
            header('Location: ../views/productos.php?error=duplicado&editar=' . $id);
        }
        exit;
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM productos WHERE id = ?");
            $stmt->execute([$id]);
            header('Location: ../views/productos.php?msg=eliminado');
        } catch (PDOException $e) {
            header('Location: ../views/productos.php?error=en_uso');
        }
        exit;
    }
}

header('Location: ../views/productos.php');
exit;