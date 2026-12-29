<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../views/login.php');
    exit;
}

require_once '../config/conexion.php';
require_once '../config/seguridad.php';
requerirPermisoControlador($pdo, 'compras');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $id_proveedor      = (int)($_POST['id_proveedor'] ?? 0);
        $numero_factura    = trim($_POST['numero_factura'] ?? '');
        $fecha_factura     = !empty($_POST['fecha_factura']) ? $_POST['fecha_factura'] : date('Y-m-d');
        $tipo_pago         = ($_POST['tipo_pago'] ?? 'CONTADO') === 'CREDITO' ? 'CREDITO' : 'CONTADO';
        $dias_credito      = ($tipo_pago === 'CREDITO') ? max(0, (int)($_POST['dias_credito'] ?? 0)) : 0;
        $fecha_vencimiento = ($tipo_pago === 'CREDITO' && !empty($_POST['fecha_vencimiento']))
                             ? $_POST['fecha_vencimiento']
                             : null;
        $estado            = ($tipo_pago === 'CREDITO') ? 'PENDIENTE' : 'PAGADA';
        $id_usuario        = (int)$_SESSION['usuario_id'];

        // Verificar que el usuario de la sesión aún exista en la base de datos
        $stmtChkUser = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND activo = 1");
        $stmtChkUser->execute([$id_usuario]);
        if (!$stmtChkUser->fetch()) {
            session_destroy();
            header('Location: ../views/login.php');
            exit;
        }

        $productos_id   = $_POST['producto_id'] ?? [];
        $cantidades     = $_POST['cantidad'] ?? [];
        $costos         = $_POST['costo_unitario'] ?? [];

        // Filtrar filas válidas y calcular total
        $items = [];
        $total = 0;

        for ($i = 0; $i < count($productos_id); $i++) {
            $pid  = (int)$productos_id[$i];
            $cant = (float)$cantidades[$i];
            $cost = (float)$costos[$i];

            if ($pid > 0 && $cant > 0 && $cost >= 0) {
                $sub = $cant * $cost;
                $items[] = [
                    'id_producto'    => $pid,
                    'cantidad'       => $cant,
                    'costo_unitario' => $cost,
                    'subtotal'       => $sub
                ];
                $total += $sub;
            }
        }

        if ($id_proveedor <= 0 || $numero_factura === '' || empty($items)) {
            header('Location: ../views/compras.php?error=datos_incompletos');
            exit;
        }

        try {
            $pdo->beginTransaction();

            // 1. Insertar cabecera de compra
            $stmtCompra = $pdo->prepare("
                INSERT INTO compras (id_proveedor, id_usuario, numero_factura, fecha_factura, tipo_pago, dias_credito, fecha_vencimiento, estado, total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtCompra->execute([
                $id_proveedor, $id_usuario, $numero_factura, $fecha_factura, $tipo_pago, $dias_credito, $fecha_vencimiento, $estado, $total
            ]);
            $id_compra = (int)$pdo->lastInsertId();

            // Preparar consultas reutilizables
            $stmtProd    = $pdo->prepare("SELECT stock_actual, costo_promedio, margen_ganancia, precio_venta FROM productos WHERE id = ? FOR UPDATE");
            $stmtDetalle = $pdo->prepare("
                INSERT INTO detalle_compras (id_compra, id_producto, cantidad, costo_unitario, subtotal)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtUpdProd = $pdo->prepare("UPDATE productos SET stock_actual = ?, costo_promedio = ?, precio_venta = ? WHERE id = ?");
            $stmtKardex  = $pdo->prepare("
                INSERT INTO movimientos_inventario
                (id_producto, id_usuario, tipo, cantidad, costo_unitario, stock_anterior, stock_nuevo, referencia_id)
                VALUES (?, ?, 'ENTRADA_COMPRA', ?, ?, ?, ?, ?)
            ");

            // 2. Procesar cada producto
            foreach ($items as $item) {
                $stmtProd->execute([$item['id_producto']]);
                $prod = $stmtProd->fetch();

                if (!$prod) {
                    throw new Exception("Producto no encontrado.");
                }

                $stock_anterior = (float)$prod['stock_actual'];
                $costo_anterior = (float)$prod['costo_promedio'];
                $stock_nuevo    = $stock_anterior + $item['cantidad'];

                // Fórmula de Costo Promedio Ponderado (CPP)
                if ($stock_nuevo > 0) {
                    $valor_actual = $stock_anterior * $costo_anterior;
                    $valor_compra = $item['cantidad'] * $item['costo_unitario'];
                    $nuevo_costo  = ($valor_actual + $valor_compra) / $stock_nuevo;
                } else {
                    $nuevo_costo = $item['costo_unitario'];
                }

                // Recalcular Precio de Venta según el margen del producto
                $margen             = (float)$prod['margen_ganancia'];
                $nuevo_precio_venta = (float)$prod['precio_venta'];

                if ($nuevo_costo > 0 && $margen > 0 && $margen < 100) {
                    $nuevo_precio_venta = $nuevo_costo / (1 - ($margen / 100));
                }

                // Guardar detalle de compra
                $stmtDetalle->execute([
                    $id_compra,
                    $item['id_producto'],
                    $item['cantidad'],
                    $item['costo_unitario'],
                    $item['subtotal']
                ]);

                // Actualizar stock, costo promedio y precio de venta en productos
                $stmtUpdProd->execute([
                    $stock_nuevo,
                    round($nuevo_costo, 2),
                    round($nuevo_precio_venta, 2),
                    $item['id_producto']
                ]);

                // Registrar movimiento en Kardex
                $stmtKardex->execute([
                    $item['id_producto'],
                    $id_usuario,
                    $item['cantidad'],
                    $item['costo_unitario'],
                    $stock_anterior,
                    $stock_nuevo,
                    $id_compra
                ]);
            }

            $pdo->commit();
            header('Location: ../views/compras.php?msg=creado');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ../views/compras.php?error=transaccion');
            exit;
        }
    }

    if ($accion === 'editar') {
        $id_compra         = (int)($_POST['id'] ?? 0);
        $id_proveedor      = (int)($_POST['id_proveedor'] ?? 0);
        $numero_factura    = trim($_POST['numero_factura'] ?? '');
        $fecha_factura     = !empty($_POST['fecha_factura']) ? $_POST['fecha_factura'] : date('Y-m-d');
        $tipo_pago         = ($_POST['tipo_pago'] ?? 'CONTADO') === 'CREDITO' ? 'CREDITO' : 'CONTADO';
        $dias_credito      = ($tipo_pago === 'CREDITO') ? max(0, (int)($_POST['dias_credito'] ?? 0)) : 0;
        $fecha_vencimiento = ($tipo_pago === 'CREDITO' && !empty($_POST['fecha_vencimiento']))
                             ? $_POST['fecha_vencimiento']
                             : null;
        $id_usuario        = (int)$_SESSION['usuario_id'];

        $stmtChkUser = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND activo = 1");
        $stmtChkUser->execute([$id_usuario]);
        if (!$stmtChkUser->fetch()) {
            session_destroy();
            header('Location: ../views/login.php');
            exit;
        }

        $productos_id = $_POST['producto_id'] ?? [];
        $cantidades   = $_POST['cantidad'] ?? [];
        $costos       = $_POST['costo_unitario'] ?? [];

        $items = [];
        $total = 0;

        for ($i = 0; $i < count($productos_id); $i++) {
            $pid  = (int)$productos_id[$i];
            $cant = (float)$cantidades[$i];
            $cost = (float)$costos[$i];

            if ($pid > 0 && $cant > 0 && $cost >= 0) {
                $sub = $cant * $cost;
                $items[] = [
                    'id_producto'    => $pid,
                    'cantidad'       => $cant,
                    'costo_unitario' => $cost,
                    'subtotal'       => $sub
                ];
                $total += $sub;
            }
        }

        if ($id_compra <= 0 || $id_proveedor <= 0 || $numero_factura === '' || empty($items)) {
            header('Location: ../views/compras.php?error=datos_incompletos' . ($id_compra > 0 ? '&editar=' . $id_compra : ''));
            exit;
        }

        try {
            $pdo->beginTransaction();

            // 1. Verificar compra existente y pagos asociados
            $stmtExist = $pdo->prepare("SELECT id FROM compras WHERE id = ? FOR UPDATE");
            $stmtExist->execute([$id_compra]);
            if (!$stmtExist->fetch()) {
                $pdo->rollBack();
                header('Location: ../views/compras.php?error=no_encontrada');
                exit;
            }

            $stmtPagos = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos_proveedores WHERE id_compra = ?");
            $stmtPagos->execute([$id_compra]);
            $total_pagado = (float)$stmtPagos->fetchColumn();

            if ($total_pagado > 0 && $total + 0.001 < $total_pagado) {
                $pdo->rollBack();
                header('Location: ../views/compras.php?error=total_menor_pagado&editar=' . $id_compra);
                exit;
            }

            if ($tipo_pago === 'CONTADO') {
                $estado = 'PAGADA';
            } elseif ($total_pagado >= $total && $total > 0) {
                $estado = 'PAGADA';
            } elseif ($total_pagado > 0) {
                $estado = 'PARCIAL';
            } else {
                $estado = 'PENDIENTE';
            }

            // 2. Obtener detalle anterior y revertir su efecto en inventario
            $stmtOldDet = $pdo->prepare("SELECT id_producto, cantidad, costo_unitario FROM detalle_compras WHERE id_compra = ?");
            $stmtOldDet->execute([$id_compra]);
            $oldItems = $stmtOldDet->fetchAll();

            $stmtProd    = $pdo->prepare("SELECT stock_actual, costo_promedio, margen_ganancia, precio_venta FROM productos WHERE id = ? FOR UPDATE");
            $stmtUpdProd = $pdo->prepare("UPDATE productos SET stock_actual = ?, costo_promedio = ?, precio_venta = ? WHERE id = ?");

            // Bloquear todos los productos involucrados (viejos y nuevos) en un mapa de estado
            $estadoProductos = [];
            $idsInvolucrados = array_unique(array_merge(
                array_column($oldItems, 'id_producto'),
                array_column($items, 'id_producto')
            ));
            sort($idsInvolucrados);

            foreach ($idsInvolucrados as $pid) {
                $stmtProd->execute([$pid]);
                $prod = $stmtProd->fetch();
                if (!$prod) {
                    throw new Exception("Producto no encontrado.");
                }
                $estadoProductos[(int)$pid] = [
                    'stock'  => (float)$prod['stock_actual'],
                    'costo'  => (float)$prod['costo_promedio'],
                    'margen' => (float)$prod['margen_ganancia'],
                    'precio' => (float)$prod['precio_venta']
                ];
            }

            // Revertir efecto anterior
            foreach ($oldItems as $old) {
                $pid        = (int)$old['id_producto'];
                $cant_old   = (float)$old['cantidad'];
                $costo_old  = (float)$old['costo_unitario'];
                $stock_act  = $estadoProductos[$pid]['stock'];
                $costo_act  = $estadoProductos[$pid]['costo'];
                $stock_rev  = $stock_act - $cant_old;

                if ($stock_rev > 0) {
                    $valor_rev = max(0, ($stock_act * $costo_act) - ($cant_old * $costo_old));
                    $costo_rev = $valor_rev / $stock_rev;
                } else {
                    $costo_rev = $costo_act;
                }

                $estadoProductos[$pid]['stock'] = $stock_rev;
                $estadoProductos[$pid]['costo'] = $costo_rev;
            }

            // 3. Eliminar detalle y movimientos Kardex anteriores
            $pdo->prepare("DELETE FROM detalle_compras WHERE id_compra = ?")->execute([$id_compra]);
            $pdo->prepare("DELETE FROM movimientos_inventario WHERE tipo = 'ENTRADA_COMPRA' AND referencia_id = ?")->execute([$id_compra]);

            // 4. Actualizar cabecera de compra
            $stmtUpdCompra = $pdo->prepare("
                UPDATE compras
                SET id_proveedor = ?, numero_factura = ?, fecha_factura = ?, tipo_pago = ?, dias_credito = ?,
                    fecha_vencimiento = ?, estado = ?, total = ?
                WHERE id = ?
            ");
            $stmtUpdCompra->execute([
                $id_proveedor, $numero_factura, $fecha_factura, $tipo_pago, $dias_credito,
                $fecha_vencimiento, $estado, $total, $id_compra
            ]);

            // 5. Aplicar nuevos items y registrar nuevo Kardex
            $stmtDetalle = $pdo->prepare("
                INSERT INTO detalle_compras (id_compra, id_producto, cantidad, costo_unitario, subtotal)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtKardex = $pdo->prepare("
                INSERT INTO movimientos_inventario
                (id_producto, id_usuario, tipo, cantidad, costo_unitario, stock_anterior, stock_nuevo, referencia_id)
                VALUES (?, ?, 'ENTRADA_COMPRA', ?, ?, ?, ?, ?)
            ");

            foreach ($items as $item) {
                $pid            = $item['id_producto'];
                $stock_anterior = $estadoProductos[$pid]['stock'];
                $costo_anterior = $estadoProductos[$pid]['costo'];
                $stock_nuevo    = $stock_anterior + $item['cantidad'];

                if ($stock_anterior > 0 && $stock_nuevo > 0) {
                    $valor_actual = $stock_anterior * $costo_anterior;
                    $valor_compra = $item['cantidad'] * $item['costo_unitario'];
                    $nuevo_costo  = ($valor_actual + $valor_compra) / $stock_nuevo;
                } else {
                    $nuevo_costo = $item['costo_unitario'];
                }

                $estadoProductos[$pid]['stock'] = $stock_nuevo;
                $estadoProductos[$pid]['costo'] = $nuevo_costo;

                $stmtDetalle->execute([
                    $id_compra,
                    $pid,
                    $item['cantidad'],
                    $item['costo_unitario'],
                    $item['subtotal']
                ]);

                $stmtKardex->execute([
                    $pid,
                    $id_usuario,
                    $item['cantidad'],
                    $item['costo_unitario'],
                    max(0, $stock_anterior),
                    $stock_nuevo,
                    $id_compra
                ]);
            }

            // Verificar que ningún producto quede con stock negativo tras el ajuste
            foreach ($estadoProductos as $pid => $info) {
                if ($info['stock'] < -0.0001) {
                    $pdo->rollBack();
                    header('Location: ../views/compras.php?error=sin_stock_revertir&editar=' . $id_compra);
                    exit;
                }
                $nuevo_costo  = $info['costo'];
                $margen       = $info['margen'];
                $nuevo_precio = $info['precio'];
                if ($nuevo_costo > 0 && $margen > 0 && $margen < 100) {
                    $nuevo_precio = $nuevo_costo / (1 - ($margen / 100));
                }
                $stmtUpdProd->execute([
                    max(0, round($info['stock'], 2)),
                    round($nuevo_costo, 2),
                    round($nuevo_precio, 2),
                    $pid
                ]);
            }

            $pdo->commit();
            header('Location: ../views/compras.php?msg=actualizado');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ../views/compras.php?error=transaccion&editar=' . $id_compra);
            exit;
        }
    }

    if ($accion === 'eliminar') {
        $id_compra = (int)($_POST['id'] ?? 0);
        if ($id_compra <= 0) {
            header('Location: ../views/compras.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtExist = $pdo->prepare("SELECT id FROM compras WHERE id = ? FOR UPDATE");
            $stmtExist->execute([$id_compra]);
            if (!$stmtExist->fetch()) {
                $pdo->rollBack();
                header('Location: ../views/compras.php?error=no_encontrada');
                exit;
            }

            // No permitir eliminar si ya tiene pagos/abonos registrados
            $stmtPagos = $pdo->prepare("SELECT COUNT(*) FROM pagos_proveedores WHERE id_compra = ?");
            $stmtPagos->execute([$id_compra]);
            if ((int)$stmtPagos->fetchColumn() > 0) {
                $pdo->rollBack();
                header('Location: ../views/compras.php?error=con_pagos');
                exit;
            }

            // Revertir stock y costo promedio de cada producto
            $stmtOldDet = $pdo->prepare("SELECT id_producto, cantidad, costo_unitario FROM detalle_compras WHERE id_compra = ?");
            $stmtOldDet->execute([$id_compra]);
            $oldItems = $stmtOldDet->fetchAll();

            $stmtProd    = $pdo->prepare("SELECT stock_actual, costo_promedio, margen_ganancia, precio_venta FROM productos WHERE id = ? FOR UPDATE");
            $stmtUpdProd = $pdo->prepare("UPDATE productos SET stock_actual = ?, costo_promedio = ?, precio_venta = ? WHERE id = ?");

            // Agrupar estado por producto por si aparece repetido en la misma factura
            $estadoProductos = [];
            foreach ($oldItems as $old) {
                $pid = (int)$old['id_producto'];
                if (!isset($estadoProductos[$pid])) {
                    $stmtProd->execute([$pid]);
                    $prod = $stmtProd->fetch();
                    if (!$prod) {
                        throw new Exception("Producto no encontrado.");
                    }
                    $estadoProductos[$pid] = [
                        'stock'  => (float)$prod['stock_actual'],
                        'costo'  => (float)$prod['costo_promedio'],
                        'margen' => (float)$prod['margen_ganancia'],
                        'precio' => (float)$prod['precio_venta']
                    ];
                }

                $cant_old  = (float)$old['cantidad'];
                $costo_old = (float)$old['costo_unitario'];
                $stock_act = $estadoProductos[$pid]['stock'];
                $costo_act = $estadoProductos[$pid]['costo'];
                $stock_rev = $stock_act - $cant_old;

                if ($stock_rev < -0.0001) {
                    $pdo->rollBack();
                    header('Location: ../views/compras.php?error=sin_stock_revertir');
                    exit;
                }

                if ($stock_rev > 0) {
                    $valor_rev = max(0, ($stock_act * $costo_act) - ($cant_old * $costo_old));
                    $costo_rev = $valor_rev / $stock_rev;
                } else {
                    $costo_rev = $costo_act;
                }

                $estadoProductos[$pid]['stock'] = $stock_rev;
                $estadoProductos[$pid]['costo'] = $costo_rev;
            }

            foreach ($estadoProductos as $pid => $info) {
                $nuevo_costo  = $info['costo'];
                $margen       = $info['margen'];
                $nuevo_precio = $info['precio'];
                if ($nuevo_costo > 0 && $margen > 0 && $margen < 100) {
                    $nuevo_precio = $nuevo_costo / (1 - ($margen / 100));
                }
                $stmtUpdProd->execute([
                    max(0, round($info['stock'], 2)),
                    round($nuevo_costo, 2),
                    round($nuevo_precio, 2),
                    $pid
                ]);
            }

            // Eliminar movimientos de Kardex y la compra (detalle_compras se borra en cascada)
            $pdo->prepare("DELETE FROM movimientos_inventario WHERE tipo = 'ENTRADA_COMPRA' AND referencia_id = ?")->execute([$id_compra]);
            $pdo->prepare("DELETE FROM compras WHERE id = ?")->execute([$id_compra]);

            $pdo->commit();
            header('Location: ../views/compras.php?msg=eliminado');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ../views/compras.php?error=transaccion');
            exit;
        }
    }
}

header('Location: ../views/compras.php');
exit;
