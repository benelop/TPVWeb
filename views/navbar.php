<?php
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/permisos.php';
$navLogoOk = !empty($empresa['logo']) && is_file(dirname(__DIR__) . '/' . $empresa['logo']);
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="dashboard.php">
            <?php if ($navLogoOk): ?>
                <img src="../<?= htmlspecialchars($empresa['logo']) ?>" alt="Logo" style="height:26px; width:auto; border-radius:4px; background:#fff; padding:2px;">
            <?php endif; ?>
            <span><?= htmlspecialchars($empresa['nombre_negocio']) ?></span>
        </a>
        <div class="navbar-nav me-auto flex-row flex-wrap gap-2">
            <?php foreach (MODULOS_SISTEMA as $clave => $mod): ?>
                <?php if ($clave !== 'configuracion' && tienePermiso($pdo, $clave)): ?>
                    <a class="nav-link px-2" href="<?= $mod['archivo'] ?>">
                        <?= htmlspecialchars(match ($clave) {
                            'dashboard' => 'Inicio',
                            'ventas'    => 'Ventas',
                            'cobros'    => 'Cobros',
                            'compras'   => 'Compras',
                            'finanzas'  => 'Finanzas',
                            default     => $mod['nombre'],
                        }) ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (tienePermiso($pdo, 'configuracion')): ?>
                <a class="nav-link px-2 text-warning" href="configuracion.php">Configuración</a>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center text-white gap-2 flex-wrap">
            <form action="../controllers/config_controller.php" method="POST" class="m-0">
                <select name="moneda" class="form-select form-select-sm bg-secondary text-white border-0" onchange="this.form.submit()">
                    <option value="NIO" <?= MONEDA_CODIGO === 'NIO' ? 'selected' : '' ?>>NIO (C$)</option>
                    <option value="USD" <?= MONEDA_CODIGO === 'USD' ? 'selected' : '' ?>>Dólar ($)</option>
                </select>
            </form>
            <small><?= htmlspecialchars($_SESSION['usuario_nombre']) ?> (<?= htmlspecialchars($_SESSION['usuario_rol']) ?>)</small>
            <a href="../controllers/logout.php" class="btn btn-outline-light btn-sm">Salir</a>
        </div>
    </div>
</nav>
