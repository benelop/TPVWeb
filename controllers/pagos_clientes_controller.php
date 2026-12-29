<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'cobros');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_venta    = (int)($_POST['id_venta'] ?? 0);
    $monto       = (float)($_POST['monto'] ?? 0);
    $metodo_pago = in_array($_POST['metodo_pago'] ?? '', ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA'])
                   ? $_POST['metodo_pago']
                   : 'EFECTIVO';
    $referencia  = trim($_POST['referencia'] ?? '');
    $id_usuario  = (int)$_SESSION['usuario_id'];

    if ($id_venta <= 0 || $monto <= 0) {
        header('Location: ../views/cuentas_cobrar.php?error=monto_invalido');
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

        // Verificar total y saldo pendiente actual
        $stmtVenta = $pdo->prepare("SELECT total, estado FROM ventas WHERE id = ? FOR UPDATE");
        $stmtVenta->execute([$id_venta]);
        $venta = $stmtVenta->fetch();

        if (!$venta || $venta['estado'] === 'PAGADA') {
            throw new Exception('La venta no existe o ya está pagada.');
        }

        $stmtPagado = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos_clientes WHERE id_venta = ?");
        $stmtPagado->execute([$id_venta]);
        $totalPagado = (float)$stmtPagado->fetchColumn();
        $saldoActual = round((float)$venta['total'] - $totalPagado, 2);

        if ($monto > $saldoActual) {
            throw new Exception('El abono supera el saldo pendiente.');
        }

        // Registrar el abono
        $stmtPago = $pdo->prepare("
            INSERT INTO pagos_clientes (id_venta, id_usuario, monto, metodo_pago, referencia)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtPago->execute([$id_venta, $id_usuario, $monto, $metodo_pago, $referencia ?: null]);

        // Actualizar estado de la venta
        $nuevoSaldo  = round($saldoActual - $monto, 2);
        $nuevoEstado = ($nuevoSaldo <= 0) ? 'PAGADA' : 'PARCIAL';

        $stmtUpd = $pdo->prepare("UPDATE ventas SET estado = ? WHERE id = ?");
        $stmtUpd->execute([$nuevoEstado, $id_venta]);

        $pdo->commit();
        header('Location: ../views/cuentas_cobrar.php?msg=abonado');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/cuentas_cobrar.php?error=abono');
        exit;
    }
}

header('Location: ../views/cuentas_cobrar.php');
exit;
