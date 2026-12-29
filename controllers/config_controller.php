<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['moneda'])) {
    $moneda = $_POST['moneda'];

    if ($moneda === 'USD') {
        $codigo  = 'USD';
        $simbolo = '$';
    } else {
        $codigo  = 'NIO';
        $simbolo = 'C$';
    }

    $stmt = $pdo->prepare("UPDATE configuracion SET moneda_codigo = ?, moneda_simbolo = ? WHERE id = 1");
    $stmt->execute([$codigo, $simbolo]);
}

// Regresa a la misma página donde estaba el usuario
$volver = $_SERVER['HTTP_REFERER'] ?? '../views/dashboard.php';
header("Location: $volver");
exit;
