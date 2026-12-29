<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'productos');

$categorias = $pdo->query("SELECT id, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();
$productos  = $pdo->query("
    SELECT p.*, c.nombre AS categoria
    FROM productos p
    INNER JOIN categorias c ON p.id_categoria = c.id
    ORDER BY p.id DESC
")->fetchAll();

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$idEditar = (int)($_GET['editar'] ?? 0);
$productoEditar = null;
if ($idEditar > 0) {
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id = ?");
    $stmt->execute([$idEditar]);
    $productoEditar = $stmt->fetch() ?: null;
}
$editando    = $productoEditar !== null;
$monedaForm  = $editando ? $productoEditar['moneda'] : 'NIO';
$simboloForm = ($monedaForm === 'USD') ? '$' : 'C$';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Productos - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="mb-0">Catálogo e Inventario de Productos</h3>
            <span class="badge bg-secondary fs-6" id="contador-productos"><?= count($productos) ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 300px;">
                <input type="text" id="buscar-producto" class="form-control" placeholder="Buscar código, nombre o categoría..." autocomplete="off">
                <button type="button" id="limpiar-busqueda" class="btn btn-outline-secondary" title="Limpiar búsqueda" style="display: none;">&times;</button>
            </div>
            <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalProducto">
                + Agregar Producto
            </button>
        </div>
    </div>

    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2">Producto registrado correctamente.</div>
    <?php elseif ($msg === 'actualizado'): ?>
        <div class="alert alert-success py-2">Producto actualizado correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-warning py-2">Producto eliminado.</div>
    <?php elseif ($error === 'duplicado'): ?>
        <div class="alert alert-danger py-2">Error: Ese código de barras ya existe.</div>
    <?php elseif ($error === 'en_uso'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar: el producto ya tiene movimientos de compra o venta.</div>
    <?php endif; ?>

    <!-- Tabla a ancho completo -->
    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th>Stock Actual</th>
                        <th>Stock Mín.</th>
                        <th>Costo Prom.</th>
                        <th>Margen</th>
                        <th>Precio Venta</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tabla-productos">
                    <?php if (empty($productos)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay productos registrados aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($productos as $prod): ?>
                            <?php
                                $bajoStock = $prod['stock_actual'] <= $prod['stock_minimo'];
                                $simbolo   = ($prod['moneda'] === 'USD') ? '$' : 'C$';
                                $enEdicion = $editando && (int)$productoEditar['id'] === (int)$prod['id'];
                                $textoBusqueda = $prod['codigo_barras'] . ' ' . $prod['nombre'] . ' ' . $prod['categoria'] . ' ' . $prod['moneda'];
                            ?>
                            <tr class="fila-producto <?= $enEdicion ? 'table-warning' : '' ?>" data-busqueda="<?= htmlspecialchars($textoBusqueda) ?>">
                                <td><code><?= htmlspecialchars($prod['codigo_barras']) ?></code></td>
                                <td>
                                    <strong><?= htmlspecialchars($prod['nombre']) ?></strong>
                                    <span class="badge bg-secondary ms-1"><?= htmlspecialchars($prod['moneda']) ?></span>
                                </td>
                                <td><span class="text-muted"><?= htmlspecialchars($prod['categoria']) ?></span></td>
                                <td>
                                    <span class="badge <?= $bajoStock ? 'bg-danger' : 'bg-success' ?>">
                                        <?= number_format($prod['stock_actual'], 2) ?>
                                    </span>
                                </td>
                                <td><?= number_format($prod['stock_minimo'], 2) ?></td>
                                <td><?= $simbolo ?><?= number_format($prod['costo_promedio'], 2) ?></td>
                                <td><?= number_format($prod['margen_ganancia'], 1) ?>%</td>
                                <td><strong><?= $simbolo ?><?= number_format($prod['precio_venta'], 2) ?></strong></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="productos.php?editar=<?= (int)$prod['id'] ?>" class="btn btn-warning btn-sm">Editar</a>
                                        <form action="../controllers/productos_controller.php" method="POST" onsubmit="return confirm('¿Eliminar este producto?');">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int)$prod['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="sin-resultados" style="display: none;">
                            <td colspan="9" class="text-center text-muted py-4">No se encontraron productos para esa búsqueda.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Agregar / Editar Producto -->
<div class="modal fade" id="modalProducto" tabindex="-1" aria-labelledby="modalProductoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/productos_controller.php" method="POST">
                <div class="modal-header <?= $editando ? 'bg-warning-subtle' : '' ?>">
                    <h5 class="modal-title" id="modalProductoLabel">
                        <?= $editando ? 'Editar Producto' : 'Nuevo Producto' ?>
                    </h5>
                    <?php if ($editando): ?>
                        <a href="productos.php" class="btn-close" aria-label="Cerrar"></a>
                    <?php else: ?>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    <?php endif; ?>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="accion" value="<?= $editando ? 'editar' : 'crear' ?>">
                    <?php if ($editando): ?>
                        <input type="hidden" name="id" value="<?= (int)$productoEditar['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label">Código de Barras *</label>
                        <input type="text" name="codigo_barras" id="codigo_barras" class="form-control" value="<?= $editando ? htmlspecialchars($productoEditar['codigo_barras']) : '' ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Nombre del Producto *</label>
                        <input type="text" name="nombre" class="form-control" value="<?= $editando ? htmlspecialchars($productoEditar['nombre']) : '' ?>" required>
                    </div>
                    <div class="row">
                        <div class="col-7 mb-2">
                            <label class="form-label">Categoría *</label>
                            <select name="id_categoria" class="form-select" required>
                                <?php foreach ($categorias as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= ($editando && (int)$productoEditar['id_categoria'] === (int)$c['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5 mb-2">
                            <label class="form-label">Moneda *</label>
                            <select name="moneda" id="moneda" class="form-select" required>
                                <option value="NIO" <?= $monedaForm === 'NIO' ? 'selected' : '' ?>>NIO (C$)</option>
                                <option value="USD" <?= $monedaForm === 'USD' ? 'selected' : '' ?>>Dólar ($)</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">Costo (<span class="simbolo-moneda"><?= $simboloForm ?></span>)</label>
                            <input type="number" step="0.01" min="0" id="costo" name="costo_promedio" value="<?= $editando ? number_format((float)$productoEditar['costo_promedio'], 2, '.', '') : '0.00' ?>" class="form-control">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Margen (%)</label>
                            <input type="number" step="0.01" min="0" id="margen" name="margen_ganancia" value="<?= $editando ? number_format((float)$productoEditar['margen_ganancia'], 2, '.', '') : '30' ?>" class="form-control">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">Precio de Venta (<span class="simbolo-moneda"><?= $simboloForm ?></span>) *</label>
                            <input type="number" step="0.01" min="0.01" id="precio_venta" name="precio_venta" value="<?= $editando ? number_format((float)$productoEditar['precio_venta'], 2, '.', '') : '' ?>" class="form-control fw-bold" required>
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Stock Mínimo (Alerta)</label>
                            <input type="number" step="0.01" min="0" name="stock_minimo" value="<?= $editando ? number_format((float)$productoEditar['stock_minimo'], 2, '.', '') : '5' ?>" class="form-control">
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <?php if ($editando): ?>
                        <a href="productos.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-warning">Actualizar Producto</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar Producto</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS (necesario para el Modal) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const modalEl = document.getElementById('modalProducto');
    const selectMoneda = document.getElementById('moneda');
    const etiquetasSimbolo = document.querySelectorAll('.simbolo-moneda');
    const inputCosto  = document.getElementById('costo');
    const inputMargen = document.getElementById('margen');
    const inputPrecio = document.getElementById('precio_venta');

    // Enfocar código de barras al abrir el modal
    modalEl.addEventListener('shown.bs.modal', () => {
        document.getElementById('codigo_barras').focus();
    });

    <?php if ($editando): ?>
        // Abrir automáticamente el modal si estamos en modo edición
        const modalEditar = new bootstrap.Modal(modalEl);
        modalEditar.show();
        modalEl.addEventListener('hidden.bs.modal', () => {
            window.location.href = 'productos.php';
        });
    <?php endif; ?>

    selectMoneda.addEventListener('change', () => {
        const simbolo = selectMoneda.value === 'USD' ? '$' : 'C$';
        etiquetasSimbolo.forEach(el => el.textContent = simbolo);
    });

    function calcularPrecio() {
        const costo  = parseFloat(inputCosto.value) || 0;
        const margen = parseFloat(inputMargen.value) || 0;
        if (costo > 0 && margen >= 0 && margen < 100) {
            const precio = costo / (1 - (margen / 100));
            inputPrecio.value = precio.toFixed(2);
        }
    }

    function calcularMargen() {
        const costo  = parseFloat(inputCosto.value) || 0;
        const precio = parseFloat(inputPrecio.value) || 0;
        if (costo > 0 && precio > 0) {
            const margen = ((precio - costo) / precio) * 100;
            inputMargen.value = margen.toFixed(2);
        }
    }

    inputCosto.addEventListener('input', calcularPrecio);
    inputMargen.addEventListener('input', calcularPrecio);
    inputPrecio.addEventListener('input', calcularMargen);

    // Buscador en vivo del inventario
    const inputBuscar   = document.getElementById('buscar-producto');
    const btnLimpiar    = document.getElementById('limpiar-busqueda');
    const filasProducto = document.querySelectorAll('.fila-producto');
    const sinResultados = document.getElementById('sin-resultados');
    const contadorProd  = document.getElementById('contador-productos');

    function normalizarTexto(texto) {
        return texto
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function filtrarProductos() {
        const termino = normalizarTexto(inputBuscar.value);
        let visibles = 0;

        filasProducto.forEach(fila => {
            const contenido = normalizarTexto(fila.dataset.busqueda || '');
            const coincide  = termino === '' || contenido.includes(termino);
            fila.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
        });

        btnLimpiar.style.display = termino ? '' : 'none';
        contadorProd.textContent = termino ? `${visibles} / ${filasProducto.length}` : filasProducto.length;
        if (sinResultados) {
            sinResultados.style.display = (termino !== '' && visibles === 0) ? '' : 'none';
        }
    }

    inputBuscar.addEventListener('input', filtrarProductos);
    inputBuscar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            inputBuscar.value = '';
            filtrarProductos();
        }
    });
    btnLimpiar.addEventListener('click', () => {
        inputBuscar.value = '';
        filtrarProductos();
        inputBuscar.focus();
    });

    const inputCodigoBarras = document.getElementById('codigo_barras');
    const inputNombreProd   = document.querySelector('#modalProducto input[name="nombre"]');

    inputCodigoBarras.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            inputNombreProd.focus();
        }
    });
</script>

</body>
</html>
