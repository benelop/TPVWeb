<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'compras');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_compra   = (int)($_POST['id_compra'] ?? 0);
    $monto       = (float)($_POST['monto'] ?? 0);
    $metodo_pago = in_array($_POST['metodo_pago'] ?? '', ['EFECTIVO', 'TRANSFERENCIA', 'CHEQUE', 'TARJETA'])
                   ? $_POST['metodo_pago']
                   : 'EFECTIVO';
    $referencia  = trim($_POST['referencia'] ?? '');
    $id_usuario  = (int)$_SESSION['usuario_id'];

    if ($id_compra <= 0 || $monto <= 0) {
        header('Location: ../views/compras.php?error=abono');
        exit;
    }

    // Verificar que el usuario de la sesión aún exista y esté activo
    $stmtChkUser = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND activo = 1");
    $stmtChkUser->execute([$id_usuario]);
    if (!$stmtChkUser->fetch()) {
        session_destroy();
        header('Location: ../views/login.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Bloquear la compra para verificar saldo real
        $stmtCompra = $pdo->prepare("SELECT total, estado FROM compras WHERE id = ? FOR UPDATE");
        $stmtCompra->execute([$id_compra]);
        $compra = $stmtCompra->fetch();

        if (!$compra || $compra['estado'] === 'PAGADA') {
            throw new Exception('La compra no existe o ya está cancelada.');
        }

        $stmtPagado = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos_proveedores WHERE id_compra = ?");
        $stmtPagado->execute([$id_compra]);
        $totalPagado = (float)$stmtPagado->fetchColumn();
        $saldoActual = round((float)$compra['total'] - $totalPagado, 2);

        if ($monto > $saldoActual) {
            throw new Exception('El monto supera el saldo pendiente.');
        }

        // 1. Guardar el abono o cancelación
        $stmtPago = $pdo->prepare("
            INSERT INTO pagos_proveedores (id_compra, id_usuario, monto, metodo_pago, referencia)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtPago->execute([$id_compra, $id_usuario, $monto, $metodo_pago, $referencia ?: null]);

        // 2. Actualizar estado de la factura
        $nuevoSaldo  = round($saldoActual - $monto, 2);
        $nuevoEstado = ($nuevoSaldo <= 0) ? 'PAGADA' : 'PARCIAL';

        $stmtUpd = $pdo->prepare("UPDATE compras SET estado = ? WHERE id = ?");
        $stmtUpd->execute([$nuevoEstado, $id_compra]);

        $pdo->commit();
        header('Location: ../views/compras.php?msg=abonado');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/compras.php?error=abono');
        exit;
    }
}

header('Location: ../views/compras.php');
exit;
