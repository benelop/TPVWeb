<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'clientes');

$clientes = $pdo->query("SELECT * FROM clientes ORDER BY id ASC")->fetchAll();
$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$idEditar = (int)($_GET['editar'] ?? 0);
$clienteEditar = null;
if ($idEditar > 0) {
    $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id = ?");
    $stmt->execute([$idEditar]);
    $clienteEditar = $stmt->fetch() ?: null;
}
$editando = $clienteEditar !== null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Clientes - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <h3 class="mb-0">Gestión de Clientes</h3>
            <span class="badge bg-secondary fs-6" id="contador-clientes"><?= count($clientes) ?></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="input-group input-group-sm" style="width: 300px;">
                <input type="text" id="buscar-cliente" class="form-control" placeholder="Buscar nombre, cédula/RUC, teléfono..." autocomplete="off">
                <button type="button" id="limpiar-busqueda" class="btn btn-outline-secondary" title="Limpiar búsqueda" style="display: none;">&times;</button>
            </div>
            <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalCliente">
                + Agregar Cliente
            </button>
        </div>
    </div>

    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2">Cliente registrado correctamente. Ya puedes seleccionarlo en el Punto de Venta para ventas a crédito.</div>
    <?php elseif ($msg === 'actualizado'): ?>
        <div class="alert alert-success py-2">Cliente actualizado correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-warning py-2">Cliente eliminado.</div>
    <?php elseif ($error === 'nombre_requerido'): ?>
        <div class="alert alert-danger py-2">El nombre del cliente es obligatorio.</div>
    <?php elseif ($error === 'duplicado'): ?>
        <div class="alert alert-danger py-2">Error: Ya existe un cliente con esa identificación.</div>
    <?php elseif ($error === 'consumidor_final'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar el cliente por defecto "Consumidor Final".</div>
    <?php elseif ($error === 'en_uso'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar: este cliente ya tiene ventas registradas.</div>
    <?php endif; ?>

    <div class="card shadow-sm p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>Identificación (Cédula/RUC)</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tabla-clientes">
                    <?php if (empty($clientes)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No hay clientes registrados aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($clientes as $cl): ?>
                            <?php
                                $enEdicion = $editando && (int)$clienteEditar['id'] === (int)$cl['id'];
                                $esDefault = (int)$cl['id'] === 1;
                                $textoBusqueda = ($cl['nombre'] ?? '') . ' ' . ($cl['identificacion'] ?? '') . ' ' . ($cl['telefono'] ?? '') . ' ' . ($cl['correo'] ?? '');
                            ?>
                            <tr class="fila-cliente <?= $enEdicion ? 'table-warning' : '' ?>" data-busqueda="<?= htmlspecialchars($textoBusqueda) ?>">
                                <td><?= (int)$cl['id'] ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($cl['nombre']) ?></strong>
                                    <?php if ($esDefault): ?>
                                        <span class="badge bg-secondary ms-1">Por defecto</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= htmlspecialchars($cl['identificacion'] ?: '-') ?></code></td>
                                <td><?= htmlspecialchars($cl['telefono'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($cl['correo'] ?: '-') ?></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="clientes.php?editar=<?= (int)$cl['id'] ?>" class="btn btn-warning btn-sm">Editar</a>
                                        <form action="../controllers/clientes_controller.php" method="POST" onsubmit="return confirm('¿Eliminar este cliente?');">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int)$cl['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" <?= $esDefault ? 'disabled title="No se puede eliminar Consumidor Final"' : '' ?>>Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="sin-resultados" style="display: none;">
                            <td colspan="6" class="text-center text-muted py-4">No se encontraron clientes para esa búsqueda.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Agregar / Editar Cliente -->
<div class="modal fade" id="modalCliente" tabindex="-1" aria-labelledby="modalClienteLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="../controllers/clientes_controller.php" method="POST">
                <div class="modal-header <?= $editando ? 'bg-warning-subtle' : '' ?>">
                    <h5 class="modal-title" id="modalClienteLabel">
                        <?= $editando ? 'Editar Cliente' : 'Nuevo Cliente' ?>
                    </h5>
                    <?php if ($editando): ?>
                        <a href="clientes.php" class="btn-close" aria-label="Cerrar"></a>
                    <?php else: ?>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    <?php endif; ?>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="accion" value="<?= $editando ? 'editar' : 'crear' ?>">
                    <?php if ($editando): ?>
                        <input type="hidden" name="id" value="<?= (int)$clienteEditar['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label">Nombre Completo / Razón Social *</label>
                        <input type="text" name="nombre" id="nombre_cliente" class="form-control" value="<?= $editando ? htmlspecialchars($clienteEditar['nombre']) : '' ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Identificación (Cédula / RUC)</label>
                        <input type="text" name="identificacion" class="form-control" value="<?= $editando ? htmlspecialchars($clienteEditar['identificacion'] ?? '') : '' ?>">
                    </div>
                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">Teléfono</label>
                            <input type="text" name="telefono" class="form-control" value="<?= $editando ? htmlspecialchars($clienteEditar['telefono'] ?? '') : '' ?>">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Correo</label>
                            <input type="email" name="correo" class="form-control" value="<?= $editando ? htmlspecialchars($clienteEditar['correo'] ?? '') : '' ?>">
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <?php if ($editando): ?>
                        <a href="clientes.php" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-warning">Actualizar Cliente</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar Cliente</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const modalEl = document.getElementById('modalCliente');
    modalEl.addEventListener('shown.bs.modal', () => {
        document.getElementById('nombre_cliente').focus();
    });

    <?php if ($editando): ?>
        const modalEditar = new bootstrap.Modal(modalEl);
        modalEditar.show();
        modalEl.addEventListener('hidden.bs.modal', () => {
            window.location.href = 'clientes.php';
        });
    <?php endif; ?>

    // Buscador en vivo de clientes
    const inputBuscar   = document.getElementById('buscar-cliente');
    const btnLimpiar    = document.getElementById('limpiar-busqueda');
    const filasCliente  = document.querySelectorAll('.fila-cliente');
    const sinResultados = document.getElementById('sin-resultados');
    const contadorCli   = document.getElementById('contador-clientes');

    function normalizarTexto(texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }

    function filtrarClientes() {
        const termino = normalizarTexto(inputBuscar.value);
        let visibles = 0;

        filasCliente.forEach(fila => {
            const coincide = termino === '' || normalizarTexto(fila.dataset.busqueda || '').includes(termino);
            fila.style.display = coincide ? '' : 'none';
            if (coincide) visibles++;
        });

        btnLimpiar.style.display = termino ? '' : 'none';
        contadorCli.textContent = termino ? `${visibles} / ${filasCliente.length}` : filasCliente.length;
        if (sinResultados) {
            sinResultados.style.display = (termino !== '' && visibles === 0) ? '' : 'none';
        }
    }

    inputBuscar.addEventListener('input', filtrarClientes);
    inputBuscar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            inputBuscar.value = '';
            filtrarClientes();
        }
    });
    btnLimpiar.addEventListener('click', () => {
        inputBuscar.value = '';
        filtrarClientes();
        inputBuscar.focus();
    });
</script>

</body>
</html>
