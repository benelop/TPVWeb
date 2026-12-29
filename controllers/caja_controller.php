<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';
require_once '../config/caja_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/caja.php');
    exit;
}

requerirPermisoControlador($pdo, 'caja');
csrf_validar();

$accion     = $_POST['accion'] ?? '';
$id_usuario = (int)$_SESSION['usuario_id'];

/* ===========================
   1. APERTURA DE CAJA
   =========================== */
if ($accion === 'abrir') {
    $montoInicial  = (float)($_POST['monto_inicial'] ?? -1);
    $observaciones = trim($_POST['observaciones'] ?? '');

    if ($montoInicial < 0) {
        header('Location: ../views/caja.php?error=monto');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $yaAbierta = $pdo->query("SELECT id FROM cajas WHERE estado = 'ABIERTA' LIMIT 1 FOR UPDATE")->fetch();
        if ($yaAbierta) {
            $pdo->rollBack();
            header('Location: ../views/caja.php?error=ya_abierta');
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO cajas (id_usuario, fecha_apertura, monto_inicial, observaciones, estado)
            VALUES (?, NOW(), ?, ?, 'ABIERTA')
        ");
        $stmt->execute([
            $id_usuario,
            round($montoInicial, 2),
            $observaciones !== '' ? substr($observaciones, 0, 255) : null,
        ]);

        $pdo->commit();
        header('Location: ../views/caja.php?msg=abierta');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/caja.php?error=db');
    }
    exit;
}

/* ===========================
   2. INGRESO / RETIRO EN CAJA
   =========================== */
if ($accion === 'movimiento') {
    $id_caja   = (int)($_POST['id_caja'] ?? 0);
    $tipo      = ($_POST['tipo'] ?? '') === 'INGRESO' ? 'INGRESO' : 'GASTO';
    $categoria = trim($_POST['categoria'] ?? '');
    $monto     = (float)($_POST['monto'] ?? 0);
    $concepto  = trim($_POST['concepto'] ?? '');

    if ($id_caja <= 0 || $monto <= 0 || $concepto === '') {
        header('Location: ../views/caja.php?error=mov_datos');
        exit;
    }

    if ($categoria === '') {
        $categoria = $tipo === 'INGRESO' ? 'Ingreso Caja' : 'Gasto Caja';
    }

    try {
        $pdo->beginTransaction();

        $stmtCaja = $pdo->prepare("SELECT id FROM cajas WHERE id = ? AND estado = 'ABIERTA' FOR UPDATE");
        $stmtCaja->execute([$id_caja]);
        if (!$stmtCaja->fetch()) {
            $pdo->rollBack();
            header('Location: ../views/caja.php?error=no_abierta');
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO movimientos_caja (id_caja, id_usuario, tipo, categoria, monto, metodo_pago, concepto, fecha)
            VALUES (?, ?, ?, ?, ?, 'EFECTIVO', ?, NOW())
        ");
        $stmt->execute([
            $id_caja,
            $id_usuario,
            $tipo,
            substr($categoria, 0, 60),
            round($monto, 2),
            substr($concepto, 0, 255),
        ]);

        $pdo->commit();
        header('Location: ../views/caja.php?msg=mov_guardado');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/caja.php?error=db');
    }
    exit;
}

/* ===========================
   3. ELIMINAR MOVIMIENTO (solo caja abierta)
   =========================== */
if ($accion === 'eliminar_movimiento') {
    $id_mov = (int)($_POST['id_movimiento'] ?? 0);
    if ($id_mov <= 0) {
        header('Location: ../views/caja.php?error=mov_datos');
        exit;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT mc.id, c.estado
            FROM movimientos_caja mc
            INNER JOIN cajas c ON mc.id_caja = c.id
            WHERE mc.id = ?
        ");
        $stmt->execute([$id_mov]);
        $row = $stmt->fetch();

        if (!$row || $row['estado'] !== 'ABIERTA') {
            header('Location: ../views/caja.php?error=caja_cerrada');
            exit;
        }

        $stmtDel = $pdo->prepare("DELETE FROM movimientos_caja WHERE id = ?");
        $stmtDel->execute([$id_mov]);

        header('Location: ../views/caja.php?msg=mov_eliminado');
    } catch (Exception $e) {
        header('Location: ../views/caja.php?error=db');
    }
    exit;
}

/* ===========================
   4. CIERRE / ARQUEO DE CAJA
   =========================== */
if ($accion === 'cerrar') {
    $id_caja       = (int)($_POST['id_caja'] ?? 0);
    $montoFisico   = isset($_POST['monto_fisico']) && $_POST['monto_fisico'] !== '' ? (float)$_POST['monto_fisico'] : -1;
    $observaciones = trim($_POST['observaciones'] ?? '');

    if ($id_caja <= 0 || $montoFisico < 0) {
        header('Location: ../views/caja.php?error=monto_cierre');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmtCaja = $pdo->prepare("SELECT * FROM cajas WHERE id = ? AND estado = 'ABIERTA' FOR UPDATE");
        $stmtCaja->execute([$id_caja]);
        $caja = $stmtCaja->fetch();

        if (!$caja) {
            $pdo->rollBack();
            header('Location: ../views/caja.php?error=no_abierta');
            exit;
        }

        // Recalcular el esperado real desde el servidor al instante del cierre
        $fechaCierre = $pdo->query("SELECT NOW()")->fetchColumn();
        $caja['fecha_cierre'] = $fechaCierre;
        $resumen = calcularResumenCaja($pdo, $caja);

        $esperado   = $resumen['esperado_efectivo'];
        $fisico     = round($montoFisico, 2);
        $diferencia = round($fisico - $esperado, 2);

        $obsFinal = $caja['observaciones'] ?? '';
        if ($observaciones !== '') {
            $obsFinal = $obsFinal !== '' ? ($obsFinal . ' | Cierre: ' . $observaciones) : $observaciones;
        }

        $stmtUpd = $pdo->prepare("
            UPDATE cajas
            SET fecha_cierre = ?,
                monto_esperado = ?,
                monto_fisico = ?,
                diferencia = ?,
                observaciones = ?,
                estado = 'CERRADA'
            WHERE id = ?
        ");
        $stmtUpd->execute([
            $fechaCierre,
            $esperado,
            $fisico,
            $diferencia,
            $obsFinal !== '' ? substr($obsFinal, 0, 255) : null,
            $id_caja,
        ]);

        $pdo->commit();
        header('Location: ../views/caja.php?msg=cerrada&ver=' . $id_caja);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/caja.php?error=db');
    }
    exit;
}

header('Location: ../views/caja.php');
exit;
