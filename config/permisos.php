<?php
// Lista oficial de módulos del sistema (clave => datos)
const MODULOS_SISTEMA = [
    'dashboard'     => ['nombre' => 'Inicio / Panel',    'archivo' => 'dashboard.php',      'icono' => 'bi-house'],
    'tpv'           => ['nombre' => 'Punto de Venta',    'archivo' => 'tpv.php',            'icono' => 'bi-calculator'],
    'ventas'        => ['nombre' => 'Historial Ventas',  'archivo' => 'ventas.php',         'icono' => 'bi-clock-history'],
    'cobros'        => ['nombre' => 'Cobros / Edo. Cta', 'archivo' => 'cuentas_cobrar.php', 'icono' => 'bi-cash-stack'],
    'caja'          => ['nombre' => 'Caja',              'archivo' => 'caja.php',           'icono' => 'bi-safe2'],
    'compras'       => ['nombre' => 'Compras / CxP',     'archivo' => 'compras.php',        'icono' => 'bi-truck'],
    'finanzas'      => ['nombre' => 'Ingresos y Egresos', 'archivo' => 'ingresos_egresos.php', 'icono' => 'bi-graph-up-arrow'],
    'productos'     => ['nombre' => 'Productos',         'archivo' => 'productos.php',      'icono' => 'bi-box-seam'],
    'categorias'    => ['nombre' => 'Categorías',        'archivo' => 'categorias.php',     'icono' => 'bi-tags'],
    'proveedores'   => ['nombre' => 'Proveedores',       'archivo' => 'proveedores.php',    'icono' => 'bi-building'],
    'clientes'      => ['nombre' => 'Clientes',          'archivo' => 'clientes.php',       'icono' => 'bi-people'],
    'configuracion' => ['nombre' => 'Configuración',     'archivo' => 'configuracion.php',  'icono' => 'bi-gear'],
];

function obtenerPermisosRol(PDO $pdo, string $rol): array
{
    static $cache = [];
    if ($rol === 'ADMIN') {
        return array_keys(MODULOS_SISTEMA);
    }
    if (!isset($cache[$rol])) {
        $stmt = $pdo->prepare("SELECT modulo FROM permisos_rol WHERE rol = ?");
        $stmt->execute([$rol]);
        $cache[$rol] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    return $cache[$rol];
}

function tienePermiso(PDO $pdo, string $modulo, ?string $rol = null): bool
{
    $rolActual = $rol ?? ($_SESSION['usuario_rol'] ?? '');
    if ($rolActual === 'ADMIN') {
        return true;
    }
    return in_array($modulo, obtenerPermisosRol($pdo, $rolActual), true);
}

function requerirPermiso(PDO $pdo, string $modulo): void
{
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit;
    }

    // Sincronizar rol y estado activo desde la BD en cada carga
    $stmt = $pdo->prepare("SELECT rol, activo FROM usuarios WHERE id = ?");
    $stmt->execute([(int)$_SESSION['usuario_id']]);
    $u = $stmt->fetch();

    if (!$u || (int)$u['activo'] !== 1) {
        session_destroy();
        header('Location: login.php?error=inactivo');
        exit;
    }

    $_SESSION['usuario_rol'] = $u['rol'];

    if (!tienePermiso($pdo, $modulo, $u['rol'])) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Acceso denegado</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
        <body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
        <div class="card shadow-sm p-4 text-center" style="max-width:420px;">
            <h4 class="text-danger mb-2">Acceso denegado</h4>
            <p class="text-muted mb-3">Tu rol (<strong>' . htmlspecialchars($u['rol']) . '</strong>) no tiene permiso para entrar a este módulo.</p>
            <a href="dashboard.php" class="btn btn-primary btn-sm">Volver al Inicio</a>
        </div></body></html>';
        exit;
    }
}
