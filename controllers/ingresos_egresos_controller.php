<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/ingresos_egresos.php');
    exit;
}

requerirPermisoControlador($pdo, 'finanzas');
csrf_validar();

$accion     = $_POST['accion'] ?? '';
$id_usuario = (int)$_SESSION['usuario_id'];
$desde      = $_POST['desde'] ?? date('Y-m-01');
$hasta      = $_POST['hasta'] ?? date('Y-m-d');
$retorno    = '../views/ingresos_egresos.php?desde=' . urlencode($desde) . '&hasta=' . urlencode($hasta);

if ($accion === 'crear') {
    $tipo        = ($_POST['tipo'] ?? '') === 'INGRESO' ? 'INGRESO' : 'GASTO';
    $categoria   = trim($_POST['categoria'] ?? 'Operativo');
    $monto       = (float)($_POST['monto'] ?? 0);
    $metodo_pago = in_array($_POST['metodo_pago'] ?? '', ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA', 'CHEQUE'], true)
                   ? $_POST['metodo_pago']
                   : 'EFECTIVO';
    $concepto    = trim($_POST['concepto'] ?? '');
    $referencia  = trim($_POST['referencia'] ?? '');
    $fechaInput  = trim($_POST['fecha'] ?? '');

    if ($monto <= 0 || $concepto === '') {
        header($retorno . '&error=datos');
        exit;
    }

    // Validar formato de fecha YYYY-MM-DD y anexar la hora actual
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInput)) {
        $fecha = $fechaInput . ' ' . date('H:i:s');
    } else {
        $fecha = date('Y-m-d H:i:s');
    }

    if ($categoria === '') {
        $categoria = $tipo === 'INGRESO' ? 'Otros Ingresos' : 'Gasto Operativo';
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO movimientos_caja (id_caja, id_usuario, tipo, categoria, monto, metodo_pago, concepto, referencia, fecha)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $id_usuario,
            $tipo,
            substr($categoria, 0, 60),
            round($monto, 2),
            $metodo_pago,
            substr($concepto, 0, 255),
            $referencia !== '' ? substr($referencia, 0, 100) : null,
            $fecha
        ]);

        header($retorno . '&msg=creado');
    } catch (Exception $e) {
        header($retorno . '&error=db');
    }
    exit;
}

if ($accion === 'eliminar') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        header($retorno . '&error=datos');
        exit;
    }

    try {
        // Solo permitir eliminar movimientos fuera de caja o de cajas aún ABIERTAS
        $stmtCheck = $pdo->prepare("
            SELECT mc.id, mc.id_caja, c.estado AS estado_caja
            FROM movimientos_caja mc
            LEFT JOIN cajas c ON mc.id_caja = c.id
            WHERE mc.id = ?
        ");
        $stmtCheck->execute([$id]);
        $mov = $stmtCheck->fetch();

        if (!$mov) {
            header($retorno . '&error=no_encontrado');
            exit;
        }
        if ($mov['id_caja'] !== null && $mov['estado_caja'] === 'CERRADA') {
            header($retorno . '&error=caja_cerrada');
            exit;
        }

        $stmtDel = $pdo->prepare("DELETE FROM movimientos_caja WHERE id = ?");
        $stmtDel->execute([$id]);

        header($retorno . '&msg=eliminado');
    } catch (Exception $e) {
        header($retorno . '&error=db');
    }
    exit;
}

header($retorno);
exit;
