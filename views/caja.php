<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';
require_once '../config/caja_helper.php';
requerirPermiso($pdo, 'caja');

$moneda = defined('MONEDA') ? MONEDA : 'C$';

// Verificar si hay una caja abierta actualmente
$cajaActiva = $pdo->query("
    SELECT c.*, u.nombre AS usuario
    FROM cajas c
    INNER JOIN usuarios u ON c.id_usuario = u.id
    WHERE c.estado = 'ABIERTA'
    ORDER BY c.id DESC
    LIMIT 1
")->fetch() ?: null;

$resumenActivo    = null;
$movimientosTurno = [];

if ($cajaActiva) {
    $resumenActivo = calcularResumenCaja($pdo, $cajaActiva);
    $stmtMov = $pdo->prepare("
        SELECT mc.*, u.nombre AS usuario
        FROM movimientos_caja mc
        INNER JOIN usuarios u ON mc.id_usuario = u.id
        WHERE mc.id_caja = ?
        ORDER BY mc.id DESC
    ");
    $stmtMov->execute([(int)$cajaActiva['id']]);
    $movimientosTurno = $stmtMov->fetchAll();
}

// Vista imprimible de un cierre anterior si viene ?ver=ID
$idVer = (int)($_GET['ver'] ?? 0);
$cajaVer = null;
$resumenVer = null;
$movimientosVer = [];
if ($idVer > 0) {
    $stmtVer = $pdo->prepare("
        SELECT c.*, u.nombre AS usuario
        FROM cajas c
        INNER JOIN usuarios u ON c.id_usuario = u.id
        WHERE c.id = ?
    ");
    $stmtVer->execute([$idVer]);
    $cajaVer = $stmtVer->fetch() ?: null;
    if ($cajaVer) {
        $resumenVer = calcularResumenCaja($pdo, $cajaVer);
        $stmtMV = $pdo->prepare("SELECT * FROM movimientos_caja WHERE id_caja = ? ORDER BY id ASC");
        $stmtMV->execute([$idVer]);
        $movimientosVer = $stmtMV->fetchAll();
    }
}

// Historial de últimos cierres
$historial = $pdo->query("
    SELECT c.*, u.nombre AS usuario
    FROM cajas c
    INNER JOIN usuarios u ON c.id_usuario = u.id
    ORDER BY c.id DESC
    LIMIT 30
")->fetchAll();

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Caja y Arqueo - <?= htmlspecialchars($empresa['nombre_negocio']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @media print {
            .no-print, nav { display: none !important; }
            body {
                background: #fff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
        }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4 mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-safe2 fs-4 text-primary"></i>
            <h3 class="mb-0 fw-bold">Control de Caja y Arqueo</h3>
            <?php if ($cajaActiva): ?>
                <span class="badge bg-success fs-6">CAJA ABIERTA</span>
            <?php else: ?>
                <span class="badge bg-secondary fs-6">CAJA CERRADA</span>
            <?php endif; ?>
        </div>

        <?php if ($cajaActiva && !$cajaVer): ?>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalMovCaja">
                    <i class="bi bi-plus-slash-minus me-1"></i> Ingreso / Retiro de Caja
                </button>
                <button type="button" class="btn btn-danger btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalCerrarCaja">
                    <i class="bi bi-lock-fill me-1"></i> Cerrar Caja (Arqueo)
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Alertas -->
    <?php
    $okMap = [
        'abierta'       => 'Caja abierta correctamente. Ya puedes operar el turno.',
        'mov_guardado'  => 'Movimiento de caja registrado.',
        'mov_eliminado' => 'Movimiento eliminado.',
        'cerrada'       => 'Caja cerrada y arqueo guardado correctamente.',
    ];
    $errMap = [
        'monto'        => 'El monto inicial debe ser igual o mayor a 0.',
        'ya_abierta'   => 'Ya existe una caja abierta en este momento.',
        'mov_datos'    => 'Completa monto (> 0) y concepto.',
        'no_abierta'   => 'No hay una caja abierta para procesar esa operación.',
        'caja_cerrada' => 'No se puede modificar un movimiento de una caja cerrada.',
        'monto_cierre' => 'Ingresa el efectivo físico contado (mayor o igual a 0).',
        'db'           => 'Error al guardar en la base de datos.',
    ];
    ?>
    <?php if (isset($okMap[$msg])): ?>
        <div class="alert alert-success py-2 no-print"><?= $okMap[$msg] ?></div>
    <?php elseif (isset($errMap[$error])): ?>
        <div class="alert alert-danger py-2 no-print"><?= $errMap[$error] ?></div>
    <?php endif; ?>

    <!-- REPORTE DETALLADO / IMPRIMIBLE DE UN CIERRE -->
    <?php if ($cajaVer && $resumenVer): ?>
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <a href="caja.php" class="btn btn-outline-secondary btn-sm">&larr; Volver a Caja</a>
            <button type="button" class="btn btn-dark btn-sm" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> Imprimir / PDF
            </button>
        </div>

        <div class="card shadow-sm p-4 mb-4 border-0" style="max-width: 820px;">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 border-bottom pb-3 mb-3">
                <div>
                    <h4 class="fw-bold mb-1">ARQUEO DE CAJA #<?= (int)$cajaVer['id'] ?></h4>
                    <div class="small text-muted">Responsable: <strong><?= htmlspecialchars($cajaVer['usuario']) ?></strong></div>
                    <div class="small text-muted">Apertura: <?= date('d/m/Y H:i', strtotime($cajaVer['fecha_apertura'])) ?></div>
                    <div class="small text-muted">
                        Cierre: <?= $cajaVer['fecha_cierre'] ? date('d/m/Y H:i', strtotime($cajaVer['fecha_cierre'])) : 'En curso' ?>
                    </div>
                </div>
                <div>
                    <?php $modo_encabezado = 'informe'; include __DIR__ . '/partials/encabezado_negocio.php'; ?>
                </div>
            </div>

            <table class="table table-sm table-bordered mb-3">
                <tbody>
                    <tr><td>Fondo inicial de apertura</td><td class="text-end"><?= $moneda ?><?= number_format($resumenVer['monto_inicial'], 2) ?></td></tr>
                    <tr><td>(+) Ventas contado en efectivo (<?= $resumenVer['cant_contado'] ?>)</td><td class="text-end text-success"><?= $moneda ?><?= number_format($resumenVer['ventas_efectivo'], 2) ?></td></tr>
                    <tr><td>(+) Cobros de crédito en efectivo</td><td class="text-end text-success"><?= $moneda ?><?= number_format($resumenVer['cobros_efectivo'], 2) ?></td></tr>
                    <tr><td>(+) Otros ingresos de efectivo en caja</td><td class="text-end text-success"><?= $moneda ?><?= number_format($resumenVer['ingresos_caja'], 2) ?></td></tr>
                    <tr><td>(-) Gastos / retiros de efectivo en caja</td><td class="text-end text-danger">-<?= $moneda ?><?= number_format($resumenVer['gastos_caja'], 2) ?></td></tr>
                    <tr class="table-primary fw-bold">
                        <td>EFECTIVO ESPERADO EN GAVETA</td>
                        <td class="text-end"><?= $moneda ?><?= number_format($cajaVer['estado'] === 'CERRADA' ? (float)$cajaVer['monto_esperado'] : $resumenVer['esperado_efectivo'], 2) ?></td>
                    </tr>
                    <?php if ($cajaVer['estado'] === 'CERRADA'): ?>
                        <?php $dif = (float)$cajaVer['diferencia']; ?>
                        <tr class="fw-bold">
                            <td>EFECTIVO FÍSICO CONTADO</td>
                            <td class="text-end"><?= $moneda ?><?= number_format((float)$cajaVer['monto_fisico'], 2) ?></td>
                        </tr>
                        <tr class="fw-bold <?= $dif == 0 ? 'table-success' : ($dif > 0 ? 'table-info' : 'table-danger') ?>">
                            <td>DIFERENCIA (<?= $dif == 0 ? 'CUADRADA' : ($dif > 0 ? 'SOBRANTE' : 'FALTANTE') ?>)</td>
                            <td class="text-end"><?= ($dif > 0 ? '+' : '') . $moneda . number_format($dif, 2) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <h6 class="fw-bold mt-3 mb-2">Resumen informativo (no suma al efectivo en gaveta)</h6>
            <div class="row g-2 small text-muted mb-3">
                <div class="col-6 col-md-3">Tarjeta: <strong><?= $moneda ?><?= number_format($resumenVer['ventas_tarjeta'] + $resumenVer['cobros_tarjeta'], 2) ?></strong></div>
                <div class="col-6 col-md-3">Transferencia: <strong><?= $moneda ?><?= number_format($resumenVer['ventas_transferencia'] + $resumenVer['cobros_transferencia'], 2) ?></strong></div>
                <div class="col-6 col-md-3">Crédito emitido: <strong><?= $moneda ?><?= number_format($resumenVer['ventas_credito'], 2) ?></strong></div>
                <div class="col-6 col-md-3">Pagos prov. (efec.): <strong><?= $moneda ?><?= number_format($resumenVer['pagos_prov_efectivo'], 2) ?></strong></div>
            </div>

            <?php if (!empty($movimientosVer)): ?>
                <h6 class="fw-bold mb-2">Movimientos manuales del turno</h6>
                <table class="table table-sm table-striped table-bordered small mb-3">
                    <thead class="table-light">
                        <tr><th>Hora</th><th>Tipo</th><th>Categoría</th><th>Concepto</th><th class="text-end">Monto</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($movimientosVer as $m): ?>
                            <tr>
                                <td><?= date('H:i', strtotime($m['fecha'])) ?></td>
                                <td><?= $m['tipo'] ?></td>
                                <td><?= htmlspecialchars($m['categoria']) ?></td>
                                <td><?= htmlspecialchars($m['concepto']) ?></td>
                                <td class="text-end <?= $m['tipo'] === 'INGRESO' ? 'text-success' : 'text-danger' ?>">
                                    <?= $moneda ?><?= number_format((float)$m['monto'], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (!empty($cajaVer['observaciones'])): ?>
                <div class="small border-top pt-2"><strong>Observaciones:</strong> <?= htmlspecialchars($cajaVer['observaciones']) ?></div>
            <?php endif; ?>
        </div>

    <?php elseif (!$cajaActiva): ?>
        <!-- ==================== FORMULARIO DE APERTURA ==================== -->
        <div class="row justify-content-center mb-4">
            <div class="col-md-6 col-lg-5">
                <div class="card shadow-sm border-0 border-top border-success border-4 p-4">
                    <div class="text-center mb-3">
                        <i class="bi bi-unlock fs-1 text-success"></i>
                        <h4 class="fw-bold mt-2 mb-1">Apertura de Caja</h4>
                        <small class="text-muted">Ingresa el efectivo inicial (sencillo para dar vuelto) para iniciar el turno.</small>
                    </div>
                    <form action="../controllers/caja_controller.php" method="POST">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="abrir">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Fondo Inicial en Efectivo (<?= $moneda ?>) *</label>
                            <input type="number" step="0.01" min="0" name="monto_inicial"
                                   class="form-control form-control-lg fw-bold text-center"
                                   placeholder="0.00" value="0.00" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Observación de apertura (opcional)</label>
                            <input type="text" name="observaciones" class="form-control" placeholder="Ej: Turno mañana">
                        </div>
                        <button type="submit" class="btn btn-success btn-lg w-100 fw-bold">
                            <i class="bi bi-key-fill me-1"></i> Abrir Caja
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- ==================== PANEL DE CAJA ABIERTA ==================== -->
        <div class="alert alert-light border shadow-sm py-2 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-clock text-success me-1"></i>
                <strong>Turno #<?= (int)$cajaActiva['id'] ?></strong> abierto por
                <strong><?= htmlspecialchars($cajaActiva['usuario']) ?></strong>
                el <?= date('d/m/Y H:i', strtotime($cajaActiva['fecha_apertura'])) ?>
            </div>
            <a href="tpv.php" class="btn btn-primary btn-sm">Ir al Punto de Venta &rarr;</a>
        </div>

        <!-- KPIs de Arqueo en Vivo -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card shadow-sm h-100 border-start border-primary border-4">
                    <div class="card-body">
                        <small class="text-muted text-uppercase fw-semibold">Efectivo Esperado en Gaveta</small>
                        <div class="fs-2 fw-bold text-primary mt-1"><?= $moneda ?><?= number_format($resumenActivo['esperado_efectivo'], 2) ?></div>
                        <small class="text-muted">Incluye fondo inicial + entradas - salidas en efectivo</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <div class="card shadow-sm h-100 border-0">
                    <div class="card-body">
                        <small class="text-muted d-block">Fondo Inicial</small>
                        <div class="fs-5 fw-bold mt-1"><?= $moneda ?><?= number_format($resumenActivo['monto_inicial'], 2) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <div class="card shadow-sm h-100 border-0">
                    <div class="card-body">
                        <small class="text-muted d-block">(+) Ventas Efec.</small>
                        <div class="fs-5 fw-bold text-success mt-1"><?= $moneda ?><?= number_format($resumenActivo['ventas_efectivo'], 2) ?></div>
                        <small class="text-muted"><?= $resumenActivo['cant_contado'] ?> contado</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <div class="card shadow-sm h-100 border-0">
                    <div class="card-body">
                        <small class="text-muted d-block">(+) Cobros / Ing.</small>
                        <div class="fs-5 fw-bold text-success mt-1">
                            <?= $moneda ?><?= number_format($resumenActivo['cobros_efectivo'] + $resumenActivo['ingresos_caja'], 2) ?>
                        </div>
                        <small class="text-muted">Cobros: <?= $moneda ?><?= number_format($resumenActivo['cobros_efectivo'], 2) ?></small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <div class="card shadow-sm h-100 border-0">
                    <div class="card-body">
                        <small class="text-muted d-block">(-) Retiros / Gastos</small>
                        <div class="fs-5 fw-bold text-danger mt-1"><?= $moneda ?><?= number_format($resumenActivo['gastos_caja'], 2) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Resumen informativo no efectivo -->
        <div class="card shadow-sm p-3 mb-4 border-0">
            <div class="row g-2 text-center small">
                <div class="col-6 col-md-3">
                    <span class="text-muted d-block">Tarjeta (Ventas + Cobros)</span>
                    <strong class="fs-6"><?= $moneda ?><?= number_format($resumenActivo['ventas_tarjeta'] + $resumenActivo['cobros_tarjeta'], 2) ?></strong>
                </div>
                <div class="col-6 col-md-3">
                    <span class="text-muted d-block">Transferencia (Ventas + Cobros)</span>
                    <strong class="fs-6"><?= $moneda ?><?= number_format($resumenActivo['ventas_transferencia'] + $resumenActivo['cobros_transferencia'], 2) ?></strong>
                </div>
                <div class="col-6 col-md-3">
                    <span class="text-muted d-block">Ventas a Crédito (<?= $resumenActivo['cant_credito'] ?>)</span>
                    <strong class="fs-6"><?= $moneda ?><?= number_format($resumenActivo['ventas_credito'], 2) ?></strong>
                </div>
                <div class="col-6 col-md-3">
                    <span class="text-muted d-block">Pagos Proveedores (Efec.)</span>
                    <strong class="fs-6"><?= $moneda ?><?= number_format($resumenActivo['pagos_prov_efectivo'], 2) ?></strong>
                </div>
            </div>
            <?php if ($resumenActivo['pagos_prov_efectivo'] > 0): ?>
                <div class="small text-muted text-center mt-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Si algún pago a proveedor salió directamente de esta gaveta, considéralo al realizar el conteo físico (y deja nota en observaciones).
                </div>
            <?php endif; ?>
        </div>

        <!-- Movimientos manuales de este turno -->
        <div class="card shadow-sm p-3 mb-4 border-0">
            <h6 class="fw-bold mb-2">Ingresos y Retiros Manuales de Este Turno</h6>
            <div class="table-responsive">
                <table class="table table-sm table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Hora</th>
                            <th>Tipo</th>
                            <th>Categoría</th>
                            <th>Concepto</th>
                            <th>Usuario</th>
                            <th class="text-end">Monto</th>
                            <th class="text-center" style="width: 50px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimientosTurno)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">Sin ingresos ni retiros manuales en este turno.</td></tr>
                        <?php else: ?>
                            <?php foreach ($movimientosTurno as $m): ?>
                                <tr>
                                    <td><?= date('H:i', strtotime($m['fecha'])) ?></td>
                                    <td>
                                        <span class="badge <?= $m['tipo'] === 'INGRESO' ? 'bg-success' : 'bg-danger' ?>">
                                            <?= $m['tipo'] === 'INGRESO' ? 'INGRESO' : 'SALIDA' ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($m['categoria']) ?></td>
                                    <td><?= htmlspecialchars($m['concepto']) ?></td>
                                    <td><small class="text-muted"><?= htmlspecialchars($m['usuario']) ?></small></td>
                                    <td class="text-end fw-bold <?= $m['tipo'] === 'INGRESO' ? 'text-success' : 'text-danger' ?>">
                                        <?= $m['tipo'] === 'INGRESO' ? '+' : '-' ?><?= $moneda ?><?= number_format((float)$m['monto'], 2) ?>
                                    </td>
                                    <td class="text-center">
                                        <form action="../controllers/caja_controller.php" method="POST"
                                              onsubmit="return confirm('¿Eliminar este movimiento de caja?');">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="accion" value="eliminar_movimiento">
                                            <input type="hidden" name="id_movimiento" value="<?= (int)$m['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1">&times;</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- HISTORIAL DE CAJAS / ARQUEOS -->
    <?php if (!$cajaVer): ?>
        <div class="card shadow-sm p-3 border-0">
            <h6 class="fw-bold mb-2">Historial de Turnos y Arqueos</h6>
            <div class="table-responsive">
                <table class="table table-sm table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Apertura</th>
                            <th>Cierre</th>
                            <th>Responsable</th>
                            <th>Estado</th>
                            <th class="text-end">Inicial</th>
                            <th class="text-end">Esperado</th>
                            <th class="text-end">Contado</th>
                            <th class="text-end">Diferencia</th>
                            <th class="text-end">Reporte</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historial)): ?>
                            <tr><td colspan="10" class="text-center text-muted py-3">Aún no se ha aperturado ninguna caja.</td></tr>
                        <?php else: ?>
                            <?php foreach ($historial as $h): ?>
                                <?php $difH = $h['diferencia'] !== null ? (float)$h['diferencia'] : null; ?>
                                <tr>
                                    <td>#<?= (int)$h['id'] ?></td>
                                    <td class="text-nowrap"><?= date('d/m/Y H:i', strtotime($h['fecha_apertura'])) ?></td>
                                    <td class="text-nowrap"><?= $h['fecha_cierre'] ? date('d/m/Y H:i', strtotime($h['fecha_cierre'])) : '-' ?></td>
                                    <td><?= htmlspecialchars($h['usuario']) ?></td>
                                    <td>
                                        <span class="badge <?= $h['estado'] === 'ABIERTA' ? 'bg-success' : 'bg-secondary' ?>">
                                            <?= $h['estado'] ?>
                                        </span>
                                    </td>
                                    <td class="text-end"><?= $moneda ?><?= number_format((float)$h['monto_inicial'], 2) ?></td>
                                    <td class="text-end"><?= $h['monto_esperado'] !== null ? $moneda . number_format((float)$h['monto_esperado'], 2) : '-' ?></td>
                                    <td class="text-end"><?= $h['monto_fisico'] !== null ? $moneda . number_format((float)$h['monto_fisico'], 2) : '-' ?></td>
                                    <td class="text-end fw-bold <?= $difH === null ? '' : ($difH == 0 ? 'text-success' : ($difH > 0 ? 'text-primary' : 'text-danger')) ?>">
                                        <?= $difH !== null ? (($difH > 0 ? '+' : '') . $moneda . number_format($difH, 2)) : '-' ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="caja.php?ver=<?= (int)$h['id'] ?>" class="btn btn-outline-dark btn-sm py-0">Ver / Imprimir</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($cajaActiva): ?>
<!-- Modal Ingreso / Retiro de Caja -->
<div class="modal fade" id="modalMovCaja" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/caja_controller.php" method="POST">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="movimiento">
                <input type="hidden" name="id_caja" value="<?= (int)$cajaActiva['id'] ?>">

                <div class="modal-header">
                    <h5 class="modal-title">Ingreso / Retiro de Efectivo en Caja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Tipo *</label>
                        <select name="tipo" class="form-select" required>
                            <option value="GASTO">SALIDA / Gasto menor de caja</option>
                            <option value="INGRESO">ENTRADA / Sencillo adicional</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Categoría</label>
                        <input type="text" name="categoria" class="form-control" value="Caja Chica" placeholder="Ej: Limpieza, Flete, Sencillo, Retiro">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Monto en Efectivo (<?= $moneda ?>) *</label>
                        <input type="number" step="0.01" min="0.01" name="monto" class="form-control fw-bold" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Concepto *</label>
                        <input type="text" name="concepto" class="form-control" placeholder="Ej: Pago de bolsas o retiro parcial" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Movimiento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Cierre / Arqueo de Caja -->
<div class="modal fade" id="modalCerrarCaja" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/caja_controller.php" method="POST"
                  onsubmit="return confirm('¿Confirmar cierre definitivo de caja? Después no podrás editar los movimientos de este turno.');">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="cerrar">
                <input type="hidden" name="id_caja" value="<?= (int)$cajaActiva['id'] ?>">

                <div class="modal-header bg-danger-subtle">
                    <h5 class="modal-title fw-bold">Cerrar Caja y Realizar Arqueo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 bg-light rounded border text-center mb-3">
                        <small class="text-muted d-block">Efectivo esperado según sistema</small>
                        <strong class="fs-3 text-primary" id="txt_esperado" data-valor="<?= number_format($resumenActivo['esperado_efectivo'], 2, '.', '') ?>">
                            <?= $moneda ?><?= number_format($resumenActivo['esperado_efectivo'], 2) ?>
                        </strong>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Efectivo Físico Contado en Gaveta (<?= $moneda ?>) *</label>
                        <input type="number" step="0.01" min="0" name="monto_fisico" id="input_fisico"
                               class="form-control form-control-lg fw-bold text-center"
                               placeholder="Cuenta billetes y monedas" required>
                    </div>

                    <div class="p-2 rounded text-center mb-3 bg-light border fw-bold" id="box_diferencia">
                        Ingresa el monto contado para ver la diferencia
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Observaciones de cierre (opcional)</label>
                        <textarea name="observaciones" class="form-control" rows="2" placeholder="Ej: Faltante por cambio, pago a proveedor en efectivo, etc."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger fw-bold">Confirmar Cierre de Caja</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const inputFisico   = document.getElementById('input_fisico');
    const txtEsperado   = document.getElementById('txt_esperado');
    const boxDiferencia = document.getElementById('box_diferencia');

    if (inputFisico && txtEsperado && boxDiferencia) {
        const esperado = parseFloat(txtEsperado.dataset.valor) || 0;
        const moneda   = <?= json_encode($moneda) ?>;

        inputFisico.addEventListener('input', () => {
            if (inputFisico.value === '') {
                boxDiferencia.className = 'p-2 rounded text-center mb-3 bg-light border fw-bold';
                boxDiferencia.textContent = 'Ingresa el monto contado para ver la diferencia';
                return;
            }
            const fisico = parseFloat(inputFisico.value) || 0;
            const dif    = +(fisico - esperado).toFixed(2);

            if (dif === 0) {
                boxDiferencia.className = 'p-2 rounded text-center mb-3 bg-success-subtle text-success border border-success fw-bold';
                boxDiferencia.textContent = 'CAJA CUADRADA (Diferencia: ' + moneda + '0.00)';
            } else if (dif > 0) {
                boxDiferencia.className = 'p-2 rounded text-center mb-3 bg-info-subtle text-primary border border-info fw-bold';
                boxDiferencia.textContent = 'SOBRANTE: +' + moneda + dif.toFixed(2);
            } else {
                boxDiferencia.className = 'p-2 rounded text-center mb-3 bg-danger-subtle text-danger border border-danger fw-bold';
                boxDiferencia.textContent = 'FALTANTE: -' + moneda + Math.abs(dif).toFixed(2);
            }
        });
    }
</script>
</body>
</html>
