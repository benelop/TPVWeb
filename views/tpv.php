<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'tpv');

$clientes  = $pdo->query("SELECT id, nombre FROM clientes ORDER BY id ASC")->fetchAll();
$productos = $pdo->query("
    SELECT id, codigo_barras, nombre, moneda, stock_actual, precio_venta
    FROM productos
    WHERE activo = 1
    ORDER BY nombre ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Punto de Venta - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .lista-productos { max-height: 70vh; overflow-y: auto; }
        .card-prod { cursor: pointer; transition: transform 0.1s; }
        .card-prod:hover { transform: scale(1.01); border-color: #0d6efd; }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-3">
    <div id="alerta-tpv"></div>
    <?php
    $cajaAbiertaTpv = $pdo->query("SELECT id FROM cajas WHERE estado = 'ABIERTA' LIMIT 1")->fetch();
    if (!$cajaAbiertaTpv):
    ?>
        <div class="alert alert-warning py-2 d-flex justify-content-between align-items-center mb-2">
            <span><strong>Aviso:</strong> La caja está cerrada. Abre un turno antes de cobrar en efectivo para que entre en el arqueo.</span>
            <a href="caja.php" class="btn btn-warning btn-sm fw-semibold">Abrir Caja</a>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- COLUMNA IZQUIERDA: Buscador y Catálogo -->
        <div class="col-lg-7">
            <div class="card shadow-sm p-3">
                <div class="input-group mb-3">
                    <span class="input-group-text bg-primary text-white fw-bold">Buscar / Código</span>
                    <input type="text" id="buscador" class="form-control form-control-lg" placeholder="Escanea código de barras o escribe el nombre..." autofocus autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary" onclick="abrirEscanerCamara()">
                        Cámara
                    </button>
                </div>

                <div class="row g-2 lista-productos" id="grid-productos">
                    <?php foreach ($productos as $p): ?>
                        <?php
                            $sinStock = (float)$p['stock_actual'] <= 0;
                            $simbolo  = $p['moneda'] === 'USD' ? '$' : 'C$';
                        ?>
                        <div class="col-md-4 col-sm-6 item-catalogo"
                             data-id="<?= (int)$p['id'] ?>"
                             data-codigo="<?= htmlspecialchars(strtolower($p['codigo_barras'])) ?>"
                             data-nombre="<?= htmlspecialchars(strtolower($p['nombre'])) ?>">
                            <div class="card h-100 card-prod <?= $sinStock ? 'opacity-50' : '' ?>"
                                 onclick="agregarAlCarrito(<?= (int)$p['id'] ?>)">
                                <div class="card-body p-2">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <small class="text-muted"><code><?= htmlspecialchars($p['codigo_barras']) ?></code></small>
                                        <span class="badge <?= $sinStock ? 'bg-danger' : 'bg-success' ?>">
                                            Stock: <?= number_format($p['stock_actual'], 2) ?>
                                        </span>
                                    </div>
                                    <h6 class="card-title mt-1 mb-1 text-truncate" title="<?= htmlspecialchars($p['nombre']) ?>">
                                        <?= htmlspecialchars($p['nombre']) ?>
                                    </h6>
                                    <div class="fw-bold text-primary fs-5">
                                        <?= $simbolo ?><?= number_format($p['precio_venta'], 2) ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- COLUMNA DERECHA: Carrito y Cobro -->
        <div class="col-lg-5">
            <div class="card shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0 fw-bold">Ticket de Venta</h5>
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="vaciarCarrito()">Vaciar</button>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label small mb-1">Cliente</label>
                        <div class="input-group input-group-sm">
                            <select id="id_cliente" class="form-select form-select-sm">
                                <?php if (empty($clientes)): ?>
                                    <option value="">Cliente General</option>
                                <?php else: ?>
                                    <?php foreach ($clientes as $cl): ?>
                                        <option value="<?= (int)$cl['id'] ?>"><?= htmlspecialchars($cl['nombre']) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalNuevoClienteTpv" title="Registrar nuevo cliente">+</button>
                        </div>
                    </div>
                    <div class="col-5" id="grupo-metodo-pago">
                        <label class="form-label small mb-1">Método de Pago</label>
                        <select id="metodo_pago" class="form-select form-select-sm">
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="TARJETA">TARJETA</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small mb-1">Condición</label>
                        <select id="tipo_pago" class="form-select form-select-sm">
                            <option value="CONTADO">CONTADO</option>
                            <option value="CREDITO">CRÉDITO</option>
                        </select>
                    </div>
                    <div class="col-3 grupo-credito-tpv" style="display: none;">
                        <label class="form-label small mb-1">Días</label>
                        <input type="number" min="1" id="dias_credito" class="form-control form-control-sm" value="15">
                    </div>
                    <div class="col-5 grupo-credito-tpv" style="display: none;">
                        <label class="form-label small mb-1">Vencimiento</label>
                        <input type="date" id="fecha_vencimiento" class="form-control form-control-sm">
                    </div>
                </div>

                <!-- Tabla del carrito -->
                <div class="table-responsive" style="max-height: 38vh; overflow-y: auto;">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Producto</th>
                                <th style="width: 90px;">Cant.</th>
                                <th class="text-end">Subtotal</th>
                                <th style="width: 35px;"></th>
                            </tr>
                        </thead>
                        <tbody id="cuerpo-carrito">
                            <tr><td colspan="4" class="text-center text-muted py-3">Agrega productos para comenzar</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Totales y Vuelto -->
                <div class="border-top pt-3 mt-3">
                    <div class="d-flex justify-content-between align-items-center fs-4 fw-bold mb-2">
                        <span>TOTAL:</span>
                        <span id="total-venta" class="text-primary">0.00</span>
                    </div>

                    <div class="row g-2 mb-3" id="grupo-efectivo">
                        <div class="col-6">
                            <label class="form-label small mb-1">Paga con:</label>
                            <input type="number" step="0.01" min="0" id="monto-recibido" class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Cambio / Vuelto:</label>
                            <input type="text" id="monto-cambio" class="form-control fw-bold bg-light" value="0.00" readonly>
                        </div>
                    </div>

                    <button type="button" id="btn-cobrar" class="btn btn-success btn-lg w-100 fw-bold" onclick="finalizarVenta()">
                        COBRAR Y REGISTRAR VENTA
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const catalogo = <?= json_encode($productos) ?>;
    let carrito = [];

    const buscador         = document.getElementById('buscador');
    const cuerpoCarrito    = document.getElementById('cuerpo-carrito');
    const totalVentaEl     = document.getElementById('total-venta');
    const montoRecibido    = document.getElementById('monto-recibido');
    const montoCambio      = document.getElementById('monto-cambio');
    const alertaTpv        = document.getElementById('alerta-tpv');
    const selectTipoPago   = document.getElementById('tipo_pago');
    const gruposCreditoTpv = document.querySelectorAll('.grupo-credito-tpv');
    const inputDiasTpv     = document.getElementById('dias_credito');
    const inputVencTpv     = document.getElementById('fecha_vencimiento');

    function actualizarVencimientoTpv() {
        const dias = parseInt(inputDiasTpv.value, 10);
        if (!isNaN(dias) && dias > 0) {
            const f = new Date();
            f.setDate(f.getDate() + dias);
            const anio = f.getFullYear();
            const mes  = String(f.getMonth() + 1).padStart(2, '0');
            const dia  = String(f.getDate()).padStart(2, '0');
            inputVencTpv.value = `${anio}-${mes}-${dia}`;
        }
    }

    const grupoMetodoPago = document.getElementById('grupo-metodo-pago');
    const grupoEfectivo   = document.getElementById('grupo-efectivo');
    const btnCobrar       = document.getElementById('btn-cobrar');

    selectTipoPago.addEventListener('change', () => {
        const esCredito = selectTipoPago.value === 'CREDITO';

        // Mostrar/ocultar días y vencimiento
        gruposCreditoTpv.forEach(el => el.style.display = esCredito ? '' : 'none');

        // Ocultar método de pago y cálculo de vuelto si es crédito
        grupoMetodoPago.style.display = esCredito ? 'none' : '';
        grupoEfectivo.style.display   = esCredito ? 'none' : '';

        if (esCredito) {
            actualizarVencimientoTpv();
            montoRecibido.value = '';
            montoCambio.value   = '0.00';
            btnCobrar.textContent = 'REGISTRAR VENTA A CRÉDITO';
            btnCobrar.classList.replace('btn-success', 'btn-primary');
        } else {
            btnCobrar.textContent = 'COBRAR Y REGISTRAR VENTA';
            btnCobrar.classList.replace('btn-primary', 'btn-success');
        }
    });
    inputDiasTpv.addEventListener('input', actualizarVencimientoTpv);

    function escapeHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    function mostrarAlerta(tipo, mensaje) {
        alertaTpv.innerHTML = `<div class="alert alert-${tipo} alert-dismissible fade show py-2">${mensaje}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
    }

    function agregarAlCarrito(idProducto) {
        const prod = catalogo.find(p => parseInt(p.id) === parseInt(idProducto));
        if (!prod) return;

        const stock = parseFloat(prod.stock_actual);
        if (stock <= 0) {
            mostrarAlerta('warning', `El producto <strong>${escapeHtml(prod.nombre)}</strong> no tiene stock disponible.`);
            return;
        }

        const existente = carrito.find(item => item.id === parseInt(prod.id));
        if (existente) {
            if (existente.cantidad + 1 > stock) {
                mostrarAlerta('warning', `Solo hay <strong>${stock}</strong> unidades disponibles de ${escapeHtml(prod.nombre)}.`);
                return;
            }
            existente.cantidad += 1;
        } else {
            carrito.push({
                id: parseInt(prod.id),
                nombre: prod.nombre,
                precio: parseFloat(prod.precio_venta),
                stock: stock,
                cantidad: 1
            });
        }

        renderCarrito();
    }

    function cambiarCantidad(id, nuevaCant) {
        const item = carrito.find(i => i.id === id);
        if (!item) return;

        const cant = parseFloat(nuevaCant);
        if (isNaN(cant) || cant <= 0) {
            quitarDelCarrito(id);
            return;
        }
        if (cant > item.stock) {
            mostrarAlerta('warning', `Stock máximo para ${escapeHtml(item.nombre)}: ${item.stock}`);
            item.cantidad = item.stock;
        } else {
            item.cantidad = cant;
        }
        renderCarrito();
    }

    function quitarDelCarrito(id) {
        carrito = carrito.filter(i => i.id !== id);
        renderCarrito();
    }

    function vaciarCarrito() {
        carrito = [];
        montoRecibido.value = '';
        renderCarrito();
    }

    function renderCarrito() {
        if (carrito.length === 0) {
            cuerpoCarrito.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Agrega productos para comenzar</td></tr>';
            totalVentaEl.textContent = '0.00';
            calcularCambio();
            return;
        }

        let html = '';
        let total = 0;

        carrito.forEach(item => {
            const sub = item.cantidad * item.precio;
            total += sub;
            html += `
                <tr>
                    <td>
                        <small class="fw-bold">${escapeHtml(item.nombre)}</small><br>
                        <small class="text-muted">${item.precio.toFixed(2)} c/u</small>
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0.01" max="${item.stock}"
                               class="form-control form-control-sm"
                               value="${item.cantidad}"
                               onchange="cambiarCantidad(${item.id}, this.value)">
                    </td>
                    <td class="text-end fw-bold">${sub.toFixed(2)}</td>
                    <td class="text-center">
                        <button class="btn btn-outline-danger btn-sm py-0 px-1" onclick="quitarDelCarrito(${item.id})">&times;</button>
                    </td>
                </tr>
            `;
        });

        cuerpoCarrito.innerHTML = html;
        totalVentaEl.textContent = total.toFixed(2);
        calcularCambio();
    }

    function calcularCambio() {
        const total    = parseFloat(totalVentaEl.textContent) || 0;
        const recibido = parseFloat(montoRecibido.value) || 0;
        const cambio   = recibido - total;
        montoCambio.value = cambio > 0 ? cambio.toFixed(2) : '0.00';
    }

    montoRecibido.addEventListener('input', calcularCambio);

    // Buscador en vivo + soporte para lector de código de barras (Enter)
    buscador.addEventListener('input', () => {
        const q = buscador.value.toLowerCase().trim();
        document.querySelectorAll('.item-catalogo').forEach(el => {
            const coincide = q === '' || el.dataset.codigo.includes(q) || el.dataset.nombre.includes(q);
            el.style.display = coincide ? '' : 'none';
        });
    });

    // Sonido de confirmación o error (Web Audio API)
    function reproducirBeep(tipo = 'ok') {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.type = tipo === 'ok' ? 'sine' : 'square';
            osc.frequency.value = tipo === 'ok' ? 950 : 260;
            gain.gain.value = 0.08;

            osc.start();
            setTimeout(() => {
                osc.stop();
                ctx.close();
            }, tipo === 'ok' ? 90 : 220);
        } catch (e) {}
    }

    function procesarCodigoEscaneado(codigo) {
        const q = codigo.toLowerCase().trim();
        if (!q) return;

        const exacto = catalogo.find(p => p.codigo_barras.toLowerCase() === q);
        if (exacto) {
            agregarAlCarrito(exacto.id);
            reproducirBeep('ok');
            buscador.value = '';
            buscador.dispatchEvent(new Event('input'));
        } else {
            reproducirBeep('error');
            mostrarAlerta('danger', `Código no encontrado: <strong>${escapeHtml(codigo)}</strong>`);
            buscador.select();
        }
    }

    // 1. Escaneo cuando el cursor está en el buscador
    buscador.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            procesarCodigoEscaneado(buscador.value);
        }
    });

    // 2. Escaneo global (cuando el cursor NO está en un campo de texto)
    let bufferEscaner = '';
    let tiempoUltimaTecla = 0;

    document.addEventListener('keydown', (e) => {
        const tag = document.activeElement?.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
        if (e.ctrlKey || e.altKey || e.metaKey) return;

        const ahora = Date.now();
        // Si pasan más de 80ms entre teclas, es escritura normal y se reinicia
        if (ahora - tiempoUltimaTecla > 80) {
            bufferEscaner = '';
        }
        tiempoUltimaTecla = ahora;

        if (e.key === 'Enter' && bufferEscaner.length >= 3) {
            e.preventDefault();
            procesarCodigoEscaneado(bufferEscaner);
            bufferEscaner = '';
            buscador.focus();
        } else if (e.key.length === 1) {
            bufferEscaner += e.key;
        }
    });

    async function finalizarVenta() {
        if (carrito.length === 0) {
            mostrarAlerta('warning', 'Agrega al menos un producto al carrito.');
            return;
        }

        const btn = document.getElementById('btn-cobrar');
        btn.disabled = true;
        btn.textContent = 'Procesando...';

        try {
            const resp = await fetch('../controllers/ventas_controller.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id_cliente: document.getElementById('id_cliente').value,
                    metodo_pago: document.getElementById('metodo_pago').value,
                    tipo_pago: selectTipoPago.value,
                    dias_credito: inputDiasTpv.value,
                    fecha_vencimiento: inputVencTpv.value,
                    items: carrito.map(i => ({ id: i.id, cantidad: i.cantidad }))
                })
            });

            const data = await resp.json();

            if (data.ok) {
                const recibidoVal = parseFloat(montoRecibido.value) || 0;
                const params = new URLSearchParams({ id: data.id_venta });
                if (selectTipoPago.value === 'CONTADO' && recibidoVal > 0) {
                    params.set('recibido', recibidoVal.toFixed(2));
                }
                const ticketUrl = `ticket.php?${params.toString()}`;

                document.getElementById('ticket-comprobante-label').textContent = data.comprobante;
                document.getElementById('iframe-ticket').src = ticketUrl;
                document.getElementById('link-abrir-ticket').href = ticketUrl;

                const modalTicketEl = document.getElementById('modalTicket');
                const modalTicket   = bootstrap.Modal.getOrCreateInstance(modalTicketEl);
                modalTicketEl.addEventListener('hidden.bs.modal', () => {
                    window.location.reload();
                }, { once: true });
                modalTicket.show();
            } else {
                mostrarAlerta('danger', escapeHtml(data.error || 'No se pudo registrar la venta.'));
            }
        } catch (err) {
            mostrarAlerta('danger', 'Error de comunicación con el servidor.');
        } finally {
            btn.disabled = false;
            btn.textContent = selectTipoPago.value === 'CREDITO'
                ? 'REGISTRAR VENTA A CRÉDITO'
                : 'COBRAR Y REGISTRAR VENTA';
        }
    }

    function imprimirTicketActual() {
        const frame = document.getElementById('iframe-ticket');
        if (frame && frame.contentWindow) {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        }
    }

    async function guardarClienteRapido(e) {
        e.preventDefault();
        const form = e.target;
        const errBox = document.getElementById('error-cliente-tpv');
        errBox.classList.add('d-none');

        const formData = new FormData(form);
        formData.append('ajax', '1');
        formData.append('accion', 'crear');

        try {
            const resp = await fetch('../controllers/clientes_controller.php', {
                method: 'POST',
                body: formData
            });
            const data = await resp.json();

            if (data.ok) {
                const selectCli = document.getElementById('id_cliente');
                const opt = document.createElement('option');
                opt.value = data.cliente.id;
                opt.textContent = data.cliente.nombre;
                selectCli.appendChild(opt);
                selectCli.value = String(data.cliente.id);

                form.reset();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNuevoClienteTpv')).hide();
                mostrarAlerta('success', `Cliente <strong>${escapeHtml(data.cliente.nombre)}</strong> registrado y seleccionado.`);
            } else {
                errBox.textContent = data.error || 'No se pudo guardar el cliente.';
                errBox.classList.remove('d-none');
            }
        } catch (err) {
            errBox.textContent = 'Error de comunicación con el servidor.';
            errBox.classList.remove('d-none');
        }
    }
</script>

<!-- Modal Registro Rápido de Cliente desde TPV -->
<div class="modal fade" id="modalNuevoClienteTpv" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form onsubmit="guardarClienteRapido(event)">
                <div class="modal-header bg-primary-subtle">
                    <h5 class="modal-title">Nuevo Cliente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="error-cliente-tpv" class="alert alert-danger py-2 d-none"></div>
                    <div class="mb-2">
                        <label class="form-label">Nombre Completo / Razón Social *</label>
                        <input type="text" name="nombre" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Identificación (Cédula / RUC)</label>
                        <input type="text" name="identificacion" class="form-control">
                    </div>
                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">Teléfono</label>
                            <input type="text" name="telefono" class="form-control">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Correo</label>
                            <input type="email" name="correo" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar y Seleccionar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Vista Previa / Impresión de Ticket -->
<div class="modal fade" id="modalTicket" tabindex="-1" aria-labelledby="modalTicketLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success-subtle">
                <h5 class="modal-title" id="modalTicketLabel">
                    Venta Registrada — <code id="ticket-comprobante-label"></code>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0" style="background: #f0f2f5;">
                <iframe id="iframe-ticket" title="Ticket de Venta" style="width: 100%; height: 480px; border: 0;"></iframe>
            </div>
            <div class="modal-footer justify-content-between">
                <a id="link-abrir-ticket" href="#" target="_blank" class="btn btn-outline-secondary btn-sm">Abrir en pestaña</a>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-success" onclick="imprimirTicketActual()">Imprimir Ticket</button>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Nueva Venta</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Escáner por Cámara -->
<div class="modal fade" id="modalEscaner" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Escanear Código de Barras</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <div id="lector-camara" style="width: 100%;"></div>
                <small class="text-muted d-block mt-2">Apunta la cámara al código de barras del producto.</small>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
<script>
    const modalEscanerEl = document.getElementById('modalEscaner');
    const modalEscaner   = new bootstrap.Modal(modalEscanerEl);
    let lectorQr         = null;
    let escanerActivo    = false;

    function abrirEscanerCamara() {
        modalEscaner.show();
    }

    modalEscanerEl.addEventListener('shown.bs.modal', async () => {
        if (typeof Html5Qrcode === 'undefined') {
            mostrarAlerta('danger', 'No se pudo cargar la librería de escaneo por cámara.');
            modalEscaner.hide();
            return;
        }
        if (!lectorQr) {
            lectorQr = new Html5Qrcode('lector-camara');
        }
        try {
            escanerActivo = true;
            await lectorQr.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 260, height: 140 } },
                (codigoLeido) => {
                    if (!escanerActivo) return;
                    escanerActivo = false;
                    procesarCodigoEscaneado(codigoLeido);
                    modalEscaner.hide();
                }
            );
        } catch (err) {
            escanerActivo = false;
            mostrarAlerta('danger', 'No se pudo acceder a la cámara. Verifica permisos o conexión HTTPS.');
            modalEscaner.hide();
        }
    });

    modalEscanerEl.addEventListener('hidden.bs.modal', async () => {
        escanerActivo = false;
        if (lectorQr && lectorQr.isScanning) {
            try {
                await lectorQr.stop();
            } catch (e) {}
        }
        buscador.focus();
    });
</script>
</body>
</html>
