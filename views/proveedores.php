<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'proveedores');

$proveedores = $pdo->query("SELECT * FROM proveedores ORDER BY id DESC")->fetchAll();
$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$idEditar = (int)($_GET['editar'] ?? 0);
$proveedorEditar = null;
if ($idEditar > 0) {
    $stmt = $pdo->prepare("SELECT * FROM proveedores WHERE id = ?");
    $stmt->execute([$idEditar]);
    $proveedorEditar = $stmt->fetch() ?: null;
}
$editando = $proveedorEditar !== null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Proveedores - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="mb-0">Gestión de Proveedores</h3>
            <span class="badge bg-secondary fs-6" id="contador-proveedores"><?= count($proveedores) ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 300px;">
                <input type="text" id="buscar-proveedor" class="form-control" placeholder="Buscar nombre, RUC, teléfono..." autocomplete="off">
                <button type="button" id="limpiar-busqueda" class="btn btn-outline-secondary" title="Limpiar búsqueda" style="display: none;">&times;</button>
            </div>
            <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalProveedor">
                + Agregar Proveedor
            </button>
        </div>
    </div>

    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2">Proveedor registrado correctamente.</div>
    <?php elseif ($msg === 'actualizado'): ?>
        <div class="alert alert-success py-2">Proveedor actualizado correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-warning py-2">Proveedor eliminado.</div>
    <?php elseif ($error === 'duplicado'): ?>
        <div class="alert alert-danger py-2">Error: La identificación fiscal ya está registrada.</div>
    <?php elseif ($error === 'en_uso'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar: este proveedor ya tiene compras registradas.</div>
    <?php endif; ?>

    <!-- Tabla a ancho completo -->
    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Nombre / Razón Social</th>
                        <th>ID Fiscal (RUC/NIT)</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Dirección</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tabla-proveedores">
                    <?php if (empty($proveedores)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No hay proveedores registrados aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($proveedores as $p): ?>
                            <?php
                                $enEdicion = $editando && (int)$proveedorEditar['id'] === (int)$p['id'];
                                $textoBusqueda = ($p['nombre'] ?? '') . ' ' . ($p['identificacion_fiscal'] ?? '') . ' ' . ($p['telefono'] ?? '') . ' ' . ($p['correo'] ?? '') . ' ' . ($p['direccion'] ?? '');
                            ?>
                            <tr class="fila-proveedor <?= $enEdicion ? 'table-warning' : '' ?>" data-busqueda="<?= htmlspecialchars($textoBusqueda) ?>">
                                <td><strong><?= htmlspecialchars($p['nombre']) ?></strong></td>
                                <td><code><?= htmlspecialchars($p['identificacion_fiscal'] ?: '-') ?></code></td>
                                <td><?= htmlspecialchars($p['telefono'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($p['correo'] ?: '-') ?></td>
                                <td><small class="text-muted"><?= htmlspecialchars($p['direccion'] ?: '-') ?></small></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="proveedores.php?editar=<?= (int)$p['id'] ?>" class="btn btn-warning btn-sm">Editar</a>
                                        <form action="../controllers/proveedores_controller.php" method="POST" onsubmit="return confirm('¿Eliminar este proveedor?');">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="sin-resultados" style="display: none;">
                            <td colspan="6" class="text-center text-muted py-4">No se encontraron proveedores para esa búsqueda.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Agregar / Editar Proveedor -->
<div class="modal fade" id="modalProveedor" tabindex="-1" aria-labelledby="modalProveedorLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/proveedores_controller.php" method="POST">
                <div class="modal-header <?= $editando ? 'bg-warning-subtle' : '' ?>">
                    <h5 class="modal-title" id="modalProveedorLabel">
                        <?= $editando ? 'Editar Proveedor' : 'Nuevo Proveedor' ?>
                    </h5>
                    <?php if ($editando): ?>
                        <a href="proveedores.php" class="btn-close" aria-label="Cerrar"></a>
                    <?php else: ?>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    <?php endif; ?>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="accion" value="<?= $editando ? 'editar' : 'crear' ?>">
                    <?php if ($editando): ?>
                        <input type="hidden" name="id" value="<?= (int)$proveedorEditar['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label">Nombre / Razón Social *</label>
                        <input type="text" name="nombre" id="nombre_proveedor" class="form-control" value="<?= $editando ? htmlspecialchars($proveedorEditar['nombre']) : '' ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Identificación Fiscal (RUC/NIT)</label>
                        <input type="text" name="identificacion_fiscal" class="form-control" value="<?= $editando ? htmlspecialchars($proveedorEditar['identificacion_fiscal'] ?? '') : '' ?>">
                    </div>
                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">Teléfono</label>
                            <input type="text" name="telefono" class="form-control" value="<?= $editando ? htmlspecialchars($proveedorEditar['telefono'] ?? '') : '' ?>">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Correo</label>
                            <input type="email" name="correo" class="form-control" value="<?= $editando ? htmlspecialchars($proveedorEditar['correo'] ?? '') : '' ?>">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Dirección</label>
                        <input type="text" name="direccion" class="form-control" value="<?= $editando ? htmlspecialchars($proveedorEditar['direccion'] ?? '') : '' ?>">
                    </div>
                </div>

                <div class="modal-footer">
                    <?php if ($editando): ?>
                        <a href="proveedores.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-warning">Actualizar Proveedor</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar Proveedor</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const modalEl = document.getElementById('modalProveedor');

    modalEl.addEventListener('shown.bs.modal', () => {
        document.getElementById('nombre_proveedor').focus();
    });

    <?php if ($editando): ?>
        const modalEditar = new bootstrap.Modal(modalEl);
        modalEditar.show();
        modalEl.addEventListener('hidden.bs.modal', () => {
            window.location.href = 'proveedores.php';
        });
    <?php endif; ?>

    // Buscador en vivo de proveedores
    const inputBuscar     = document.getElementById('buscar-proveedor');
    const btnLimpiar      = document.getElementById('limpiar-busqueda');
    const filasProveedor  = document.querySelectorAll('.fila-proveedor');
    const sinResultados   = document.getElementById('sin-resultados');
    const contadorProv    = document.getElementById('contador-proveedores');

    function normalizarTexto(texto) {
        return texto
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function filtrarProveedores() {
        const termino = normalizarTexto(inputBuscar.value);
        let visibles = 0;

        filasProveedor.forEach(fila => {
            const contenido = normalizarTexto(fila.dataset.busqueda || '');
            const coincide  = termino === '' || contenido.includes(termino);
            fila.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
        });

        btnLimpiar.style.display = termino ? '' : 'none';
        contadorProv.textContent = termino ? `${visibles} / ${filasProveedor.length}` : filasProveedor.length;
        if (sinResultados) {
            sinResultados.style.display = (termino !== '' && visibles === 0) ? '' : 'none';
        }
    }

    inputBuscar.addEventListener('input', filtrarProveedores);
    inputBuscar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            inputBuscar.value = '';
            filtrarProveedores();
        }
    });
    btnLimpiar.addEventListener('click', () => {
        inputBuscar.value = '';
        filtrarProveedores();
        inputBuscar.focus();
    });
</script>

</body>
</html>
