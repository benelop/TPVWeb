<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermiso($pdo, 'finanzas');

$moneda = defined('MONEDA') ? MONEDA : 'C$';

// Filtros con valores por defecto (mes en curso)
$desde   = $_GET['desde'] ?? date('Y-m-01');
$hasta   = $_GET['hasta'] ?? date('Y-m-d');
$tipoF   = $_GET['tipo'] ?? 'TODOS';
$metodoF = $_GET['metodo'] ?? 'TODOS';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = date('Y-m-d');
if (!in_array($tipoF, ['TODOS', 'INGRESO', 'EGRESO'], true)) $tipoF = 'TODOS';
if (!in_array($metodoF, ['TODOS', 'EFECTIVO', 'TRANSFERENCIA', 'TARJETA', 'CHEQUE', 'CONTADO'], true)) $metodoF = 'TODOS';

$iniDT = $desde . ' 00:00:00';
$finDT = $hasta . ' 23:59:59';

$movimientos = [];

// 1. INGRESOS: Ventas al CONTADO (excluyendo anuladas)
$stmtVentas = $pdo->prepare("
    SELECT v.id, v.fecha, v.numero_comprobante, v.metodo_pago, v.total,
           COALESCE(cl.nombre, 'Consumidor Final') AS cliente
    FROM ventas v
    LEFT JOIN clientes cl ON v.id_cliente = cl.id
    WHERE v.tipo_pago = 'CONTADO'
      AND v.estado != 'ANULADA'
      AND v.fecha BETWEEN ? AND ?
");
$stmtVentas->execute([$iniDT, $finDT]);
foreach ($stmtVentas->fetchAll() as $v) {
    $movimientos[] = [
        'fecha'      => $v['fecha'],
        'tipo'       => 'INGRESO',
        'categoria'  => 'Venta Contado',
        'concepto'   => 'Ticket ' . $v['numero_comprobante'] . ' — ' . $v['cliente'],
        'metodo'     => $v['metodo_pago'] ?: 'EFECTIVO',
        'monto'      => (float)$v['total'],
        'origen'     => 'venta',
        'id_manual'  => null,
        'id_caja'    => null,
    ];
}

// 2. INGRESOS: Abonos / Cobros de clientes sobre ventas a CRÉDITO
$stmtCobros = $pdo->prepare("
    SELECT pc.id, pc.fecha_pago, pc.monto, pc.metodo_pago, pc.referencia,
           v.numero_comprobante, COALESCE(cl.nombre, 'Cliente') AS cliente
    FROM pagos_clientes pc
    INNER JOIN ventas v ON pc.id_venta = v.id
    LEFT JOIN clientes cl ON v.id_cliente = cl.id
    WHERE v.tipo_pago = 'CREDITO'
      AND v.estado != 'ANULADA'
      AND pc.fecha_pago BETWEEN ? AND ?
");
$stmtCobros->execute([$iniDT, $finDT]);
foreach ($stmtCobros->fetchAll() as $pc) {
    $ref = !empty($pc['referencia']) ? ' (Ref: ' . $pc['referencia'] . ')' : '';
    $movimientos[] = [
        'fecha'      => $pc['fecha_pago'],
        'tipo'       => 'INGRESO',
        'categoria'  => 'Cobro Crédito',
        'concepto'   => 'Abono ' . $pc['numero_comprobante'] . ' — ' . $pc['cliente'] . $ref,
        'metodo'     => $pc['metodo_pago'] ?: 'EFECTIVO',
        'monto'      => (float)$pc['monto'],
        'origen'     => 'cobro',
        'id_manual'  => null,
        'id_caja'    => null,
    ];
}

// 3. EGRESOS: Compras al CONTADO
$stmtCompras = $pdo->prepare("
    SELECT c.id, c.fecha, c.numero_factura, c.total, p.nombre AS proveedor
    FROM compras c
    INNER JOIN proveedores p ON c.id_proveedor = p.id
    WHERE c.tipo_pago = 'CONTADO'
      AND c.fecha BETWEEN ? AND ?
");
$stmtCompras->execute([$iniDT, $finDT]);
foreach ($stmtCompras->fetchAll() as $c) {
    $movimientos[] = [
        'fecha'      => $c['fecha'],
        'tipo'       => 'EGRESO',
        'categoria'  => 'Compra Contado',
        'concepto'   => 'Factura ' . $c['numero_factura'] . ' — ' . $c['proveedor'],
        'metodo'     => 'CONTADO',
        'monto'      => (float)$c['total'],
        'origen'     => 'compra',
        'id_manual'  => null,
        'id_caja'    => null,
    ];
}

// 4. EGRESOS: Pagos / Abonos a proveedores sobre compras a CRÉDITO
$stmtPagosProv = $pdo->prepare("
    SELECT pp.id, pp.fecha_pago, pp.monto, pp.metodo_pago, pp.referencia,
           c.numero_factura, p.nombre AS proveedor
    FROM pagos_proveedores pp
    INNER JOIN compras c ON pp.id_compra = c.id
    INNER JOIN proveedores p ON c.id_proveedor = p.id
    WHERE c.tipo_pago = 'CREDITO'
      AND pp.fecha_pago BETWEEN ? AND ?
");
$stmtPagosProv->execute([$iniDT, $finDT]);
foreach ($stmtPagosProv->fetchAll() as $pp) {
    $ref = !empty($pp['referencia']) ? ' (Ref: ' . $pp['referencia'] . ')' : '';
    $movimientos[] = [
        'fecha'      => $pp['fecha_pago'],
        'tipo'       => 'EGRESO',
        'categoria'  => 'Pago Proveedor',
        'concepto'   => 'Pago fac. ' . $pp['numero_factura'] . ' — ' . $pp['proveedor'] . $ref,
        'metodo'     => $pp['metodo_pago'] ?: 'EFECTIVO',
        'monto'      => (float)$pp['monto'],
        'origen'     => 'pago_prov',
        'id_manual'  => null,
        'id_caja'    => null,
    ];
}

// 5. OTROS INGRESOS y GASTOS OPERATIVOS (movimientos_caja, con o sin turno de caja)
$stmtMC = $pdo->prepare("
    SELECT mc.id, mc.id_caja, mc.tipo, mc.categoria, mc.monto, mc.metodo_pago,
           mc.concepto, mc.referencia, mc.fecha, c.estado AS estado_caja
    FROM movimientos_caja mc
    LEFT JOIN cajas c ON mc.id_caja = c.id
    WHERE mc.fecha BETWEEN ? AND ?
");
$stmtMC->execute([$iniDT, $finDT]);
foreach ($stmtMC->fetchAll() as $mc) {
    $ref = !empty($mc['referencia']) ? ' (Ref: ' . $mc['referencia'] . ')' : '';
    $esManualBorrable = ($mc['id_caja'] === null || $mc['estado_caja'] !== 'CERRADA');
    $movimientos[] = [
        'fecha'      => $mc['fecha'],
        'tipo'       => $mc['tipo'] === 'INGRESO' ? 'INGRESO' : 'EGRESO',
        'categoria'  => $mc['categoria'] ?: ($mc['tipo'] === 'INGRESO' ? 'Otro Ingreso' : 'Gasto Operativo'),
        'concepto'   => $mc['concepto'] . $ref,
        'metodo'     => $mc['metodo_pago'] ?: 'EFECTIVO',
        'monto'      => (float)$mc['monto'],
        'origen'     => $esManualBorrable ? 'manual' : 'caja_cerrada',
        'id_manual'  => (int)$mc['id'],
        'id_caja'    => $mc['id_caja'],
    ];
}

// Filtrar por tipo y método de pago
$movimientosFiltrados = array_values(array_filter($movimientos, function ($m) use ($tipoF, $metodoF) {
    if ($tipoF !== 'TODOS' && $m['tipo'] !== $tipoF) return false;
    if ($metodoF !== 'TODOS' && $m['metodo'] !== $metodoF) return false;
    return true;
}));

// Ordenar cronológicamente ascendente para el saldo acumulado
usort($movimientosFiltrados, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));

// Totales y desglose por categoría y método (calculados sobre el resultado filtrado)
$totalIngresos  = 0.0;
$totalEgresos   = 0.0;
$porCategoria   = ['INGRESO' => [], 'EGRESO' => []];
$porMetodo      = [];

foreach ($movimientosFiltrados as $m) {
    $monto  = $m['monto'];
    $tipo   = $m['tipo'];
    $cat    = $m['categoria'];
    $metodo = $m['metodo'];

    if (!isset($porCategoria[$tipo][$cat])) $porCategoria[$tipo][$cat] = 0.0;
    $porCategoria[$tipo][$cat] += $monto;

    if (!isset($porMetodo[$metodo])) $porMetodo[$metodo] = ['INGRESO' => 0.0, 'EGRESO' => 0.0];
    $porMetodo[$metodo][$tipo] += $monto;

    if ($tipo === 'INGRESO') {
        $totalIngresos += $monto;
    } else {
        $totalEgresos += $monto;
    }
}
$balanceNeto = $totalIngresos - $totalEgresos;

// Exportar a CSV (Excel) si se solicita
if (($_GET['exportar'] ?? '') === 'csv') {
    while (ob_get_level() > 0) ob_end_clean();
    $archivo = "ingresos_egresos_{$desde}_a_{$hasta}.csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel

    $limpiarCsv = function ($val) {
        $s = (string)$val;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) {
            return "'" . $s;
        }
        return $s;
    };

    fputcsv($out, ['Fecha', 'Tipo', 'Categoria', 'Concepto', 'Metodo', 'Ingreso', 'Egreso', 'Saldo Acumulado'], ',', '"', '\\');
    $saldo = 0.0;
    foreach ($movimientosFiltrados as $m) {
        $ing = $m['tipo'] === 'INGRESO' ? $m['monto'] : 0.0;
        $egr = $m['tipo'] === 'EGRESO' ? $m['monto'] : 0.0;
        $saldo += ($ing - $egr);
        fputcsv($out, [
            date('d/m/Y H:i', strtotime($m['fecha'])),
            $m['tipo'],
            $limpiarCsv($m['categoria']),
            $limpiarCsv($m['concepto']),
            $m['metodo'],
            number_format($ing, 2, '.', ''),
            number_format($egr, 2, '.', ''),
            number_format($saldo, 2, '.', '')
        ], ',', '"', '\\');
    }
    fputcsv($out, ['', '', '', 'TOTALES DEL PERIODO', '', number_format($totalIngresos, 2, '.', ''), number_format($totalEgresos, 2, '.', ''), number_format($balanceNeto, 2, '.', '')], ',', '"', '\\');
    fclose($out);
    exit;
}

// Referencia informativa: Créditos pendientes de cobro y pago (no entran al flujo hasta pagarse)
$saldoPorCobrar = (float)$pdo->query("
    SELECT COALESCE(SUM(v.total - COALESCE(pc.pagado, 0)), 0)
    FROM ventas v
    LEFT JOIN (SELECT id_venta, SUM(monto) AS pagado FROM pagos_clientes GROUP BY id_venta) pc ON pc.id_venta = v.id
    WHERE v.tipo_pago = 'CREDITO' AND v.estado IN ('PENDIENTE', 'PARCIAL')
")->fetchColumn();

$saldoPorPagar = (float)$pdo->query("
    SELECT COALESCE(SUM(c.total - COALESCE(pp.pagado, 0)), 0)
    FROM compras c
    LEFT JOIN (SELECT id_compra, SUM(monto) AS pagado FROM pagos_proveedores GROUP BY id_compra) pp ON pp.id_compra = c.id
    WHERE c.tipo_pago = 'CREDITO' AND c.estado IN ('PENDIENTE', 'PARCIAL')
")->fetchColumn();

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$qsExportar = http_build_query([
    'desde'    => $desde,
    'hasta'    => $hasta,
    'tipo'     => $tipoF,
    'metodo'   => $metodoF,
    'exportar' => 'csv',
]);

// Atajos rápidos de fechas
$hoy       = date('Y-m-d');
$hace7     = date('Y-m-d', strtotime('-6 days'));
$iniMes    = date('Y-m-01');
$iniMesAnt = date('Y-m-01', strtotime('first day of last month'));
$finMesAnt = date('Y-m-t', strtotime('last day of last month'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estado de Ingresos y Egresos - <?= htmlspecialchars($empresa['nombre_negocio']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        .tabla-ie { font-size: 0.88rem; }
        @media print {
            .no-print, nav { display: none !important; }
            body {
                background: #fff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; break-inside: avoid; }
            .tabla-ie { font-size: 0.78rem; }
        }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4 mb-5">
    <!-- Encabezado y Acciones -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <h3 class="mb-0 fw-bold"><i class="bi bi-graph-up-arrow text-primary me-1"></i> Estado de Ingresos y Egresos</h3>
            <small class="text-muted">Flujo real de efectivo y bancos (ventas contado, cobros, compras contado, pagos y gastos operativos).</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalMovimiento">
                <i class="bi bi-plus-circle me-1"></i> Registrar Gasto / Ingreso
            </button>
            <a href="ingresos_egresos.php?<?= htmlspecialchars($qsExportar) ?>" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Exportar CSV
            </a>
            <button type="button" class="btn btn-dark btn-sm" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> Imprimir / PDF
            </button>
        </div>
    </div>

    <!-- Alertas -->
    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2 no-print">Movimiento registrado correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-success py-2 no-print">Movimiento eliminado correctamente.</div>
    <?php elseif ($error === 'caja_cerrada'): ?>
        <div class="alert alert-warning py-2 no-print">No se puede eliminar un movimiento que pertenece a un arqueo de caja ya cerrado.</div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger py-2 no-print">Error al procesar el movimiento. Verifica los datos e intenta nuevamente.</div>
    <?php endif; ?>

    <!-- Filtros -->
    <div class="card shadow-sm p-3 mb-3 border-0 no-print">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Desde</label>
                <input type="date" name="desde" class="form-control form-control-sm" value="<?= htmlspecialchars($desde) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Hasta</label>
                <input type="date" name="hasta" class="form-control form-control-sm" value="<?= htmlspecialchars($hasta) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Tipo</label>
                <select name="tipo" class="form-select form-select-sm">
                    <option value="TODOS" <?= $tipoF === 'TODOS' ? 'selected' : '' ?>>Todos</option>
                    <option value="INGRESO" <?= $tipoF === 'INGRESO' ? 'selected' : '' ?>>Solo Ingresos</option>
                    <option value="EGRESO" <?= $tipoF === 'EGRESO' ? 'selected' : '' ?>>Solo Egresos</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Método</label>
                <select name="metodo" class="form-select form-select-sm">
                    <option value="TODOS" <?= $metodoF === 'TODOS' ? 'selected' : '' ?>>Todos</option>
                    <option value="EFECTIVO" <?= $metodoF === 'EFECTIVO' ? 'selected' : '' ?>>EFECTIVO</option>
                    <option value="TRANSFERENCIA" <?= $metodoF === 'TRANSFERENCIA' ? 'selected' : '' ?>>TRANSFERENCIA</option>
                    <option value="TARJETA" <?= $metodoF === 'TARJETA' ? 'selected' : '' ?>>TARJETA</option>
                    <option value="CHEQUE" <?= $metodoF === 'CHEQUE' ? 'selected' : '' ?>>CHEQUE</option>
                    <option value="CONTADO" <?= $metodoF === 'CONTADO' ? 'selected' : '' ?>>COMPRA CONTADO</option>
                </select>
            </div>
            <div class="col-12 col-md-4 d-flex flex-wrap gap-1 align-items-center">
                <button type="submit" class="btn btn-dark btn-sm px-3">Filtrar</button>
                <a href="ingresos_egresos.php?desde=<?= $hoy ?>&hasta=<?= $hoy ?>" class="btn btn-outline-secondary btn-sm">Hoy</a>
                <a href="ingresos_egresos.php?desde=<?= $hace7 ?>&hasta=<?= $hoy ?>" class="btn btn-outline-secondary btn-sm">7 días</a>
                <a href="ingresos_egresos.php?desde=<?= $iniMes ?>&hasta=<?= $hoy ?>" class="btn btn-outline-secondary btn-sm">Este mes</a>
                <a href="ingresos_egresos.php?desde=<?= $iniMesAnt ?>&hasta=<?= $finMesAnt ?>" class="btn btn-outline-secondary btn-sm">Mes ant.</a>
            </div>
        </form>
    </div>

    <!-- Encabezado solo visible al imprimir -->
    <div class="d-none d-print-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
        <div>
            <h4 class="fw-bold mb-0">ESTADO DE INGRESOS Y EGRESOS</h4>
            <div class="small text-muted">
                Período: <?= date('d/m/Y', strtotime($desde)) ?> al <?= date('d/m/Y', strtotime($hasta)) ?>
                &middot; Emitido: <?= date('d/m/Y H:i') ?>
            </div>
        </div>
        <div>
            <?php $modo_encabezado = 'informe'; include __DIR__ . '/partials/encabezado_negocio.php'; ?>
        </div>
    </div>

    <!-- Tarjetas KPI -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100 border-start border-success border-4">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-semibold">Total Ingresos</small>
                    <div class="fs-3 fw-bold text-success mt-1"><?= $moneda ?><?= number_format($totalIngresos, 2) ?></div>
                    <?php foreach ($porCategoria['INGRESO'] as $cat => $val): ?>
                        <div class="d-flex justify-content-between small text-muted">
                            <span><?= htmlspecialchars($cat) ?></span>
                            <span><?= $moneda ?><?= number_format($val, 2) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100 border-start border-danger border-4">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-semibold">Total Egresos</small>
                    <div class="fs-3 fw-bold text-danger mt-1"><?= $moneda ?><?= number_format($totalEgresos, 2) ?></div>
                    <?php foreach ($porCategoria['EGRESO'] as $cat => $val): ?>
                        <div class="d-flex justify-content-between small text-muted">
                            <span><?= htmlspecialchars($cat) ?></span>
                            <span><?= $moneda ?><?= number_format($val, 2) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100 border-start border-<?= $balanceNeto >= 0 ? 'primary' : 'warning' ?> border-4">
                <div class="card-body">
                    <small class="text-muted text-uppercase fw-semibold">Flujo Neto del Período</small>
                    <div class="fs-3 fw-bold <?= $balanceNeto >= 0 ? 'text-primary' : 'text-danger' ?> mt-1">
                        <?= $moneda ?><?= number_format($balanceNeto, 2) ?>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between small text-muted">
                        <span>Por cobrar (créditos vigentes):</span>
                        <span class="fw-semibold"><?= $moneda ?><?= number_format($saldoPorCobrar, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between small text-muted">
                        <span>Por pagar (proveedores):</span>
                        <span class="fw-semibold"><?= $moneda ?><?= number_format($saldoPorPagar, 2) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Resumen por Método de Pago -->
    <?php if (!empty($porMetodo)): ?>
        <div class="card shadow-sm p-3 mb-4 border-0">
            <h6 class="fw-bold mb-2">Resumen por Método de Pago</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 tabla-ie">
                    <thead class="table-light">
                        <tr>
                            <th>Método</th>
                            <th class="text-end">Ingresos (+)</th>
                            <th class="text-end">Egresos (-)</th>
                            <th class="text-end">Neto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($porMetodo as $met => $vals): ?>
                            <?php $netoM = $vals['INGRESO'] - $vals['EGRESO']; ?>
                            <tr>
                                <td class="fw-semibold"><?= htmlspecialchars($met) ?></td>
                                <td class="text-end text-success"><?= $moneda ?><?= number_format($vals['INGRESO'], 2) ?></td>
                                <td class="text-end text-danger"><?= $moneda ?><?= number_format($vals['EGRESO'], 2) ?></td>
                                <td class="text-end fw-bold <?= $netoM >= 0 ? 'text-primary' : 'text-danger' ?>">
                                    <?= $moneda ?><?= number_format($netoM, 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Tabla Cronológica Detallada -->
    <div class="card shadow-sm p-3 border-0">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">Detalle de Movimientos (<?= count($movimientosFiltrados) ?>)</h6>
            <small class="text-muted">Del <?= date('d/m/Y', strtotime($desde)) ?> al <?= date('d/m/Y', strtotime($hasta)) ?></small>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-striped table-hover align-middle mb-0 tabla-ie">
                <thead class="table-dark">
                    <tr>
                        <th class="text-nowrap">Fecha</th>
                        <th class="text-center">Tipo</th>
                        <th>Categoría</th>
                        <th>Concepto</th>
                        <th class="text-center">Método</th>
                        <th class="text-end">Ingreso (+)</th>
                        <th class="text-end">Egreso (-)</th>
                        <th class="text-end">Saldo</th>
                        <th class="text-center no-print" style="width: 60px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($movimientosFiltrados)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay ingresos ni egresos registrados en este período.</td></tr>
                    <?php else: ?>
                        <?php $saldoCorrido = 0.0; ?>
                        <?php foreach ($movimientosFiltrados as $m): ?>
                            <?php
                                $ing = $m['tipo'] === 'INGRESO' ? $m['monto'] : 0.0;
                                $egr = $m['tipo'] === 'EGRESO' ? $m['monto'] : 0.0;
                                $saldoCorrido += ($ing - $egr);
                            ?>
                            <tr>
                                <td class="text-nowrap"><?= date('d/m/Y H:i', strtotime($m['fecha'])) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $m['tipo'] === 'INGRESO' ? 'bg-success' : 'bg-danger' ?>">
                                        <?= $m['tipo'] ?>
                                    </span>
                                </td>
                                <td class="text-nowrap"><?= htmlspecialchars($m['categoria']) ?></td>
                                <td><?= htmlspecialchars($m['concepto']) ?></td>
                                <td class="text-center"><small class="text-muted"><?= htmlspecialchars($m['metodo']) ?></small></td>
                                <td class="text-end text-success text-nowrap"><?= $ing > 0 ? number_format($ing, 2) : '-' ?></td>
                                <td class="text-end text-danger text-nowrap"><?= $egr > 0 ? number_format($egr, 2) : '-' ?></td>
                                <td class="text-end fw-bold text-nowrap <?= $saldoCorrido < 0 ? 'text-danger' : '' ?>">
                                    <?= number_format($saldoCorrido, 2) ?>
                                </td>
                                <td class="text-center no-print">
                                    <?php if ($m['origen'] === 'manual' && $m['id_manual'] !== null): ?>
                                        <form action="../controllers/ingresos_egresos_controller.php" method="POST"
                                              onsubmit="return confirm('¿Eliminar este movimiento manual?');">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int)$m['id_manual'] ?>">
                                            <input type="hidden" name="desde" value="<?= htmlspecialchars($desde) ?>">
                                            <input type="hidden" name="hasta" value="<?= htmlspecialchars($hasta) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1" title="Eliminar">&times;</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-secondary fw-bold">
                            <td colspan="5" class="text-end">TOTALES DEL PERÍODO:</td>
                            <td class="text-end text-success text-nowrap"><?= $moneda ?><?= number_format($totalIngresos, 2) ?></td>
                            <td class="text-end text-danger text-nowrap"><?= $moneda ?><?= number_format($totalEgresos, 2) ?></td>
                            <td class="text-end text-nowrap <?= $balanceNeto >= 0 ? 'text-primary' : 'text-danger' ?>">
                                <?= $moneda ?><?= number_format($balanceNeto, 2) ?>
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Registrar Gasto Operativo / Otro Ingreso -->
<div class="modal fade" id="modalMovimiento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/ingresos_egresos_controller.php" method="POST">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="crear">
                <input type="hidden" name="desde" value="<?= htmlspecialchars($desde) ?>">
                <input type="hidden" name="hasta" value="<?= htmlspecialchars($hasta) ?>">

                <div class="modal-header">
                    <h5 class="modal-title">Registrar Gasto u Otro Ingreso</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Tipo *</label>
                            <select name="tipo" id="mov_tipo" class="form-select" required>
                                <option value="GASTO">EGRESO (Gasto operativo)</option>
                                <option value="INGRESO">INGRESO (Entrada extra)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Fecha *</label>
                            <input type="date" name="fecha" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Categoría *</label>
                            <select name="categoria" id="mov_categoria" class="form-select" required></select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Método *</label>
                            <select name="metodo_pago" class="form-select" required>
                                <option value="EFECTIVO">EFECTIVO</option>
                                <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                                <option value="TARJETA">TARJETA</option>
                                <option value="CHEQUE">CHEQUE</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Monto *</label>
                        <input type="number" step="0.01" min="0.01" name="monto" class="form-control fw-bold" placeholder="0.00" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Concepto / Descripción *</label>
                        <input type="text" name="concepto" class="form-control" placeholder="Ej: Pago de energía eléctrica diciembre" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Referencia / N° Recibo</label>
                        <input type="text" name="referencia" class="form-control" placeholder="Opcional">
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const categorias = {
        GASTO: ['Alquiler', 'Energía / Agua / Internet', 'Planilla / Salarios', 'Transporte / Fletes', 'Mantenimiento', 'Papelería / Limpieza', 'Retiro Propietario', 'Otro Gasto'],
        INGRESO: ['Aporte de Capital', 'Comisión / Servicio', 'Devolución / Reembolso', 'Otro Ingreso']
    };

    const selTipo = document.getElementById('mov_tipo');
    const selCat  = document.getElementById('mov_categoria');

    function llenarCategorias() {
        const lista = categorias[selTipo.value] || [];
        selCat.innerHTML = lista.map(c => `<option value="${c}">${c}</option>`).join('');
    }
    selTipo.addEventListener('change', llenarCategorias);
    llenarCategorias();
</script>
</body>
</html>
