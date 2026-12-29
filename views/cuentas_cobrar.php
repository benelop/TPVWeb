<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'cobros');

$creditos = $pdo->query("
    SELECT
        v.*,
        c.nombre AS cliente,
        COALESCE(SUM(pc.monto), 0) AS total_pagado,
        (v.total - COALESCE(SUM(pc.monto), 0)) AS saldo_pendiente,
        DATEDIFF(v.fecha_vencimiento, CURDATE()) AS dias_restantes
    FROM ventas v
    INNER JOIN clientes c ON v.id_cliente = c.id
    LEFT JOIN pagos_clientes pc ON pc.id_venta = v.id
    WHERE v.tipo_pago = 'CREDITO'
    GROUP BY v.id
    ORDER BY FIELD(v.estado, 'PENDIENTE', 'PARCIAL', 'PAGADA'), v.fecha_vencimiento ASC
")->fetchAll();

$totalPorCobrar = 0;
foreach ($creditos as $cr) {
    if ($cr['estado'] !== 'PAGADA') {
        $totalPorCobrar += (float)$cr['saldo_pendiente'];
    }
}

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cuentas por Cobrar - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center">
            <h3 class="mb-0">Cuentas por Cobrar (Créditos)</h3>
            <a href="estado_cuenta.php" class="btn btn-outline-dark btn-sm ms-2">Ver Estados de Cuenta</a>
        </div>
        <div class="card px-3 py-2 bg-white shadow-sm border-start border-danger border-4">
            <small class="text-muted">Total Cartera Pendiente</small>
            <strong class="fs-5 text-danger"><?= number_format($totalPorCobrar, 2) ?></strong>
        </div>
    </div>

    <?php if ($msg === 'abonado'): ?>
        <div class="alert alert-success py-2">Abono registrado correctamente. El saldo del cliente se ha actualizado.</div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger py-2">Error al registrar el abono. Verifica que el monto no supere el saldo pendiente.</div>
    <?php endif; ?>

    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Comprobante</th>
                        <th>Cliente</th>
                        <th>Fecha Venta</th>
                        <th>Vencimiento</th>
                        <th>Estado</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Pagado</th>
                        <th class="text-end">Saldo</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($creditos)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay ventas a crédito registradas aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($creditos as $cr): ?>
                            <?php
                                $saldo = (float)$cr['saldo_pendiente'];
                                $dias  = $cr['dias_restantes'];
                                $badgeEstado = match ($cr['estado']) {
                                    'PAGADA'  => 'bg-success',
                                    'PARCIAL' => 'bg-warning text-dark',
                                    default   => 'bg-danger'
                                };
                            ?>
                            <tr>
                                <td><code><?= htmlspecialchars($cr['numero_comprobante']) ?></code></td>
                                <td><strong><?= htmlspecialchars($cr['cliente']) ?></strong></td>
                                <td><?= date('d/m/Y', strtotime($cr['fecha'])) ?></td>
                                <td>
                                    <?= $cr['fecha_vencimiento'] ? date('d/m/Y', strtotime($cr['fecha_vencimiento'])) : '-' ?><br>
                                    <?php if ($cr['estado'] !== 'PAGADA' && $dias !== null): ?>
                                        <?php if ($dias < 0): ?>
                                            <span class="badge bg-danger">Vencida hace <?= abs($dias) ?> días</span>
                                        <?php elseif ($dias == 0): ?>
                                            <span class="badge bg-warning text-dark">Vence HOY</span>
                                        <?php elseif ($dias <= 5): ?>
                                            <span class="badge bg-warning text-dark">Vence en <?= $dias ?> días</span>
                                        <?php else: ?>
                                            <span class="badge bg-info text-dark">Faltan <?= $dias ?> días</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= $badgeEstado ?>"><?= $cr['estado'] ?></span></td>
                                <td class="text-end"><?= number_format($cr['total'], 2) ?></td>
                                <td class="text-end text-success"><?= number_format($cr['total_pagado'], 2) ?></td>
                                <td class="text-end fw-bold text-danger"><?= number_format($saldo, 2) ?></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 align-items-center">
                                        <a href="estado_cuenta.php?id_cliente=<?= (int)$cr['id_cliente'] ?>" class="btn btn-outline-primary btn-sm">
                                            Estado de Cuenta
                                        </a>
                                        <?php if ($cr['estado'] !== 'PAGADA'): ?>
                                            <button type="button" class="btn btn-success btn-sm"
                                                    data-id="<?= (int)$cr['id'] ?>"
                                                    data-cliente="<?= htmlspecialchars($cr['cliente'], ENT_QUOTES) ?>"
                                                    data-comprobante="<?= htmlspecialchars($cr['numero_comprobante'], ENT_QUOTES) ?>"
                                                    data-saldo="<?= number_format($saldo, 2, '.', '') ?>"
                                                    onclick="abrirModalAbono(this)">
                                                Registrar Cobro
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small ms-1">Liquidada</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Registrar Cobro -->
<div class="modal fade" id="modalAbono" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/pagos_clientes_controller.php" method="POST">
                <input type="hidden" name="id_venta" id="abono_id_venta">
                <div class="modal-header bg-success-subtle">
                    <h5 class="modal-title">Registrar Cobro a Cliente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        Cliente: <strong id="abono_cliente"></strong><br>
                        Comprobante: <code id="abono_comprobante"></code><br>
                        Saldo Pendiente: <strong class="text-danger" id="abono_saldo_txt"></strong>
                    </p>
                    <div class="mb-2">
                        <label class="form-label">Monto a Cobrar *</label>
                        <input type="number" step="0.01" min="0.01" name="monto" id="abono_monto" class="form-control fw-bold" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Método de Pago *</label>
                        <select name="metodo_pago" class="form-select" required>
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="TARJETA">TARJETA</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Referencia / Recibo</label>
                        <input type="text" name="referencia" class="form-control" placeholder="Opcional (ej. N° transferencia)">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">Guardar Cobro</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const modalAbono = new bootstrap.Modal(document.getElementById('modalAbono'));

    function abrirModalAbono(btn) {
        const idVenta     = btn.dataset.id;
        const cliente     = btn.dataset.cliente;
        const comprobante = btn.dataset.comprobante;
        const saldo       = parseFloat(btn.dataset.saldo);

        document.getElementById('abono_id_venta').value = idVenta;
        document.getElementById('abono_cliente').textContent = cliente;
        document.getElementById('abono_comprobante').textContent = comprobante;
        document.getElementById('abono_saldo_txt').textContent = saldo.toFixed(2);

        const inputMonto = document.getElementById('abono_monto');
        inputMonto.max = saldo.toFixed(2);
        inputMonto.value = saldo.toFixed(2);
        modalAbono.show();
    }
</script>

</body>
</html>
