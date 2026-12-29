<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['ok' => false, 'error' => 'Sesión expirada. Inicia sesión nuevamente.']);
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'tpv', true);

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || empty($input['items'])) {
    echo json_encode(['ok' => false, 'error' => 'El carrito está vacío.']);
    exit;
}

$id_cliente  = !empty($input['id_cliente']) ? (int)$input['id_cliente'] : null;
$metodo_pago = in_array($input['metodo_pago'] ?? '', ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA'])
               ? $input['metodo_pago']
               : 'EFECTIVO';
$tipo_pago         = strtoupper(trim($input['tipo_pago'] ?? 'CONTADO')) === 'CREDITO' ? 'CREDITO' : 'CONTADO';
if ($tipo_pago === 'CREDITO') {
    $metodo_pago = 'CREDITO';
}
$dias_credito      = ($tipo_pago === 'CREDITO') ? max(1, (int)($input['dias_credito'] ?? 15)) : 0;
$fecha_vencimiento = ($tipo_pago === 'CREDITO' && !empty($input['fecha_vencimiento'])) ? $input['fecha_vencimiento'] : null;
$estado            = ($tipo_pago === 'CREDITO') ? 'PENDIENTE' : 'PAGADA';

// Evitar vender a crédito a "Consumidor Final" (id = 1)
if ($tipo_pago === 'CREDITO' && (empty($id_cliente) || $id_cliente === 1)) {
    echo json_encode(['ok' => false, 'error' => 'Para ventas a crédito debes seleccionar un cliente registrado (no Consumidor Final).']);
    exit;
}

$id_usuario  = (int)$_SESSION['usuario_id'];
$items       = $input['items'];

// Verificar que el usuario de la sesión aún exista y esté activo
$stmtChkUser = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND activo = 1");
$stmtChkUser->execute([$id_usuario]);
if (!$stmtChkUser->fetch()) {
    session_destroy();
    echo json_encode(['ok' => false, 'error' => 'Sesión inválida. Inicia sesión nuevamente.']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmtProd = $pdo->prepare("
        SELECT id, nombre, stock_actual, costo_promedio, precio_venta
        FROM productos
        WHERE id = ? AND activo = 1
        FOR UPDATE
    ");

    // Agrupar cantidades si un mismo producto aparece repetido en la solicitud
    $cantidadesPorProducto = [];
    foreach ($items as $item) {
        $pid  = (int)($item['id'] ?? 0);
        $cant = (float)($item['cantidad'] ?? 0);

        if ($pid <= 0 || $cant <= 0) {
            throw new Exception("Cantidad o producto inválido en el carrito.");
        }
        $cantidadesPorProducto[$pid] = ($cantidadesPorProducto[$pid] ?? 0) + $cant;
    }

    $detallesValidados = [];
    $totalVenta = 0;

    // 1. Validar stock y calcular totales con los precios reales de la BD
    foreach ($cantidadesPorProducto as $pid => $cant) {
        $stmtProd->execute([$pid]);
        $prod = $stmtProd->fetch();

        if (!$prod) {
            throw new Exception("Uno de los productos no existe o está inactivo.");
        }

        $stockActual = (float)$prod['stock_actual'];
        if ($stockActual < $cant) {
            throw new Exception("Stock insuficiente para '{$prod['nombre']}'. Disponible: {$stockActual}");
        }

        $precioVenta   = (float)$prod['precio_venta'];
        $costoUnitario = (float)$prod['costo_promedio'];
        $subtotal      = $cant * $precioVenta;
        $totalVenta   += $subtotal;

        $detallesValidados[] = [
            'id_producto'    => $pid,
            'cantidad'       => $cant,
            'precio_venta'   => $precioVenta,
            'costo_unitario' => $costoUnitario,
            'subtotal'       => $subtotal,
            'stock_anterior' => $stockActual,
            'stock_nuevo'    => $stockActual - $cant
        ];
    }

    // 2. Generar número de comprobante único e insertar cabecera de venta
    $comprobante = 'V-' . date('Ymd-His') . '-' . rand(10, 99);

    $stmtVenta = $pdo->prepare("
        INSERT INTO ventas (id_cliente, id_usuario, numero_comprobante, metodo_pago, tipo_pago, dias_credito, fecha_vencimiento, estado, total)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtVenta->execute([
        $id_cliente, $id_usuario, $comprobante, $metodo_pago, $tipo_pago, $dias_credito, $fecha_vencimiento, $estado, $totalVenta
    ]);
    $id_venta = (int)$pdo->lastInsertId();

    // 3. Insertar detalle, descontar stock y registrar salida en Kardex
    $stmtDetalle = $pdo->prepare("
        INSERT INTO detalle_ventas (id_venta, id_producto, cantidad, precio_venta, costo_unitario, subtotal)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmtUpdStock = $pdo->prepare("UPDATE productos SET stock_actual = ? WHERE id = ?");
    $stmtKardex   = $pdo->prepare("
        INSERT INTO movimientos_inventario
        (id_producto, id_usuario, tipo, cantidad, costo_unitario, stock_anterior, stock_nuevo, referencia_id)
        VALUES (?, ?, 'SALIDA_VENTA', ?, ?, ?, ?, ?)
    ");

    foreach ($detallesValidados as $d) {
        $stmtDetalle->execute([
            $id_venta,
            $d['id_producto'],
            $d['cantidad'],
            $d['precio_venta'],
            $d['costo_unitario'],
            $d['subtotal']
        ]);

        $stmtUpdStock->execute([$d['stock_nuevo'], $d['id_producto']]);

        $stmtKardex->execute([
            $d['id_producto'],
            $id_usuario,
            $d['cantidad'],
            $d['costo_unitario'],
            $d['stock_anterior'],
            $d['stock_nuevo'],
            $id_venta
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'ok'          => true,
        'id_venta'    => $id_venta,
        'comprobante' => $comprobante,
        'total'       => number_format($totalVenta, 2)
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
