<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}
require_once '../config/conexion.php';
require_once '../config/permisos.php';
requerirPermiso($pdo, 'categorias');

$categorias = $pdo->query("
    SELECT c.*, COUNT(p.id) AS total_productos
    FROM categorias c
    LEFT JOIN productos p ON p.id_categoria = c.id
    GROUP BY c.id
    ORDER BY c.nombre ASC
")->fetchAll();

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Categorías - TPVWeb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h3 class="mb-3">Gestión de Categorías</h3>

    <?php if ($msg === 'creado'): ?>
        <div class="alert alert-success py-2">Categoría creada correctamente.</div>
    <?php elseif ($msg === 'eliminado'): ?>
        <div class="alert alert-warning py-2">Categoría eliminada.</div>
    <?php elseif ($error === 'duplicado'): ?>
        <div class="alert alert-danger py-2">Error: Ya existe una categoría con ese nombre.</div>
    <?php elseif ($error === 'en_uso'): ?>
        <div class="alert alert-danger py-2">No se puede eliminar: hay productos asignados a esta categoría.</div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Formulario -->
        <div class="col-md-4">
            <div class="card shadow-sm p-3">
                <h5 class="mb-3">Nueva Categoría</h5>
                <form action="../controllers/categorias_controller.php" method="POST">
                    <input type="hidden" name="accion" value="crear">
                    <div class="mb-2">
                        <label class="form-label">Nombre de la Categoría *</label>
                        <input type="text" name="nombre" class="form-control" placeholder="Ej: Bebidas, Abarrotes, Licores..." required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="descripcion" class="form-control" rows="2" placeholder="Opcional"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Guardar Categoría</button>
                </form>
            </div>
        </div>

        <!-- Tabla -->
        <div class="col-md-8">
            <div class="card shadow-sm p-3">
                <h5 class="mb-3">Categorías Registradas</h5>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Nombre</th>
                                <th>Descripción</th>
                                <th>Productos</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categorias as $c): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($c['nombre']) ?></strong></td>
                                    <td><?= htmlspecialchars($c['descripcion'] ?? '-') ?></td>
                                    <td><span class="badge bg-info text-dark"><?= $c['total_productos'] ?></span></td>
                                    <td>
                                        <form action="../controllers/categorias_controller.php" method="POST" onsubmit="return confirm('¿Eliminar esta categoría?');">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" <?= $c['total_productos'] > 0 ? 'disabled title="Tiene productos asignados"' : '' ?>>
                                                Eliminar
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
