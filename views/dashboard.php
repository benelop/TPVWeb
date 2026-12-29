<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'dashboard');

$moneda = defined('MONEDA') ? MONEDA : 'C$';

// Fecha legible en español (compatible con PHP 8+)
$diasSemana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$meses      = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaHoyTxt = $diasSemana[(int)date('w')] . ', ' . (int)date('j') . ' de ' . $meses[(int)date('n')] . ' de ' . date('Y');

// 1. KPI: Ventas del día
$ventasHoy = $pdo->query("
    SELECT
        COUNT(*) AS cantidad_ventas,
        COALESCE(SUM(total), 0) AS total_hoy,
        COALESCE(SUM(CASE WHEN tipo_pago = 'CONTADO' THEN total ELSE 0 END), 0) AS contado_hoy,
        COALESCE(SUM(CASE WHEN tipo_pago = 'CREDITO' THEN total ELSE 0 END), 0) AS credito_hoy
    FROM ventas
    WHERE DATE(fecha) = CURDATE()
")->fetch();

// 1b. Utilidad bruta estimada del día
$utilidadHoy = (float)$pdo->query("
    SELECT COALESCE(SUM((dv.precio_venta - dv.costo_unitario) * dv.cantidad), 0)
    FROM detalle_ventas dv
    INNER JOIN ventas v ON dv.id_venta = v.id
    WHERE DATE(v.fecha) = CURDATE()
")->fetchColumn();

// 2. KPI: Artículos con stock igual o debajo del mínimo
// (Si lo quieres estrictamente por debajo, cambia <= por <)
$stockAlerta = $pdo->query("
    SELECT
        COUNT(*) AS bajo_minimo,
        COALESCE(SUM(CASE WHEN stock_actual <= 0 THEN 1 ELSE 0 END), 0) AS agotados
    FROM productos
    WHERE activo = 1 AND stock_actual <= stock_minimo
")->fetch();

// 3. KPI: Cuentas por Cobrar (Clientes)
$cxc = $pdo->query("
    SELECT
        COUNT(*) AS facturas_pendientes,
        COALESCE(SUM(v.total - COALESCE(pc.pagado, 0)), 0) AS saldo_cobrar,
        COALESCE(SUM(CASE WHEN v.fecha_vencimiento < CURDATE() THEN 1 ELSE 0 END), 0) AS vencidas
    FROM ventas v
    LEFT JOIN (
        SELECT id_venta, SUM(monto) AS pagado
        FROM pagos_clientes
        GROUP BY id_venta
    ) pc ON pc.id_venta = v.id
    WHERE v.tipo_pago = 'CREDITO' AND v.estado IN ('PENDIENTE', 'PARCIAL')
")->fetch();

// 4. KPI: Cuentas por Pagar (Proveedores)
$cxp = $pdo->query("
    SELECT
        COUNT(*) AS facturas_pendientes,
        COALESCE(SUM(c.total - COALESCE(pp.pagado, 0)), 0) AS saldo_pagar
    FROM compras c
    LEFT JOIN (
        SELECT id_compra, SUM(monto) AS pagado
        FROM pagos_proveedores
        GROUP BY id_compra
    ) pp ON pp.id_compra = c.id
    WHERE c.tipo_pago = 'CREDITO' AND c.estado IN ('PENDIENTE', 'PARCIAL')
")->fetch();

// Lista rápida: Artículos bajo mínimo (top 8 más críticos)
$productosBajoMinimo = $pdo->query("
    SELECT p.codigo_barras, p.nombre, p.stock_actual, p.stock_minimo, c.nombre AS categoria
    FROM productos p
    INNER JOIN categorias c ON p.id_categoria = c.id
    WHERE p.activo = 1 AND p.stock_actual <= p.stock_minimo
    ORDER BY (p.stock_actual - p.stock_minimo) ASC, p.stock_actual ASC
    LIMIT 8
")->fetchAll();

// Lista rápida: Últimas ventas de hoy
$ultimasVentas = $pdo->query("
    SELECT v.numero_comprobante, v.fecha, v.tipo_pago, v.estado, v.total, cl.nombre AS cliente
    FROM ventas v
    LEFT JOIN clientes cl ON v.id_cliente = cl.id
    WHERE DATE(v.fecha) = CURDATE()
    ORDER BY v.id DESC
    LIMIT 6
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inicio - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        .kpi-card {
            border: 1px solid #e9ecef;
            border-radius: 0.75rem;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 .35rem .9rem rgba(0, 0, 0, .08) !important;
        }
        .kpi-icon {
            width: 48px;
            height: 48px;
            border-radius: 0.65rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.45rem;
            flex-shrink: 0;
        }
        .quick-tile {
            text-decoration: none;
            color: inherit;
            border: 1px solid #e9ecef;
            border-radius: 0.75rem;
            background: #fff;
            transition: all 0.15s ease;
        }
        .quick-tile:hover {
            transform: translateY(-3px);
            border-color: #0d6efd;
            box-shadow: 0 .4rem 1rem rgba(13, 110, 253, .12);
            color: #0d6efd;
        }
        .quick-tile-primary {
            background: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
        }
        .quick-tile-primary:hover {
            background: #0b5ed7;
            color: #fff;
            border-color: #0b5ed7;
        }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4 mb-5">
    <!-- Encabezado -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="mb-0 fw-bold">Panel de Control</h3>
            <small class="text-muted">
                Hola, <strong><?= htmlspecialchars($_SESSION['usuario_nombre']) ?></strong> &middot; <?= $fechaHoyTxt ?>
            </small>
        </div>
        <a href="tpv.php" class="btn btn-primary fw-semibold">
            <i class="bi bi-cart-plus me-1"></i> Nueva Venta
        </a>
    </div>

    <!-- TARJETAS KPI -->
    <div class="row g-3 mb-4">
        <!-- Ventas del Día -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm h-100 kpi-card border-start border-primary border-4">
                <div class="card-body d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <small class="text-muted text-uppercase fw-semibold">Ventas del Día</small>
                        <div class="fs-3 fw-bold text-primary mt-1">
                            <?= $moneda ?><?= number_format((float)$ventasHoy['total_hoy'], 2) ?>
                        </div>
                        <small class="text-muted d-block">
                            <?= (int)$ventasHoy['cantidad_ventas'] ?> ticket(s) &middot; Utilidad: <strong class="text-success"><?= $moneda ?><?= number_format($utilidadHoy, 2) ?></strong>
                        </small>
                        <small class="text-muted d-block">
                            Contado: <?= $moneda ?><?= number_format((float)$ventasHoy['contado_hoy'], 2) ?> | Crédito: <?= $moneda ?><?= number_format((float)$ventasHoy['credito_hoy'], 2) ?>
                        </small>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary">
                        <i class="bi bi-cash-coin"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stock debajo del mínimo -->
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="productos.php" class="text-decoration-none text-reset d-block h-100">
                <div class="card shadow-sm h-100 kpi-card border-start border-<?= (int)$stockAlerta['bajo_minimo'] > 0 ? 'danger' : 'success' ?> border-4">
                    <div class="card-body d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <small class="text-muted text-uppercase fw-semibold">Stock Bajo Mínimo</small>
                            <div class="fs-3 fw-bold text-<?= (int)$stockAlerta['bajo_minimo'] > 0 ? 'danger' : 'success' ?> mt-1">
                                <?= (int)$stockAlerta['bajo_minimo'] ?> <span class="fs-6 fw-normal text-muted">artículo(s)</span>
                            </div>
                            <small class="text-muted d-block">
                                <?php if ((int)$stockAlerta['bajo_minimo'] > 0): ?>
                                    Agotados (0): <strong class="text-danger"><?= (int)$stockAlerta['agotados'] ?></strong>
                                <?php else: ?>
                                    Inventario en niveles óptimos
                                <?php endif; ?>
                            </small>
                            <small class="text-primary d-block mt-1">Ver catálogo &rarr;</small>
                        </div>
                        <div class="kpi-icon bg-<?= (int)$stockAlerta['bajo_minimo'] > 0 ? 'danger' : 'success' ?>-subtle text-<?= (int)$stockAlerta['bajo_minimo'] > 0 ? 'danger' : 'success' ?>">
                            <i class="bi <?= (int)$stockAlerta['bajo_minimo'] > 0 ? 'bi-exclamation-triangle' : 'bi-check-circle' ?>"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>

        <!-- Cuentas por Cobrar -->
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="cuentas_cobrar.php" class="text-decoration-none text-reset d-block h-100">
                <div class="card shadow-sm h-100 kpi-card border-start border-warning border-4">
                    <div class="card-body d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <small class="text-muted text-uppercase fw-semibold">Por Cobrar (Clientes)</small>
                            <div class="fs-3 fw-bold text-dark mt-1">
                                <?= $moneda ?><?= number_format((float)$cxc['saldo_cobrar'], 2) ?>
                            </div>
                            <small class="text-muted d-block">
                                <?= (int)$cxc['facturas_pendientes'] ?> pendiente(s)
                                <?php if ((int)$cxc['vencidas'] > 0): ?>
                                    &middot; <strong class="text-danger"><?= (int)$cxc['vencidas'] ?> vencida(s)</strong>
                                <?php endif; ?>
                            </small>
                            <small class="text-primary d-block mt-1">Ir a cobros &rarr;</small>
                        </div>
                        <div class="kpi-icon bg-warning-subtle text-warning-emphasis">
                            <i class="bi bi-wallet2"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>

        <!-- Cuentas por Pagar -->
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="compras.php" class="text-decoration-none text-reset d-block h-100">
                <div class="card shadow-sm h-100 kpi-card border-start border-secondary border-4">
                    <div class="card-body d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <small class="text-muted text-uppercase fw-semibold">Por Pagar (Proveedores)</small>
                            <div class="fs-3 fw-bold text-dark mt-1">
                                <?= $moneda ?><?= number_format((float)$cxp['saldo_pagar'], 2) ?>
                            </div>
                            <small class="text-muted d-block">
                                <?= (int)$cxp['facturas_pendientes'] ?> factura(s) a crédito
                            </small>
                            <small class="text-primary d-block mt-1">Ir a compras &rarr;</small>
                        </div>
                        <div class="kpi-icon bg-secondary-subtle text-secondary">
                            <i class="bi bi-receipt-cutoff"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- MENÚ DE ACCESO RÁPIDO -->
    <div class="card shadow-sm p-3 mb-4 border-0">
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="bi bi-grid-fill text-primary"></i>
            <h5 class="mb-0 fw-bold">Acceso Rápido</h5>
        </div>
        <div class="row g-3">
            <div class="col-6 col-md-4 col-lg-3">
                <a href="tpv.php" class="quick-tile quick-tile-primary d-flex align-items-center gap-3 p-3 h-100 shadow-sm">
                    <i class="bi bi-calculator fs-2"></i>
                    <div>
                        <div class="fw-bold">Punto de Venta</div>
                        <small class="opacity-75">Cobrar y facturar</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="compras.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-truck fs-2 text-success"></i>
                    <div>
                        <div class="fw-bold">Compras</div>
                        <small class="text-muted">Ingresos y abonos</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="productos.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-box-seam fs-2 text-primary"></i>
                    <div>
                        <div class="fw-bold">Productos</div>
                        <small class="text-muted">Catálogo y stock</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="ventas.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-clock-history fs-2 text-info"></i>
                    <div>
                        <div class="fw-bold">Historial Ventas</div>
                        <small class="text-muted">Tickets y reportes</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="cuentas_cobrar.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-cash-stack fs-2 text-warning"></i>
                    <div>
                        <div class="fw-bold">Cobros</div>
                        <small class="text-muted">Cuentas por cobrar</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="clientes.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-people fs-2 text-secondary"></i>
                    <div>
                        <div class="fw-bold">Clientes</div>
                        <small class="text-muted">Cartera y créditos</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="proveedores.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-building fs-2 text-dark"></i>
                    <div>
                        <div class="fw-bold">Proveedores</div>
                        <small class="text-muted">Directorio y RUC</small>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="categorias.php" class="quick-tile d-flex align-items-center gap-3 p-3 h-100">
                    <i class="bi bi-tags fs-2 text-danger"></i>
                    <div>
                        <div class="fw-bold">Categorías</div>
                        <small class="text-muted">Organizar catálogo</small>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <!-- RESÚMENES OPERATIVOS -->
    <div class="row g-3">
        <!-- Artículos bajo mínimo -->
        <div class="col-lg-6">
            <div class="card shadow-sm p-3 h-100 border-0">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0 fw-bold">
                        <i class="bi bi-exclamation-diamond text-danger me-1"></i> Artículos por Reabastecer
                    </h5>
                    <a href="compras.php" class="btn btn-outline-primary btn-sm">Registrar Compra</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Stock</th>
                                <th class="text-center">Mínimo</th>
                                <th class="text-end">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($productosBajoMinimo)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        <i class="bi bi-check2-circle text-success fs-4 d-block mb-1"></i>
                                        Ningún producto está por debajo del stock mínimo.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($productosBajoMinimo as $p): ?>
                                    <?php $agotado = (float)$p['stock_actual'] <= 0; ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($p['nombre']) ?></strong><br>
                                            <small class="text-muted"><code><?= htmlspecialchars($p['codigo_barras']) ?></code> &middot; <?= htmlspecialchars($p['categoria']) ?></small>
                                        </td>
                                        <td class="text-center fw-bold text-danger"><?= number_format((float)$p['stock_actual'], 2) ?></td>
                                        <td class="text-center text-muted"><?= number_format((float)$p['stock_minimo'], 2) ?></td>
                                        <td class="text-end">
                                            <span class="badge <?= $agotado ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                                <?= $agotado ? 'Agotado' : 'Stock bajo' ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Últimas ventas de hoy -->
        <div class="col-lg-6">
            <div class="card shadow-sm p-3 h-100 border-0">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0 fw-bold">
                        <i class="bi bi-receipt text-primary me-1"></i> Últimas Ventas de Hoy
                    </h5>
                    <a href="ventas.php" class="btn btn-outline-secondary btn-sm">Ver Historial</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Comprobante</th>
                                <th>Cliente</th>
                                <th>Condición</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ultimasVentas)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        Aún no hay ventas registradas hoy.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ultimasVentas as $v): ?>
                                    <tr>
                                        <td>
                                            <code><?= htmlspecialchars($v['numero_comprobante']) ?></code><br>
                                            <small class="text-muted"><?= date('H:i', strtotime($v['fecha'])) ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($v['cliente'] ?? 'Consumidor Final') ?></td>
                                        <td>
                                            <span class="badge <?= $v['tipo_pago'] === 'CREDITO' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                                <?= $v['tipo_pago'] ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-bold"><?= $moneda ?><?= number_format((float)$v['total'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
