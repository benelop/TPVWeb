<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';

requerirPermisoControlador($pdo, 'configuracion');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/configuracion.php');
    exit;
}

$accion = $_POST['accion'] ?? '';

/* ==========================================
   1. DATOS GENERALES DEL NEGOCIO Y LOGOTIPO
   ========================================== */
if ($accion === 'guardar_negocio') {
    $nombre    = trim($_POST['nombre_negocio'] ?? '');
    $ruc       = trim($_POST['ruc'] ?? '');
    $telefono  = trim($_POST['telefono'] ?? '');
    $correo    = trim($_POST['correo'] ?? '');
    $direccion = trim($_POST['direccion'] ?? '');
    $mensaje   = trim($_POST['mensaje_ticket'] ?? '');

    if ($nombre === '') {
        header('Location: ../views/configuracion.php?tab=negocio&error=nombre_requerido');
        exit;
    }

    $logoActual = $empresa['logo'] ?? '';
    $nuevoLogo  = $logoActual;
    $carpeta    = dirname(__DIR__) . '/uploads/empresa';

    // Eliminar logo si marcaron la casilla
    if (!empty($_POST['eliminar_logo']) && $logoActual !== '') {
        $rutaVieja = $carpeta . '/' . basename($logoActual);
        if (is_file($rutaVieja)) {
            @unlink($rutaVieja);
        }
        $nuevoLogo = null;
    }

    // Subida de nuevo logotipo (PNG, JPG o WEBP, máximo 2 MB)
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            header('Location: ../views/configuracion.php?tab=negocio&error=logo_subida');
            exit;
        }
        if ($_FILES['logo']['size'] > 2 * 1024 * 1024) {
            header('Location: ../views/configuracion.php?tab=negocio&error=logo_peso');
            exit;
        }

        $infoImg = @getimagesize($_FILES['logo']['tmp_name']);
        $mimesPermitidos = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];

        if (!$infoImg || !isset($mimesPermitidos[$infoImg['mime']])) {
            header('Location: ../views/configuracion.php?tab=negocio&error=logo_formato');
            exit;
        }

        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }

        $ext     = $mimesPermitidos[$infoImg['mime']];
        $archivo = 'logo_' . time() . '.' . $ext;
        $destino = $carpeta . '/' . $archivo;

        if (!move_uploaded_file($_FILES['logo']['tmp_name'], $destino)) {
            header('Location: ../views/configuracion.php?tab=negocio&error=logo_subida');
            exit;
        }

        // Borrar el logo anterior si existía
        if ($logoActual !== '') {
            $rutaVieja = $carpeta . '/' . basename($logoActual);
            if (is_file($rutaVieja)) {
                @unlink($rutaVieja);
            }
        }

        $nuevoLogo = 'uploads/empresa/' . $archivo;
    }

    $stmt = $pdo->prepare("
        UPDATE configuracion
        SET nombre_negocio = ?, ruc = ?, telefono = ?, correo = ?, direccion = ?, logo = ?, mensaje_ticket = ?
        WHERE id = 1
    ");
    $stmt->execute([
        $nombre,
        $ruc ?: null,
        $telefono ?: null,
        $correo ?: null,
        $direccion ?: null,
        $nuevoLogo ?: null,
        $mensaje ?: '¡Gracias por su compra!',
    ]);

    header('Location: ../views/configuracion.php?tab=negocio&msg=negocio_guardado');
    exit;
}

/* ==========================================
   2. GESTIÓN DE USUARIOS
   ========================================== */
if ($accion === 'crear_usuario') {
    $nombre   = trim($_POST['nombre'] ?? '');
    $usuario  = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';
    $rol      = trim($_POST['rol'] ?? 'CAJERO');

    if ($nombre === '' || $usuario === '' || strlen($password) < 4) {
        header('Location: ../views/configuracion.php?tab=usuarios&error=usuario_datos');
        exit;
    }

    // Validar que el rol exista en la tabla roles
    $stmtRol = $pdo->prepare("SELECT COUNT(*) FROM roles WHERE nombre = ?");
    $stmtRol->execute([$rol]);
    if ((int)$stmtRol->fetchColumn() === 0) {
        $rol = 'CAJERO';
    }

    try {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            INSERT INTO usuarios (nombre, usuario, password_hash, rol, activo)
            VALUES (?, ?, ?, ?, 1)
        ");
        $stmt->execute([$nombre, $usuario, $hash, $rol]);
        header('Location: ../views/configuracion.php?tab=usuarios&msg=usuario_creado');
    } catch (PDOException $e) {
        header('Location: ../views/configuracion.php?tab=usuarios&error=usuario_duplicado');
    }
    exit;
}

if ($accion === 'editar_usuario') {
    $id       = (int)($_POST['id'] ?? 0);
    $nombre   = trim($_POST['nombre'] ?? '');
    $usuario  = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';
    $rol      = trim($_POST['rol'] ?? 'CAJERO');

    if ($id <= 0 || $nombre === '' || $usuario === '') {
        header('Location: ../views/configuracion.php?tab=usuarios&error=usuario_datos');
        exit;
    }

    // Evitar que el administrador actual se quite el rol ADMIN a sí mismo
    if ($id === (int)$_SESSION['usuario_id'] && $_SESSION['usuario_rol'] === 'ADMIN' && $rol !== 'ADMIN') {
        header('Location: ../views/configuracion.php?tab=usuarios&error=auto_rol');
        exit;
    }

    $stmtRol = $pdo->prepare("SELECT COUNT(*) FROM roles WHERE nombre = ?");
    $stmtRol->execute([$rol]);
    if ((int)$stmtRol->fetchColumn() === 0) {
        $rol = 'CAJERO';
    }

    try {
        if ($password !== '') {
            if (strlen($password) < 4) {
                header('Location: ../views/configuracion.php?tab=usuarios&error=usuario_datos');
                exit;
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE usuarios SET nombre = ?, usuario = ?, password_hash = ?, rol = ? WHERE id = ?");
            $stmt->execute([$nombre, $usuario, $hash, $rol, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE usuarios SET nombre = ?, usuario = ?, rol = ? WHERE id = ?");
            $stmt->execute([$nombre, $usuario, $rol, $id]);
        }
        header('Location: ../views/configuracion.php?tab=usuarios&msg=usuario_actualizado');
    } catch (PDOException $e) {
        header('Location: ../views/configuracion.php?tab=usuarios&error=usuario_duplicado');
    }
    exit;
}

if ($accion === 'toggle_usuario') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id === (int)$_SESSION['usuario_id']) {
        header('Location: ../views/configuracion.php?tab=usuarios&error=auto_desactivar');
        exit;
    }

    $stmt = $pdo->prepare("UPDATE usuarios SET activo = IF(activo = 1, 0, 1) WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: ../views/configuracion.php?tab=usuarios&msg=usuario_estado');
    exit;
}

/* ==========================================
   3. ROLES Y MATRIZ DE PERMISOS
   ========================================== */
if ($accion === 'crear_rol') {
    $nombreRaw = trim($_POST['nombre_rol'] ?? '');
    $nombreRol = preg_replace('/[^A-Z0-9_]/', '_', strtoupper($nombreRaw));
    $nombreRol = trim($nombreRol, '_');
    $desc      = trim($_POST['descripcion'] ?? '');

    if ($nombreRol === '' || strlen($nombreRol) > 40) {
        header('Location: ../views/configuracion.php?tab=permisos&error=rol_invalido');
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO roles (nombre, descripcion, es_sistema) VALUES (?, ?, 0)");
        $stmt->execute([$nombreRol, $desc ?: null]);
        // Dar acceso básico al Panel de Inicio al crear el rol
        $stmtPerm = $pdo->prepare("INSERT IGNORE INTO permisos_rol (rol, modulo) VALUES (?, 'dashboard')");
        $stmtPerm->execute([$nombreRol]);
        header('Location: ../views/configuracion.php?tab=permisos&msg=rol_creado');
    } catch (PDOException $e) {
        header('Location: ../views/configuracion.php?tab=permisos&error=rol_duplicado');
    }
    exit;
}

if ($accion === 'guardar_permisos') {
    $permisosEnviados = $_POST['permisos'] ?? [];
    $modulosValidos   = array_keys(MODULOS_SISTEMA);

    $rolesEditables = $pdo->query("SELECT nombre FROM roles WHERE nombre != 'ADMIN'")->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pdo->beginTransaction();

        $stmtDel = $pdo->prepare("DELETE FROM permisos_rol WHERE rol = ?");
        $stmtIns = $pdo->prepare("INSERT INTO permisos_rol (rol, modulo) VALUES (?, ?)");

        foreach ($rolesEditables as $rol) {
            $stmtDel->execute([$rol]);
            $lista = $permisosEnviados[$rol] ?? [];
            if (is_array($lista)) {
                foreach ($lista as $mod) {
                    if (in_array($mod, $modulosValidos, true)) {
                        $stmtIns->execute([$rol, $mod]);
                    }
                }
            }
        }

        $pdo->commit();
        header('Location: ../views/configuracion.php?tab=permisos&msg=permisos_guardados');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header('Location: ../views/configuracion.php?tab=permisos&error=permisos_error');
    }
    exit;
}

header('Location: ../views/configuracion.php');
exit;
