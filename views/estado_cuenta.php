<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'cobros');

// Lista de clientes que tienen al menos una venta a crédito (o todos excepto Consumidor Final)
$clientes = $pdo->query("
    SELECT DISTINCT c.id, c.nombre
    FROM clientes c
    LEFT JOIN ventas v ON v.id_cliente = c.id AND v.tipo_pago = 'CREDITO'
    WHERE c.id > 1 OR v.id IS NOT NULL
    ORDER BY c.nombre ASC
")->fetchAll();

$id_cliente = (int)($_GET['id_cliente'] ?? 0);
if ($id_cliente <= 0 && !empty($clientes)) {
    $id_cliente = (int)$clientes[0]['id'];
}

$clienteActual = null;
$facturas      = [];
$movimientos   = [];

$totalFacturado = 0;
$totalAbonado   = 0;
$saldoPendiente = 0;

if ($id_cliente > 0) {
    $stmtCli = $pdo->prepare("SELECT * FROM clientes WHERE id = ?");
    $stmtCli->execute([$id_cliente]);
    $clienteActual = $stmtCli->fetch() ?: null;

    if ($clienteActual) {
        // 1. Resumen por factura a crédito
        $stmtFac = $pdo->prepare("
            SELECT
                v.id,
                v.numero_comprobante,
                v.fecha,
                v.fecha_vencimiento,
                v.estado,
                v.total,
                COALESCE(SUM(pc.monto), 0) AS pagado,
                (v.total - COALESCE(SUM(pc.monto), 0)) AS saldo,
                DATEDIFF(v.fecha_vencimiento, CURDATE()) AS dias_restantes
            FROM ventas v
            LEFT JOIN pagos_clientes pc ON pc.id_venta = v.id
            WHERE v.id_cliente = ? AND v.tipo_pago = 'CREDITO'
            GROUP BY v.id
            ORDER BY v.fecha ASC
        ");
        $stmtFac->execute([$id_cliente]);
        $facturas = $stmtFac->fetchAll();

        foreach ($facturas as $f) {
            $totalFacturado += (float)$f['total'];
            $totalAbonado   += (float)$f['pagado'];
            $saldoPendiente += (float)$f['saldo'];
        }

        // 2. Movimientos cronológicos (Cargos por ventas + Abonos por pagos)
        $stmtMov = $pdo->prepare("
            SELECT
                v.fecha AS fecha_mov,
                'CARGO' AS tipo,
                CONCAT('Venta a crédito ', v.numero_comprobante) AS descripcion,
                '-' AS metodo,
                v.total AS cargo,
                0.00 AS abono
            FROM ventas v
            WHERE v.id_cliente = ? AND v.tipo_pago = 'CREDITO'

            UNION ALL

            SELECT
                pc.fecha_pago AS fecha_mov,
                'ABONO' AS tipo,
                CONCAT('Abono a ', v.numero_comprobante, IF(pc.referencia IS NOT NULL AND pc.referencia != '', CONCAT(' (Ref: ', pc.referencia, ')'), '')) AS descripcion,
                pc.metodo_pago AS metodo,
                0.00 AS cargo,
                pc.monto AS abono
            FROM pagos_clientes pc
            INNER JOIN ventas v ON pc.id_venta = v.id
            WHERE v.id_cliente = ? AND v.tipo_pago = 'CREDITO'

            ORDER BY fecha_mov ASC
        ");
        $stmtMov->execute([$id_cliente, $id_cliente]);
        $movimientos = $stmtMov->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estado de Cuenta - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .tabla-historial {
            font-size: 0.88rem;
        }
        .tabla-historial th,
        .tabla-historial td {
            vertical-align: middle;
        }
        @media print {
            .no-print, nav { display: none !important; }
            body {
                background: #fff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .card {
                box-shadow: none !important;
                border: 1px solid #dee2e6 !important;
                break-inside: avoid;
            }
            .tabla-historial {
                font-size: 0.80rem;
            }
        }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4 mb-5">
    <!-- Barra superior de acciones -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div class="d-flex align-items-center gap-2">
            <a href="cuentas_cobrar.php" class="btn btn-outline-secondary btn-sm">&larr; Volver a Cobros</a>
            <h3 class="mb-0">Estado de Cuenta</h3>
        </div>
        <div class="d-flex align-items-center gap-2">
            <form method="GET" class="d-flex align-items-center gap-2 m-0">
                <select name="id_cliente" class="form-select form-select-sm" style="min-width: 240px;" onchange="this.form.submit()">
                    <?php if (empty($clientes)): ?>
                        <option value="">Sin clientes registrados</option>
                    <?php else: ?>
                        <?php foreach ($clientes as $cl): ?>
                            <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $id_cliente ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cl['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </form>
            <button type="button" class="btn btn-dark btn-sm" onclick="window.print()">Imprimir / PDF</button>
        </div>
    </div>

    <?php if (!$clienteActual): ?>
        <div class="alert alert-info">Selecciona un cliente con ventas a crédito para ver su estado de cuenta.</div>
    <?php else: ?>
        <!-- Encabezado del Estado de Cuenta -->
        <div class="card shadow-sm p-4 mb-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 border-bottom pb-3 mb-3">
                <div>
                    <h4 class="mb-1 fw-bold">ESTADO DE CUENTA</h4>
                    <div class="fs-5"><?= htmlspecialchars($clienteActual['nombre']) ?></div>
                    <?php if (!empty($clienteActual['telefono'])): ?>
                        <small class="text-muted">Tel: <?= htmlspecialchars($clienteActual['telefono']) ?></small>
                    <?php endif; ?>
                </div>
                <div class="text-end">
                    <?php $modo_encabezado = 'informe'; include __DIR__ . '/partials/encabezado_negocio.php'; ?>
                    <small class="text-muted d-block mt-1">Fecha de emisión: <?= date('d/m/Y H:i') ?></small>
                </div>
            </div>

            <!-- Tarjetas de Resumen -->
            <div class="row g-3 text-center">
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded border">
                        <small class="text-muted d-block">Total Facturado (Crédito)</small>
                        <strong class="fs-4 text-dark"><?= number_format($totalFacturado, 2) ?></strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded border">
                        <small class="text-muted d-block">Total Abonado</small>
                        <strong class="fs-4 text-success"><?= number_format($totalAbonado, 2) ?></strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded border border-danger">
                        <small class="text-muted d-block">Saldo Pendiente Actual</small>
                        <strong class="fs-4 <?= $saldoPendiente > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= number_format($saldoPendiente, 2) ?>
                        </strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- 1. Detalle de Facturas a Crédito -->
        <div class="card shadow-sm p-3 mb-4">
            <h5 class="mb-3">Resumen por Comprobante</h5>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Comprobante</th>
                            <th>Fecha</th>
                            <th>Vencimiento</th>
                            <th>Estado</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Abonado</th>
                            <th class="text-end">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($facturas)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">Este cliente no tiene facturas a crédito.</td></tr>
                        <?php else: ?>
                            <?php foreach ($facturas as $f): ?>
                                <?php
                                    $badge = match ($f['estado']) {
                                        'PAGADA'  => 'bg-success',
                                        'PARCIAL' => 'bg-warning text-dark',
                                        default   => 'bg-danger'
                                    };
                                ?>
                                <tr>
                                    <td><code><?= htmlspecialchars($f['numero_comprobante']) ?></code></td>
                                    <td><?= date('d/m/Y', strtotime($f['fecha'])) ?></td>
                                    <td>
                                        <?= $f['fecha_vencimiento'] ? date('d/m/Y', strtotime($f['fecha_vencimiento'])) : '-' ?>
                                        <?php if ($f['estado'] !== 'PAGADA' && $f['dias_restantes'] !== null && $f['dias_restantes'] < 0): ?>
                                            <span class="badge bg-danger ms-1">Vencida (<?= abs($f['dias_restantes']) ?>d)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= $badge ?>"><?= $f['estado'] ?></span></td>
                                    <td class="text-end"><?= number_format($f['total'], 2) ?></td>
                                    <td class="text-end text-success"><?= number_format($f['pagado'], 2) ?></td>
                                    <td class="text-end fw-bold <?= $f['saldo'] > 0 ? 'text-danger' : '' ?>">
                                        <?= number_format($f['saldo'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. Historial Cronológico (Cargos, Abonos y Saldo Acumulado) -->
        <div class="card shadow-sm p-3">
            <h5 class="mb-3">Historial Cronológico de Movimientos</h5>
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-striped align-middle mb-0 tabla-historial">
                    <thead class="table-secondary">
                        <tr>
                            <th class="text-nowrap" style="width: 15%;">Fecha</th>
                            <th style="width: 41%;">Concepto</th>
                            <th class="text-nowrap text-center" style="width: 11%;">Método</th>
                            <th class="text-nowrap text-end" style="width: 11%;">Cargo (+)</th>
                            <th class="text-nowrap text-end" style="width: 11%;">Abono (-)</th>
                            <th class="text-nowrap text-end" style="width: 11%;">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimientos)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No hay movimientos registrados.</td></tr>
                        <?php else: ?>
                            <?php $saldoCorrido = 0; ?>
                            <?php foreach ($movimientos as $m): ?>
                                <?php $saldoCorrido += (float)$m['cargo'] - (float)$m['abono']; ?>
                                <tr>
                                    <td class="text-nowrap"><?= date('d/m/Y H:i', strtotime($m['fecha_mov'])) ?></td>
                                    <td>
                                        <span class="badge <?= $m['tipo'] === 'CARGO' ? 'bg-primary' : 'bg-success' ?> me-1">
                                            <?= $m['tipo'] ?>
                                        </span>
                                        <span class="text-nowrap"><?= htmlspecialchars($m['descripcion']) ?></span>
                                    </td>
                                    <td class="text-nowrap text-center">
                                        <small class="text-muted"><?= htmlspecialchars($m['metodo']) ?></small>
                                    </td>
                                    <td class="text-nowrap text-end">
                                        <?= $m['cargo'] > 0 ? number_format($m['cargo'], 2) : '-' ?>
                                    </td>
                                    <td class="text-nowrap text-end text-success">
                                        <?= $m['abono'] > 0 ? number_format($m['abono'], 2) : '-' ?>
                                    </td>
                                    <td class="text-nowrap text-end fw-bold">
                                        <?= number_format($saldoCorrido, 2) ?>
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

</body>
</html>
