<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/permisos.php';
require_once '../config/seguridad.php';
requerirPermiso($pdo, 'configuracion');

$tab = $_GET['tab'] ?? 'negocio';
if (!in_array($tab, ['negocio', 'usuarios', 'permisos'], true)) {
    $tab = 'negocio';
}

$msg   = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$roles    = $pdo->query("SELECT * FROM roles ORDER BY es_sistema DESC, nombre ASC")->fetchAll();
$usuarios = $pdo->query("SELECT id, nombre, usuario, rol, activo FROM usuarios ORDER BY id ASC")->fetchAll();

// Permisos actuales agrupados por rol
$permisosMap = [];
$filasPerm   = $pdo->query("SELECT rol, modulo FROM permisos_rol")->fetchAll();
foreach ($filasPerm as $fp) {
    $permisosMap[$fp['rol']][$fp['modulo']] = true;
}

// Modo edición de usuario
$idEditar = (int)($_GET['editar'] ?? 0);
$usuarioEditar = null;
if ($idEditar > 0) {
    $stmt = $pdo->prepare("SELECT id, nombre, usuario, rol, activo FROM usuarios WHERE id = ?");
    $stmt->execute([$idEditar]);
    $usuarioEditar = $stmt->fetch() ?: null;
    if ($usuarioEditar) {
        $tab = 'usuarios';
    }
}
$editando = $usuarioEditar !== null;

$tieneLogo = !empty($empresa['logo']) && is_file(dirname(__DIR__) . '/' . $empresa['logo']);
$urlLogo   = $tieneLogo ? '../' . $empresa['logo'] : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Configuración - <?= htmlspecialchars($empresa['nombre_negocio']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        .logo-preview-box {
            width: 140px;
            height: 140px;
            border: 2px dashed #ced4da;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            overflow: hidden;
        }
        .logo-preview-box img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .ticket-preview {
            font-family: monospace;
            max-width: 300px;
            margin: 0 auto;
            background: #fff;
            border: 1px dashed #adb5bd;
            padding: 1rem;
            text-align: center;
            font-size: 0.85rem;
        }
    </style>
</head>
<body class="bg-light">

<?php include 'navbar.php'; ?>

<div class="container-fluid px-4 mt-4 mb-5">
    <div class="d-flex align-items-center gap-2 mb-3">
        <i class="bi bi-gear-fill fs-4 text-primary"></i>
        <h3 class="mb-0 fw-bold">Configuración del Sistema</h3>
    </div>

    <!-- Alertas -->
    <?php
    $mensajesOk = [
        'negocio_guardado'    => 'Datos del negocio y logotipo actualizados correctamente.',
        'usuario_creado'      => 'Usuario registrado correctamente.',
        'usuario_actualizado' => 'Usuario actualizado correctamente.',
        'usuario_estado'      => 'Estado del usuario actualizado.',
        'rol_creado'          => 'Nuevo rol creado correctamente.',
        'permisos_guardados'  => 'Permisos de acceso guardados correctamente.',
    ];
    $mensajesErr = [
        'nombre_requerido'  => 'El nombre del negocio es obligatorio.',
        'logo_formato'      => 'Formato de logotipo no válido. Usa PNG, JPG o WEBP.',
        'logo_peso'         => 'El logotipo no debe superar los 2 MB.',
        'logo_subida'       => 'No se pudo subir el archivo de logotipo.',
        'usuario_datos'     => 'Completa los campos obligatorios (contraseña mínimo 4 caracteres).',
        'usuario_duplicado' => 'Ya existe un usuario con ese nombre de usuario.',
        'auto_rol'          => 'No puedes quitarte el rol ADMIN a ti mismo.',
        'auto_desactivar'   => 'No puedes desactivar tu propia cuenta.',
        'rol_invalido'      => 'Nombre de rol inválido.',
        'rol_duplicado'     => 'Ese rol ya existe.',
        'permisos_error'    => 'Error al guardar los permisos.',
    ];
    ?>
    <?php if (isset($mensajesOk[$msg])): ?>
        <div class="alert alert-success py-2"><?= $mensajesOk[$msg] ?></div>
    <?php elseif (isset($mensajesErr[$error])): ?>
        <div class="alert alert-danger py-2"><?= $mensajesErr[$error] ?></div>
    <?php endif; ?>

    <!-- Navegación por Pestañas -->
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'negocio' ? 'active fw-bold' : '' ?>" href="configuracion.php?tab=negocio">
                <i class="bi bi-shop me-1"></i> Datos del Negocio
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'usuarios' ? 'active fw-bold' : '' ?>" href="configuracion.php?tab=usuarios">
                <i class="bi bi-people me-1"></i> Usuarios <span class="badge bg-secondary ms-1"><?= count($usuarios) ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'permisos' ? 'active fw-bold' : '' ?>" href="configuracion.php?tab=permisos">
                <i class="bi bi-shield-lock me-1"></i> Roles y Permisos
            </a>
        </li>
    </ul>

    <!-- ==================== PESTAÑA 1: DATOS DEL NEGOCIO ==================== -->
    <?php if ($tab === 'negocio'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm p-4 border-0">
                    <h5 class="mb-3 fw-bold">Información General del Negocio</h5>
                    <form action="../controllers/configuracion_controller.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="accion" value="guardar_negocio">

                        <div class="row g-3">
                            <div class="col-md-7">
                                <label class="form-label">Nombre Comercial / Razón Social *</label>
                                <input type="text" name="nombre_negocio" id="in_nombre" class="form-control"
                                       value="<?= htmlspecialchars($empresa['nombre_negocio']) ?>" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">RUC / NIT</label>
                                <input type="text" name="ruc" id="in_ruc" class="form-control"
                                       value="<?= htmlspecialchars($empresa['ruc']) ?>" placeholder="Ej: J0310000123456">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Teléfono</label>
                                <input type="text" name="telefono" id="in_tel" class="form-control"
                                       value="<?= htmlspecialchars($empresa['telefono']) ?>" placeholder="Ej: 2311-0000 / 8888-0000">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label">Correo Electrónico</label>
                                <input type="email" name="correo" class="form-control"
                                       value="<?= htmlspecialchars($empresa['correo']) ?>" placeholder="Opcional">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Dirección Física</label>
                                <textarea name="direccion" id="in_dir" class="form-control" rows="2" placeholder="Dirección que aparecerá en tickets e informes"><?= htmlspecialchars($empresa['direccion']) ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Mensaje al pie del Ticket</label>
                                <input type="text" name="mensaje_ticket" id="in_msg" class="form-control"
                                       value="<?= htmlspecialchars($empresa['mensaje_ticket']) ?>">
                            </div>

                            <!-- Subida de logotipo -->
                            <div class="col-12">
                                <hr class="my-2">
                                <label class="form-label fw-semibold">Logotipo del Negocio (PNG, JPG o WEBP, máx. 2 MB)</label>
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <div class="logo-preview-box">
                                        <img id="preview_logo" src="<?= htmlspecialchars($urlLogo) ?>"
                                             alt="Logo" style="<?= $tieneLogo ? '' : 'display:none;' ?>">
                                        <span id="sin_logo_txt" class="text-muted small text-center px-2"
                                              style="<?= $tieneLogo ? 'display:none;' : '' ?>">Sin logotipo</span>
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 220px;">
                                        <input type="file" name="logo" id="input_logo" class="form-control"
                                               accept="image/png,image/jpeg,image/webp">
                                        <?php if ($tieneLogo): ?>
                                            <div class="form-check mt-2">
                                                <input class="form-check-input" type="checkbox" name="eliminar_logo" value="1" id="chk_eliminar_logo">
                                                <label class="form-check-label text-danger small" for="chk_eliminar_logo">
                                                    Eliminar logotipo actual
                                                </label>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-save me-1"></i> Guardar Datos del Negocio
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Vista previa en vivo del encabezado de ticket -->
            <div class="col-lg-4">
                <div class="card shadow-sm p-3 border-0">
                    <h6 class="fw-bold mb-3 text-center text-muted text-uppercase">Vista Previa en Ticket</h6>
                    <div class="ticket-preview shadow-sm">
                        <img id="prev_ticket_logo" src="<?= htmlspecialchars($urlLogo) ?>" alt="Logo"
                             style="max-height: 55px; max-width: 160px; object-fit: contain; margin-bottom: 6px; <?= $tieneLogo ? '' : 'display:none;' ?>">
                        <div class="fw-bold fs-6" id="prev_nombre"><?= htmlspecialchars($empresa['nombre_negocio']) ?></div>
                        <div id="prev_ruc"><?= $empresa['ruc'] ? 'RUC: ' . htmlspecialchars($empresa['ruc']) : '' ?></div>
                        <div id="prev_dir" class="small"><?= htmlspecialchars($empresa['direccion']) ?></div>
                        <div id="prev_tel" class="small"><?= $empresa['telefono'] ? 'Tel: ' . htmlspecialchars($empresa['telefono']) : '' ?></div>
                        <hr class="my-2">
                        <div class="small text-muted">--- Detalle de venta ---</div>
                        <hr class="my-2">
                        <div class="small fst-italic" id="prev_msg"><?= htmlspecialchars($empresa['mensaje_ticket']) ?></div>
                    </div>
                </div>

                <?php if (($_SESSION['usuario_rol'] ?? '') === 'ADMIN'): ?>
                    <div class="card shadow-sm p-3 border-0 mt-3 border-start border-success border-4">
                        <h6 class="fw-bold mb-1"><i class="bi bi-database-down text-success me-1"></i> Respaldo de Base de Datos</h6>
                        <small class="text-muted d-block mb-3">Descarga una copia completa en formato <code>.sql</code> para guardarla fuera de este equipo.</small>
                        <form action="../controllers/respaldo_controller.php" method="POST">
                            <?= csrf_campo() ?>
                            <button type="submit" class="btn btn-success btn-sm w-100">
                                <i class="bi bi-download me-1"></i> Descargar Respaldo (.sql)
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ==================== PESTAÑA 2: USUARIOS ==================== -->
    <?php if ($tab === 'usuarios'): ?>
        <div class="card shadow-sm p-3 border-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0 fw-bold">Cuentas de Usuario</h5>
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalUsuario">
                    + Agregar Usuario
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Nombre</th>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                            <?php $esYo = (int)$u['id'] === (int)$_SESSION['usuario_id']; ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($u['nombre']) ?></strong>
                                    <?php if ($esYo): ?>
                                        <span class="badge bg-info text-dark ms-1">Tú</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= htmlspecialchars($u['usuario']) ?></code></td>
                                <td>
                                    <span class="badge <?= $u['rol'] === 'ADMIN' ? 'bg-dark' : 'bg-secondary' ?>">
                                        <?= htmlspecialchars($u['rol']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= (int)$u['activo'] === 1 ? 'bg-success' : 'bg-danger' ?>">
                                        <?= (int)$u['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="configuracion.php?tab=usuarios&editar=<?= (int)$u['id'] ?>" class="btn btn-warning btn-sm">Editar</a>
                                        <?php if (!$esYo): ?>
                                            <form action="../controllers/configuracion_controller.php" method="POST"
                                                  onsubmit="return confirm('¿Cambiar el estado de este usuario?');">
                                                <input type="hidden" name="accion" value="toggle_usuario">
                                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-sm <?= (int)$u['activo'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                    <?= (int)$u['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal Crear / Editar Usuario -->
        <div class="modal fade" id="modalUsuario" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="../controllers/configuracion_controller.php" method="POST">
                        <div class="modal-header <?= $editando ? 'bg-warning-subtle' : '' ?>">
                            <h5 class="modal-title"><?= $editando ? 'Editar Usuario' : 'Nuevo Usuario' ?></h5>
                            <?php if ($editando): ?>
                                <a href="configuracion.php?tab=usuarios" class="btn-close"></a>
                            <?php else: ?>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            <?php endif; ?>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="accion" value="<?= $editando ? 'editar_usuario' : 'crear_usuario' ?>">
                            <?php if ($editando): ?>
                                <input type="hidden" name="id" value="<?= (int)$usuarioEditar['id'] ?>">
                            <?php endif; ?>

                            <div class="mb-2">
                                <label class="form-label">Nombre Completo *</label>
                                <input type="text" name="nombre" class="form-control"
                                       value="<?= $editando ? htmlspecialchars($usuarioEditar['nombre']) : '' ?>" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Usuario de acceso *</label>
                                <input type="text" name="usuario" class="form-control"
                                       value="<?= $editando ? htmlspecialchars($usuarioEditar['usuario']) : '' ?>" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Rol *</label>
                                <select name="rol" class="form-select" required>
                                    <?php foreach ($roles as $r): ?>
                                        <option value="<?= htmlspecialchars($r['nombre']) ?>"
                                            <?= ($editando && $usuarioEditar['rol'] === $r['nombre']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($r['nombre']) ?><?= $r['descripcion'] ? ' — ' . htmlspecialchars($r['descripcion']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">
                                    Contraseña <?= $editando ? '<small class="text-muted">(déjala vacía para conservar la actual)</small>' : '*' ?>
                                </label>
                                <input type="password" name="password" class="form-control" minlength="4" <?= $editando ? '' : 'required' ?>>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <?php if ($editando): ?>
                                <a href="configuracion.php?tab=usuarios" class="btn btn-outline-secondary">Cancelar</a>
                                <button type="submit" class="btn btn-warning">Actualizar Usuario</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Guardar Usuario</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ==================== PESTAÑA 3: ROLES Y PERMISOS ==================== -->
    <?php if ($tab === 'permisos'): ?>
        <div class="card shadow-sm p-3 border-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-0 fw-bold">Matriz de Permisos por Rol</h5>
                    <small class="text-muted">Marca los módulos a los que puede acceder cada rol. <strong>ADMIN</strong> siempre conserva acceso total.</small>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalRol">
                    + Nuevo Rol
                </button>
            </div>

            <form action="../controllers/configuracion_controller.php" method="POST">
                <input type="hidden" name="accion" value="guardar_permisos">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-3">
                        <thead class="table-dark">
                            <tr>
                                <th style="min-width: 220px;">Módulo</th>
                                <?php foreach ($roles as $r): ?>
                                    <th class="text-center" style="min-width: 120px;">
                                        <?= htmlspecialchars($r['nombre']) ?>
                                        <?php if ($r['nombre'] === 'ADMIN'): ?>
                                            <br><small class="fw-normal text-warning">Protegido</small>
                                        <?php endif; ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (MODULOS_SISTEMA as $clave => $info): ?>
                                <tr>
                                    <td>
                                        <i class="bi <?= $info['icono'] ?> text-primary me-2"></i>
                                        <strong><?= htmlspecialchars($info['nombre']) ?></strong>
                                    </td>
                                    <?php foreach ($roles as $r): ?>
                                        <?php
                                            $rolNom  = $r['nombre'];
                                            $esAdmin = ($rolNom === 'ADMIN');
                                            $checked = $esAdmin || !empty($permisosMap[$rolNom][$clave]);
                                        ?>
                                        <td class="text-center">
                                            <input class="form-check-input fs-5" type="checkbox"
                                                name="permisos[<?= htmlspecialchars($rolNom) ?>][]"
                                                value="<?= htmlspecialchars($clave) ?>"
                                                <?= $checked ? 'checked' : '' ?>
                                                <?= $esAdmin ? 'disabled' : '' ?>>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-success px-4">
                    <i class="bi bi-shield-check me-1"></i> Guardar Permisos
                </button>
            </form>
        </div>

        <!-- Modal Nuevo Rol -->
        <div class="modal fade" id="modalRol" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="../controllers/configuracion_controller.php" method="POST">
                        <input type="hidden" name="accion" value="crear_rol">
                        <div class="modal-header">
                            <h5 class="modal-title">Crear Nuevo Rol</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-2">
                                <label class="form-label">Nombre del Rol *</label>
                                <input type="text" name="nombre_rol" class="form-control" placeholder="Ej: SUPERVISOR" required>
                                <small class="text-muted">Se guardará en mayúsculas sin espacios.</small>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Descripción</label>
                                <input type="text" name="descripcion" class="form-control" placeholder="Ej: Supervisión de caja e inventario">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary">Crear Rol</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    <?php if ($editando): ?>
        const modalUsuEl = document.getElementById('modalUsuario');
        const modalUsu   = new bootstrap.Modal(modalUsuEl);
        modalUsu.show();
        modalUsuEl.addEventListener('hidden.bs.modal', () => {
            window.location.href = 'configuracion.php?tab=usuarios';
        });
    <?php endif; ?>

    // Vista previa en vivo del negocio y logotipo
    const inLogo = document.getElementById('input_logo');
    if (inLogo) {
        inLogo.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (ev) => {
                const imgBox = document.getElementById('preview_logo');
                const imgTkt = document.getElementById('prev_ticket_logo');
                imgBox.src = ev.target.result;
                imgBox.style.display = '';
                imgTkt.src = ev.target.result;
                imgTkt.style.display = '';
                document.getElementById('sin_logo_txt').style.display = 'none';
            };
            reader.readAsDataURL(file);
        });

        const enlazar = (idInput, idDestino, prefijo = '') => {
            const inp = document.getElementById(idInput);
            const des = document.getElementById(idDestino);
            if (inp && des) {
                inp.addEventListener('input', () => {
                    const val = inp.value.trim();
                    des.textContent = val ? prefijo + val : '';
                });
            }
        };
        enlazar('in_nombre', 'prev_nombre');
        enlazar('in_ruc', 'prev_ruc', 'RUC: ');
        enlazar('in_dir', 'prev_dir');
        enlazar('in_tel', 'prev_tel', 'Tel: ');
        enlazar('in_msg', 'prev_msg');
    }
</script>
</body>
</html>
