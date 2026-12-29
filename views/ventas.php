<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'ventas');

$desde     = trim($_GET['desde'] ?? '');
$hasta     = trim($_GET['hasta'] ?? '');
$tipoPago  = $_GET['tipo_pago'] ?? '';
$estado    = $_GET['estado'] ?? '';
$metodo    = $_GET['metodo_pago'] ?? '';

$where  = [];
$params = [];

if ($desde !== '') {
    $where[]  = 'DATE(v.fecha) >= ?';
    $params[] = $desde;
}
if ($hasta !== '') {
    $where[]  = 'DATE(v.fecha) <= ?';
    $params[] = $hasta;
}
if (in_array($tipoPago, ['CONTADO', 'CREDITO'], true)) {
    $where[]  = 'v.tipo_pago = ?';
    $params[] = $tipoPago;
}
if (in_array($estado, ['PAGADA', 'PARCIAL', 'PENDIENTE'], true)) {
    $where[]  = 'v.estado = ?';
    $params[] = $estado;
}
if (in_array($metodo, ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA', 'CREDITO'], true)) {
    $where[]  = 'v.metodo_pago = ?';
    $params[] = $metodo;
}

$sqlWhere = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare("
    SELECT
        v.*,
        COALESCE(c.nombre, 'Cliente General') AS cliente,
        u.nombre AS cajero,
        COALESCE(pc.total_pagado, 0) AS total_pagado,
        COALESCE(dv.costo_total, 0) AS costo_total,
        COALESCE(dv.items_count, 0) AS items_count
    FROM ventas v
    LEFT JOIN clientes c ON v.id_cliente = c.id
    INNER JOIN usuarios u ON v.id_usuario = u.id
    LEFT JOIN (
        SELECT id_venta, SUM(monto) AS total_pagado
        FROM pagos_clientes
        GROUP BY id_venta
    ) pc ON pc.id_venta = v.id
    LEFT JOIN (
        SELECT id_venta, SUM(cantidad * costo_unitario) AS costo_total, COUNT(*) AS items_count
        FROM detalle_ventas
        GROUP BY id_venta
    ) dv ON dv.id_venta = v.id
    $sqlWhere
    ORDER BY v.fecha DESC, v.id DESC
");
$stmt->execute($params);
$ventas = $stmt->fetchAll();

// Resumen de indicadores
$totalVendido   = 0;
$totalContado   = 0;
$totalCredito   = 0;
$totalPendiente = 0;
$totalCosto     = 0;

foreach ($ventas as $v) {
    $monto = (float)$v['total'];
    $totalVendido += $monto;
    $totalCosto   += (float)$v['costo_total'];

    if ($v['tipo_pago'] === 'CREDITO') {
        $totalCredito += $monto;
        if ($v['estado'] !== 'PAGADA') {
            $totalPendiente += max(0, $monto - (float)$v['total_pagado']);
        }
    } else {
        $totalContado += $monto;
    }
}
$utilidadEstimada = $totalVendido - $totalCosto;
$simbolo = MONEDA;
$hayFiltros = ($desde !== '' || $hasta !== '' || $tipoPago !== '' || $estado !== '' || $metodo !== '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial de Ventas - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="mb-0">Historial de Ventas</h3>
            <span class="badge bg-secondary fs-6" id="contador-ventas"><?= count($ventas) ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 280px;">
                <input type="text" id="buscar-venta" class="form-control" placeholder="Buscar ticket, cliente, cajero..." autocomplete="off">
                <button type="button" id="limpiar-busqueda" class="btn btn-outline-secondary" title="Limpiar búsqueda" style="display: none;">&times;</button>
            </div>
            <a href="tpv.php" class="btn btn-primary btn-sm px-3">+ Nueva Venta</a>
        </div>
    </div>

    <!-- Tarjetas Resumen -->
    <div class="row g-3 mb-3">
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-start border-primary border-4 p-3 h-100">
                <small class="text-muted">Total Vendido</small>
                <strong class="fs-4 text-primary"><?= $simbolo ?><?= number_format($totalVendido, 2) ?></strong>
                <small class="text-muted"><?= count($ventas) ?> comprobante(s)</small>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-start border-success border-4 p-3 h-100">
                <small class="text-muted">Contado / Utilidad Est.</small>
                <strong class="fs-4 text-success"><?= $simbolo ?><?= number_format($totalContado, 2) ?></strong>
                <small class="text-muted">Utilidad bruta: <?= $simbolo ?><?= number_format($utilidadEstimada, 2) ?></small>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-start border-info border-4 p-3 h-100">
                <small class="text-muted">Ventas a Crédito</small>
                <strong class="fs-4 text-dark"><?= $simbolo ?><?= number_format($totalCredito, 2) ?></strong>
                <small class="text-muted">Facturadas a plazo</small>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-start border-danger border-4 p-3 h-100">
                <small class="text-muted">Saldo por Cobrar</small>
                <strong class="fs-4 text-danger"><?= $simbolo ?><?= number_format($totalPendiente, 2) ?></strong>
                <small><a href="cuentas_cobrar.php" class="text-decoration-none">Ver cuentas por cobrar &rarr;</a></small>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card shadow-sm p-3 mb-3">
        <form method="GET" action="ventas.php" class="row g-2 align-items-end">
            <div class="col-md-2 col-sm-6">
                <label class="form-label small mb-1">Desde</label>
                <input type="date" name="desde" class="form-control form-control-sm" value="<?= htmlspecialchars($desde) ?>">
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small mb-1">Hasta</label>
                <input type="date" name="hasta" class="form-control form-control-sm" value="<?= htmlspecialchars($hasta) ?>">
            </div>
            <div class="col-md-2 col-sm-4">
                <label class="form-label small mb-1">Condición</label>
                <select name="tipo_pago" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    <option value="CONTADO" <?= $tipoPago === 'CONTADO' ? 'selected' : '' ?>>CONTADO</option>
                    <option value="CREDITO" <?= $tipoPago === 'CREDITO' ? 'selected' : '' ?>>CRÉDITO</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-4">
                <label class="form-label small mb-1">Estado</label>
                <select name="estado" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="PAGADA" <?= $estado === 'PAGADA' ? 'selected' : '' ?>>PAGADA</option>
                    <option value="PARCIAL" <?= $estado === 'PARCIAL' ? 'selected' : '' ?>>PARCIAL</option>
                    <option value="PENDIENTE" <?= $estado === 'PENDIENTE' ? 'selected' : '' ?>>PENDIENTE</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-4">
                <label class="form-label small mb-1">Método de Pago</label>
                <select name="metodo_pago" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="EFECTIVO" <?= $metodo === 'EFECTIVO' ? 'selected' : '' ?>>EFECTIVO</option>
                    <option value="TARJETA" <?= $metodo === 'TARJETA' ? 'selected' : '' ?>>TARJETA</option>
                    <option value="TRANSFERENCIA" <?= $metodo === 'TRANSFERENCIA' ? 'selected' : '' ?>>TRANSFERENCIA</option>
                    <option value="CREDITO" <?= $metodo === 'CREDITO' ? 'selected' : '' ?>>CRÉDITO</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-dark btn-sm w-100">Filtrar</button>
                <?php if ($hayFiltros): ?>
                    <a href="ventas.php" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Tabla de Ventas -->
    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Comprobante</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Cajero</th>
                        <th>Condición</th>
                        <th>Pago</th>
                        <th>Estado</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Saldo</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody id="tabla-ventas">
                    <?php if (empty($ventas)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No hay ventas que coincidan con los filtros.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ventas as $v): ?>
                            <?php
                                $saldo = ($v['tipo_pago'] === 'CREDITO' && $v['estado'] !== 'PAGADA')
                                         ? max(0, (float)$v['total'] - (float)$v['total_pagado'])
                                         : 0;
                                $badgeEstado = match ($v['estado']) {
                                    'PAGADA'  => 'bg-success',
                                    'PARCIAL' => 'bg-warning text-dark',
                                    default   => 'bg-danger'
                                };
                                $textoBusqueda = $v['numero_comprobante'] . ' ' . $v['cliente'] . ' ' . $v['cajero'] . ' ' . $v['tipo_pago'] . ' ' . $v['metodo_pago'] . ' ' . $v['estado'];
                            ?>
                            <tr class="fila-venta" data-busqueda="<?= htmlspecialchars($textoBusqueda) ?>">
                                <td>
                                    <code><?= htmlspecialchars($v['numero_comprobante']) ?></code>
                                    <small class="text-muted d-block"><?= (int)$v['items_count'] ?> línea(s)</small>
                                </td>
                                <td><?= date('d/m/Y H:i', strtotime($v['fecha'])) ?></td>
                                <td><strong><?= htmlspecialchars($v['cliente']) ?></strong></td>
                                <td><small class="text-muted"><?= htmlspecialchars($v['cajero']) ?></small></td>
                                <td>
                                    <span class="badge <?= $v['tipo_pago'] === 'CREDITO' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                        <?= $v['tipo_pago'] ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($v['metodo_pago']) ?></td>
                                <td><span class="badge <?= $badgeEstado ?>"><?= $v['estado'] ?></span></td>
                                <td class="text-end fw-bold"><?= $simbolo ?><?= number_format((float)$v['total'], 2) ?></td>
                                <td class="text-end">
                                    <?php if ($saldo > 0): ?>
                                        <strong class="text-danger"><?= $simbolo ?><?= number_format($saldo, 2) ?></strong>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm"
                                            data-id="<?= (int)$v['id'] ?>"
                                            data-comprobante="<?= htmlspecialchars($v['numero_comprobante'], ENT_QUOTES) ?>"
                                            onclick="verTicket(this)">
                                        Ver Ticket
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="sin-resultados" style="display: none;">
                            <td colspan="10" class="text-center text-muted py-4">No se encontraron ventas para esa búsqueda.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Vista Previa / Reimpresión de Ticket -->
<div class="modal fade" id="modalTicketVenta" tabindex="-1" aria-labelledby="modalTicketVentaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title" id="modalTicketVentaLabel">
                    Ticket — <code id="ticket-venta-label"></code>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0" style="background: #f0f2f5;">
                <iframe id="iframe-ticket-venta" title="Ticket de Venta" style="width: 100%; height: 480px; border: 0;"></iframe>
            </div>
            <div class="modal-footer justify-content-between">
                <a id="link-abrir-ticket-venta" href="#" target="_blank" class="btn btn-outline-secondary btn-sm">Abrir en pestaña</a>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-success" onclick="imprimirTicketVenta()">Imprimir</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const modalTicketVenta = new bootstrap.Modal(document.getElementById('modalTicketVenta'));

    function verTicket(btn) {
        const id          = btn.dataset.id;
        const comprobante = btn.dataset.comprobante;
        const url         = `ticket.php?id=${encodeURIComponent(id)}`;

        document.getElementById('ticket-venta-label').textContent = comprobante;
        document.getElementById('iframe-ticket-venta').src = url;
        document.getElementById('link-abrir-ticket-venta').href = url;
        modalTicketVenta.show();
    }

    function imprimirTicketVenta() {
        const frame = document.getElementById('iframe-ticket-venta');
        if (frame && frame.contentWindow) {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        }
    }

    // Buscador en vivo
    const inputBuscar   = document.getElementById('buscar-venta');
    const btnLimpiar    = document.getElementById('limpiar-busqueda');
    const filasVenta    = document.querySelectorAll('.fila-venta');
    const sinResultados = document.getElementById('sin-resultados');
    const contadorVent  = document.getElementById('contador-ventas');

    function normalizarTexto(texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }

    function filtrarVentas() {
        const termino = normalizarTexto(inputBuscar.value);
        let visibles = 0;
        filasVenta.forEach(fila => {
            const coincide = termino === '' || normalizarTexto(fila.dataset.busqueda || '').includes(termino);
            fila.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
        });
        btnLimpiar.style.display = termino ? '' : 'none';
        contadorVent.textContent = termino ? `${visibles} / ${filasVenta.length}` : filasVenta.length;
        if (sinResultados) {
            sinResultados.style.display = (termino !== '' && visibles === 0) ? '' : 'none';
        }
    }

    inputBuscar.addEventListener('input', filtrarVentas);
    inputBuscar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            inputBuscar.value = '';
            filtrarVentas();
        }
    });
    btnLimpiar.addEventListener('click', () => {
        inputBuscar.value = '';
        filtrarVentas();
        inputBuscar.focus();
    });
</script>

</body>
</html>
