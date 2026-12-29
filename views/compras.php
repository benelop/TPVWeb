<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'compras');

$proveedores = $pdo->query("SELECT id, nombre FROM proveedores ORDER BY nombre ASC")->fetchAll();
$productos   = $pdo->query("SELECT id, codigo_barras, nombre, moneda, costo_promedio FROM productos ORDER BY nombre ASC")->fetchAll();

$compras = $pdo->query("
    SELECT 
        c.*,
        p.nombre AS proveedor,
        u.nombre AS usuario,
        COALESCE(SUM(pp.monto), 0) AS total_pagado,
        (c.total - COALESCE(SUM(pp.monto), 0)) AS saldo_pendiente,
        DATEDIFF(c.fecha_vencimiento, CURDATE()) AS dias_restantes
    FROM compras c
    INNER JOIN proveedores p ON c.id_proveedor = p.id
    INNER JOIN usuarios u ON c.id_usuario = u.id
    LEFT JOIN pagos_proveedores pp ON pp.id_compra = c.id
    GROUP BY c.id
    ORDER BY c.id DESC
")->fetchAll();

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$idEditar = (int)($_GET['editar'] ?? 0);
$compraEditar = null;
$detallesEditar = [];
if ($idEditar > 0) {
    $stmtEdit = $pdo->prepare("SELECT * FROM compras WHERE id = ?");
    $stmtEdit->execute([$idEditar]);
    $compraEditar = $stmtEdit->fetch() ?: null;

    if ($compraEditar) {
        $stmtDet = $pdo->prepare("SELECT id_producto, cantidad, costo_unitario FROM detalle_compras WHERE id_compra = ? ORDER BY id ASC");
        $stmtDet->execute([$idEditar]);
        $detallesEditar = $stmtDet->fetchAll();
    }
}
$editando = $compraEditar !== null;
$esCreditoEditar = $editando && $compraEditar['tipo_pago'] === 'CREDITO';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Compras - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="mb-0">Registro de Compras</h3>
            <span class="badge bg-secondary fs-6" id="contador-compras"><?= count($compras) ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 300px;">
                <input type="text" id="buscar-compra" class="form-control" placeholder="Buscar factura, proveedor, estado..." autocomplete="off">
                <button type="button" id="limpiar-busqueda" class="btn btn-outline-secondary" title="Limpiar búsqueda" style="display: none;">&times;</button>
            </div>
            <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalCompra">
                + Nueva Compra
            </button>
        </div>
    </div>

    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2">Compra registrada. El inventario, costo promedio y Kardex se actualizaron correctamente.</div>
    <?php elseif ($msg === 'actualizado'): ?>
        <div class="alert alert-success py-2">Compra actualizada. El inventario, costo promedio y Kardex se recalcularon correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-warning py-2">Compra eliminada. Se revirtió el stock y se eliminaron sus movimientos del Kardex.</div>
    <?php elseif ($msg === 'abonado'): ?>
        <div class="alert alert-success py-2">Pago al proveedor registrado correctamente.</div>
    <?php elseif ($error === 'abono'): ?>
        <div class="alert alert-danger py-2">Error al registrar el pago. Verifica que el monto no supere el saldo pendiente.</div>
    <?php elseif ($error === 'datos_incompletos'): ?>
        <div class="alert alert-danger py-2">Error: Selecciona un proveedor, número de factura y al menos un producto válido.</div>
    <?php elseif ($error === 'con_pagos'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar: esta compra ya tiene pagos o abonos registrados.</div>
    <?php elseif ($error === 'sin_stock_revertir'): ?>
        <div class="alert alert-danger py-2">No se puede aplicar el cambio: parte de ese inventario ya fue vendido y el stock quedaría negativo.</div>
    <?php elseif ($error === 'total_menor_pagado'): ?>
        <div class="alert alert-danger py-2">No se puede guardar: el nuevo total de la factura es menor a lo que ya se pagó.</div>
    <?php elseif ($error === 'no_encontrada'): ?>
        <div class="alert alert-danger py-2">La compra solicitada no existe.</div>
    <?php elseif ($error === 'transaccion'): ?>
        <div class="alert alert-danger py-2">Error al procesar la compra. No se aplicaron cambios al inventario.</div>
    <?php endif; ?>

    <!-- Tabla a ancho completo -->
    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Fecha Registro</th>
                        <th>Fecha Factura</th>
                        <th>N° Factura</th>
                        <th>Proveedor</th>
                        <th>Tipo Pago</th>
                        <th>Vencimiento</th>
                        <th>Estado</th>
                        <th>Total</th>
                        <th>Pagado</th>
                        <th>Saldo</th>
                        <th>Registró</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tabla-compras">
                    <?php if (empty($compras)): ?>
                        <tr><td colspan="12" class="text-center text-muted py-4">No hay compras registradas aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($compras as $c): ?>
                            <?php
                                $badgeEstado = match ($c['estado']) {
                                    'PAGADA'    => 'bg-success',
                                    'PARCIAL'   => 'bg-warning text-dark',
                                    default     => 'bg-danger'
                                };
                                $saldo = ($c['estado'] === 'PAGADA') ? 0 : max(0, (float)$c['saldo_pendiente']);
                                $diasRestantes = $c['dias_restantes'] !== null ? (int)$c['dias_restantes'] : null;
                                $tienePagos = (float)$c['total_pagado'] > 0;
                                $enEdicion = $editando && (int)$compraEditar['id'] === (int)$c['id'];
                                $fechaFacStr = !empty($c['fecha_factura']) ? date('d/m/Y', strtotime($c['fecha_factura'])) : '-';
                                $textoBusqueda = $c['numero_factura'] . ' ' . $fechaFacStr . ' ' . $c['proveedor'] . ' ' . $c['tipo_pago'] . ' ' . $c['estado'];
                            ?>
                            <tr class="fila-compra <?= $enEdicion ? 'table-warning' : '' ?>" data-busqueda="<?= htmlspecialchars($textoBusqueda) ?>">
                                <td><?= date('d/m/Y H:i', strtotime($c['fecha'])) ?></td>
                                <td><?= $fechaFacStr ?></td>
                                <td><code><?= htmlspecialchars($c['numero_factura']) ?></code></td>
                                <td><strong><?= htmlspecialchars($c['proveedor']) ?></strong></td>
                                <td>
                                    <span class="badge <?= $c['tipo_pago'] === 'CREDITO' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                        <?= $c['tipo_pago'] ?>
                                    </span>
                                    <?php if ($c['tipo_pago'] === 'CREDITO' && (int)$c['dias_credito'] > 0): ?>
                                        <small class="text-muted d-block"><?= (int)$c['dias_credito'] ?> días</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($c['fecha_vencimiento']): ?>
                                        <?= date('d/m/Y', strtotime($c['fecha_vencimiento'])) ?>
                                        <?php if ($c['estado'] !== 'PAGADA' && $diasRestantes !== null): ?>
                                            <?php if ($diasRestantes < 0): ?>
                                                <span class="badge bg-danger d-block mt-1">Vencida (<?= abs($diasRestantes) ?>d)</span>
                                            <?php elseif ($diasRestantes === 0): ?>
                                                <span class="badge bg-warning text-dark d-block mt-1">Vence hoy</span>
                                            <?php elseif ($diasRestantes <= 5): ?>
                                                <span class="badge bg-warning text-dark d-block mt-1">Faltan <?= $diasRestantes ?>d</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-dark border d-block mt-1">Faltan <?= $diasRestantes ?>d</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= $badgeEstado ?>"><?= $c['estado'] ?></span></td>
                                <td><strong><?= number_format($c['total'], 2) ?></strong></td>
                                <td class="text-success"><?= number_format($c['total_pagado'], 2) ?></td>
                                <td>
                                    <?php if ($saldo > 0): ?>
                                        <strong class="text-danger"><?= number_format($saldo, 2) ?></strong>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td><small class="text-muted"><?= htmlspecialchars($c['usuario']) ?></small></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 align-items-center">
                                        <?php if ($c['estado'] !== 'PAGADA'): ?>
                                            <button type="button" class="btn btn-success btn-sm"
                                                    data-id="<?= (int)$c['id'] ?>"
                                                    data-proveedor="<?= htmlspecialchars($c['proveedor'], ENT_QUOTES) ?>"
                                                    data-factura="<?= htmlspecialchars($c['numero_factura'], ENT_QUOTES) ?>"
                                                    data-saldo="<?= number_format($saldo, 2, '.', '') ?>"
                                                    onclick="abrirModalPagoProv(this)">
                                                Abonar / Pagar
                                            </button>
                                        <?php endif; ?>
                                        <a href="compras.php?editar=<?= (int)$c['id'] ?>" class="btn btn-warning btn-sm">Editar</a>
                                        <form action="../controllers/compras_controller.php" method="POST" onsubmit="return confirm('¿Eliminar esta compra? Se revertirá el stock y su registro en el Kardex.');">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" <?= $tienePagos ? 'disabled title="Tiene pagos registrados"' : '' ?>>Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="sin-resultados" style="display: none;">
                            <td colspan="12" class="text-center text-muted py-4">No se encontraron compras para esa búsqueda.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Nueva Compra -->
<div class="modal fade" id="modalCompra" tabindex="-1" aria-labelledby="modalCompraLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/compras_controller.php" method="POST" id="formCompra">
                <input type="hidden" name="accion" value="<?= $editando ? 'editar' : 'crear' ?>">
                <?php if ($editando): ?>
                    <input type="hidden" name="id" value="<?= (int)$compraEditar['id'] ?>">
                <?php endif; ?>

                <div class="modal-header <?= $editando ? 'bg-warning-subtle' : '' ?>">
                    <h5 class="modal-title" id="modalCompraLabel">
                        <?= $editando ? 'Editar Compra ' . htmlspecialchars($compraEditar['numero_factura']) : 'Registrar Nueva Compra' ?>
                    </h5>
                    <?php if ($editando): ?>
                        <a href="compras.php" class="btn-close" aria-label="Cerrar"></a>
                    <?php else: ?>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    <?php endif; ?>
                </div>

                <div class="modal-body">
                    <!-- Datos de cabecera -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Proveedor *</label>
                            <select name="id_proveedor" class="form-select" required>
                                <option value="">-- Seleccione --</option>
                                <?php foreach ($proveedores as $p): ?>
                                    <option value="<?= $p['id'] ?>" <?= ($editando && (int)$compraEditar['id_proveedor'] === (int)$p['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($p['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">N° Factura *</label>
                            <input type="text" name="numero_factura" class="form-control" placeholder="Ej: FAC-00123" value="<?= $editando ? htmlspecialchars($compraEditar['numero_factura']) : '' ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Fecha de Factura *</label>
                            <input type="date" name="fecha_factura" id="fecha_factura" class="form-control" value="<?= $editando && !empty($compraEditar['fecha_factura']) ? htmlspecialchars($compraEditar['fecha_factura']) : date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Tipo de Pago *</label>
                            <select name="tipo_pago" id="tipo_pago" class="form-select" required>
                                <option value="CONTADO" <?= (!$editando || $compraEditar['tipo_pago'] === 'CONTADO') ? 'selected' : '' ?>>CONTADO</option>
                                <option value="CREDITO" <?= $esCreditoEditar ? 'selected' : '' ?>>CRÉDITO</option>
                            </select>
                        </div>
                        <div class="col-md-3 grupo-credito" style="<?= $esCreditoEditar ? '' : 'display: none;' ?>">
                            <label class="form-label">Días Crédito *</label>
                            <input type="number" min="1" name="dias_credito" id="dias_credito" class="form-control" placeholder="Ej: 30" value="<?= $esCreditoEditar && (int)$compraEditar['dias_credito'] > 0 ? (int)$compraEditar['dias_credito'] : '' ?>" <?= $esCreditoEditar ? 'required' : '' ?>>
                        </div>
                        <div class="col-md-3 grupo-credito" style="<?= $esCreditoEditar ? '' : 'display: none;' ?>">
                            <label class="form-label">Fecha Vencimiento *</label>
                            <input type="date" name="fecha_vencimiento" id="fecha_vencimiento" class="form-control" value="<?= $esCreditoEditar ? htmlspecialchars($compraEditar['fecha_vencimiento'] ?? '') : '' ?>" <?= $esCreditoEditar ? 'required' : '' ?>>
                        </div>
                    </div>

                    <!-- Detalle de productos -->
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0 fw-bold">Productos de la Factura</h6>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="btnAgregarFila">+ Agregar Producto</button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle" id="tablaDetalle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 45%;">Producto</th>
                                    <th style="width: 15%;">Cantidad</th>
                                    <th style="width: 18%;">Costo Unitario</th>
                                    <th style="width: 15%;">Subtotal</th>
                                    <th style="width: 7%;"></th>
                                </tr>
                            </thead>
                            <tbody id="cuerpoDetalle">
                                <!-- Las filas se insertan con JS -->
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <div class="fs-5 fw-bold">
                            Total Compra: <span id="totalCompra" class="text-primary">0.00</span>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <?php if ($editando): ?>
                        <a href="compras.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-warning">Actualizar Compra y Recalcular Inventario</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar Compra e Ingresar a Inventario</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Abono / Cancelación a Proveedor -->
<div class="modal fade" id="modalPagoProv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/pagos_proveedores_controller.php" method="POST">
                <input type="hidden" name="id_compra" id="pago_id_compra">
                <div class="modal-header bg-success-subtle">
                    <h5 class="modal-title">Registrar Pago a Proveedor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        Proveedor: <strong id="pago_proveedor"></strong><br>
                        Factura: <code id="pago_factura"></code><br>
                        Saldo Pendiente: <strong class="text-danger" id="pago_saldo_txt"></strong>
                    </p>
                    <div class="mb-2">
                        <label class="form-label">Monto a Pagar *</label>
                        <input type="number" step="0.01" min="0.01" name="monto" id="pago_monto" class="form-control fw-bold" required>
                        <small class="text-muted">Deja el monto completo para cancelar, o escribe uno menor para abonar.</small>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Método de Pago *</label>
                        <select name="metodo_pago" class="form-select" required>
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="CHEQUE">CHEQUE</option>
                            <option value="TARJETA">TARJETA</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Referencia / N° Comprobante</label>
                        <input type="text" name="referencia" class="form-control" placeholder="Opcional (ej. N° cheque o transferencia)">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">Guardar Pago</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Catálogo de productos desde PHP
    const productosData  = <?= json_encode($productos) ?>;
    const detallesEditar = <?= json_encode($detallesEditar) ?>;

    const modalEl           = document.getElementById('modalCompra');
    const selectTipoPago    = document.getElementById('tipo_pago');
    const inputFechaFactura = document.getElementById('fecha_factura');
    const gruposCredito     = document.querySelectorAll('.grupo-credito');
    const inputDias         = document.getElementById('dias_credito');
    const inputVenc         = document.getElementById('fecha_vencimiento');
    const cuerpoDetalle     = document.getElementById('cuerpoDetalle');
    const btnAgregarFila    = document.getElementById('btnAgregarFila');
    const totalCompraEl     = document.getElementById('totalCompra');

    function calcularVencimiento() {
        const dias = parseInt(inputDias.value, 10);
        if (selectTipoPago.value !== 'CREDITO' || isNaN(dias) || dias <= 0) {
            if (!inputDias.value) inputVenc.value = '';
            return;
        }

        let fecha;
        if (inputFechaFactura.value) {
            const [y, m, d] = inputFechaFactura.value.split('-').map(Number);
            fecha = new Date(y, m - 1, d);
        } else {
            fecha = new Date();
        }
        fecha.setDate(fecha.getDate() + dias);
        const anio = fecha.getFullYear();
        const mes  = String(fecha.getMonth() + 1).padStart(2, '0');
        const dia  = String(fecha.getDate()).padStart(2, '0');
        inputVenc.value = `${anio}-${mes}-${dia}`;
    }

    // Mostrar/ocultar campos de crédito y calcular vencimiento
    selectTipoPago.addEventListener('change', () => {
        const esCredito = selectTipoPago.value === 'CREDITO';
        gruposCredito.forEach(el => el.style.display = esCredito ? '' : 'none');
        inputDias.required = esCredito;
        inputVenc.required = esCredito;
        if (!esCredito) {
            inputDias.value = '';
            inputVenc.value = '';
        } else {
            calcularVencimiento();
        }
    });

    inputDias.addEventListener('input', calcularVencimiento);
    inputFechaFactura.addEventListener('change', calcularVencimiento);

    function poblarSelectProductos(selectEl) {
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Seleccione producto --';
        selectEl.appendChild(placeholder);

        productosData.forEach(p => {
            const sim = p.moneda === 'USD' ? '$' : 'C$';
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.dataset.costo = p.costo_promedio;
            opt.textContent = `[${p.codigo_barras}] ${p.nombre} (${sim})`;
            selectEl.appendChild(opt);
        });
    }

    function agregarFila(item = null) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="producto_id[]" class="form-select form-select-sm select-prod" required></select>
            </td>
            <td>
                <input type="number" step="0.01" min="0.01" name="cantidad[]" class="form-control form-control-sm input-cant" value="1" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" name="costo_unitario[]" class="form-control form-control-sm input-costo" value="0.00" required>
            </td>
            <td class="text-end fw-bold subtotal-fila">0.00</td>
            <td class="text-center">
                <button type="button" class="btn btn-outline-danger btn-sm btn-quitar">&times;</button>
            </td>
        `;

        // Al elegir producto, precargar su último costo promedio como referencia
        const selProd  = tr.querySelector('.select-prod');
        const inpCant  = tr.querySelector('.input-cant');
        const inpCosto = tr.querySelector('.input-costo');
        poblarSelectProductos(selProd);

        if (item) {
            selProd.value  = String(item.id_producto);
            inpCant.value  = parseFloat(item.cantidad).toFixed(2);
            inpCosto.value = parseFloat(item.costo_unitario).toFixed(2);
        }

        selProd.addEventListener('change', () => {
            const opt = selProd.options[selProd.selectedIndex];
            if (opt && opt.dataset.costo) {
                inpCosto.value = parseFloat(opt.dataset.costo).toFixed(2);
                recalcularTotales();
            }
        });

        inpCant.addEventListener('input', recalcularTotales);
        inpCosto.addEventListener('input', recalcularTotales);
        tr.querySelector('.btn-quitar').addEventListener('click', () => {
            if (cuerpoDetalle.children.length > 1) {
                tr.remove();
                recalcularTotales();
            }
        });

        cuerpoDetalle.appendChild(tr);
    }

    function recalcularTotales() {
        let total = 0;
        cuerpoDetalle.querySelectorAll('tr').forEach(tr => {
            const cant  = parseFloat(tr.querySelector('.input-cant').value) || 0;
            const costo = parseFloat(tr.querySelector('.input-costo').value) || 0;
            const sub   = cant * costo;
            tr.querySelector('.subtotal-fila').textContent = sub.toFixed(2);
            total += sub;
        });
        totalCompraEl.textContent = total.toFixed(2);
    }

    btnAgregarFila.addEventListener('click', () => agregarFila());

    // Iniciar con filas existentes si está editando, o 1 fila nueva
    if (detallesEditar.length > 0) {
        detallesEditar.forEach(d => agregarFila(d));
        recalcularTotales();
    } else {
        agregarFila();
    }

    <?php if ($editando): ?>
        const modalEditar = new bootstrap.Modal(modalEl);
        modalEditar.show();
        modalEl.addEventListener('hidden.bs.modal', () => {
            window.location.href = 'compras.php';
        });
    <?php endif; ?>

    // Buscador en vivo de compras
    const inputBuscar   = document.getElementById('buscar-compra');
    const btnLimpiar    = document.getElementById('limpiar-busqueda');
    const filasCompra   = document.querySelectorAll('.fila-compra');
    const sinResultados = document.getElementById('sin-resultados');
    const contadorComp  = document.getElementById('contador-compras');

    function normalizarTexto(texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }

    function filtrarCompras() {
        const termino = normalizarTexto(inputBuscar.value);
        let visibles = 0;
        filasCompra.forEach(fila => {
            const coincide = termino === '' || normalizarTexto(fila.dataset.busqueda || '').includes(termino);
            fila.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
        });
        btnLimpiar.style.display = termino ? '' : 'none';
        contadorComp.textContent = termino ? `${visibles} / ${filasCompra.length}` : filasCompra.length;
        if (sinResultados) {
            sinResultados.style.display = (termino !== '' && visibles === 0) ? '' : 'none';
        }
    }

    inputBuscar.addEventListener('input', filtrarCompras);
    inputBuscar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            inputBuscar.value = '';
            filtrarCompras();
        }
    });
    btnLimpiar.addEventListener('click', () => {
        inputBuscar.value = '';
        filtrarCompras();
        inputBuscar.focus();
    });

    const modalPagoProv = new bootstrap.Modal(document.getElementById('modalPagoProv'));

    function abrirModalPagoProv(btn) {
        const idCompra  = btn.dataset.id;
        const proveedor = btn.dataset.proveedor;
        const factura   = btn.dataset.factura;
        const saldo     = parseFloat(btn.dataset.saldo);

        document.getElementById('pago_id_compra').value = idCompra;
        document.getElementById('pago_proveedor').textContent = proveedor;
        document.getElementById('pago_factura').textContent = factura;
        document.getElementById('pago_saldo_txt').textContent = saldo.toFixed(2);

        const inputMonto = document.getElementById('pago_monto');
        inputMonto.max = saldo.toFixed(2);
        inputMonto.value = saldo.toFixed(2); // Precarga el total para cancelar en 1 clic
        modalPagoProv.show();
    }
</script>

</body>
</html>
