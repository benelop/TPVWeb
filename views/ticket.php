<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once '../config/conexion.php';

$id_venta = (int)($_GET['id'] ?? 0);
if ($id_venta <= 0) {
    die('Comprobante no válido.');
}

$stmtVenta = $pdo->prepare("
    SELECT
        v.*,
        COALESCE(c.nombre, 'Cliente General') AS cliente_nombre,
        c.identificacion AS cliente_id,
        u.nombre AS cajero_nombre
    FROM ventas v
    LEFT JOIN clientes c ON v.id_cliente = c.id
    INNER JOIN usuarios u ON v.id_usuario = u.id
    WHERE v.id = ?
");
$stmtVenta->execute([$id_venta]);
$venta = $stmtVenta->fetch();

if (!$venta) {
    die('Venta no encontrada.');
}

$stmtDet = $pdo->prepare("
    SELECT
        dv.*,
        p.codigo_barras,
        p.nombre AS producto_nombre,
        p.moneda
    FROM detalle_ventas dv
    INNER JOIN productos p ON dv.id_producto = p.id
    WHERE dv.id_venta = ?
    ORDER BY dv.id ASC
");
$stmtDet->execute([$id_venta]);
$detalles = $stmtDet->fetchAll();

$total    = (float)$venta['total'];
$recibido = isset($_GET['recibido']) && $_GET['recibido'] !== '' ? (float)$_GET['recibido'] : null;
$cambio   = ($recibido !== null && $recibido >= $total) ? ($recibido - $total) : null;
$simbolo  = MONEDA;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket <?= htmlspecialchars($venta['numero_comprobante']) ?> - TPVWeb</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            color: #111;
            background: #f0f2f5;
            margin: 0;
            padding: 16px;
        }
        .ticket {
            width: 100%;
            max-width: 300px;
            margin: 0 auto;
            background: #fff;
            padding: 16px 14px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        }
        .center {
            text-align: center;
        }
        .right {
            text-align: right;
        }
        .bold {
            font-weight: bold;
        }
        .titulo {
            font-size: 18px;
            font-weight: bold;
            letter-spacing: 1px;
            margin: 0;
        }
        .subtitulo {
            font-size: 11px;
            color: #444;
            margin: 2px 0 0;
        }
        .linea {
            border: 0;
            border-top: 1px dashed #333;
            margin: 8px 0;
        }
        .info-fila {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 2px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 3px 0;
            vertical-align: top;
            font-size: 11px;
        }
        th {
            border-bottom: 1px dashed #333;
            text-align: left;
        }
        .prod-nombre {
            font-weight: bold;
            display: block;
        }
        .prod-meta {
            font-size: 10px;
            color: #444;
        }
        .total-fila {
            display: flex;
            justify-content: space-between;
            font-size: 15px;
            font-weight: bold;
            margin: 4px 0;
        }
        .acciones {
            max-width: 300px;
            margin: 12px auto 0;
            display: flex;
            gap: 8px;
        }
        .btn {
            flex: 1;
            padding: 8px 10px;
            font-family: Arial, sans-serif;
            font-size: 13px;
            font-weight: bold;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }
        .btn-imprimir {
            background: #198754;
            color: #fff;
        }
        .btn-volver {
            background: #6c757d;
            color: #fff;
        }
        @page {
            margin: 3mm;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .ticket {
                max-width: 100%;
                box-shadow: none;
                padding: 4px;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="ticket">
    <?php $modo_encabezado = 'ticket'; include __DIR__ . '/partials/encabezado_negocio.php'; ?>
    <div class="center">
        <p class="subtitulo">Comprobante de Venta</p>
    </div>

    <hr class="linea">

    <div class="info-fila">
        <span>N° Ticket:</span>
        <span class="bold"><?= htmlspecialchars($venta['numero_comprobante']) ?></span>
    </div>
    <div class="info-fila">
        <span>Fecha:</span>
        <span><?= date('d/m/Y H:i', strtotime($venta['fecha'])) ?></span>
    </div>
    <div class="info-fila">
        <span>Cajero:</span>
        <span><?= htmlspecialchars($venta['cajero_nombre']) ?></span>
    </div>
    <div class="info-fila">
        <span>Cliente:</span>
        <span><?= htmlspecialchars($venta['cliente_nombre']) ?></span>
    </div>
    <?php if (!empty($venta['cliente_id'])): ?>
    <div class="info-fila">
        <span>ID/RUC:</span>
        <span><?= htmlspecialchars($venta['cliente_id']) ?></span>
    </div>
    <?php endif; ?>
    <div class="info-fila">
        <span>Condición:</span>
        <span class="bold"><?= htmlspecialchars($venta['tipo_pago']) ?></span>
    </div>
    <?php if ($venta['tipo_pago'] === 'CREDITO' && !empty($venta['fecha_vencimiento'])): ?>
    <div class="info-fila">
        <span>Vence:</span>
        <span><?= date('d/m/Y', strtotime($venta['fecha_vencimiento'])) ?> (<?= (int)$venta['dias_credito'] ?> días)</span>
    </div>
    <?php endif; ?>
    <div class="info-fila">
        <span>Pago:</span>
        <span><?= htmlspecialchars($venta['metodo_pago']) ?></span>
    </div>

    <hr class="linea">

    <table>
        <thead>
            <tr>
                <th>Descripción</th>
                <th class="right">Importe</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($detalles as $d): ?>
                <tr>
                    <td>
                        <span class="prod-nombre"><?= htmlspecialchars($d['producto_nombre']) ?></span>
                        <span class="prod-meta">
                            <?= number_format((float)$d['cantidad'], 2) ?> x <?= $simbolo ?><?= number_format((float)$d['precio_venta'], 2) ?>
                        </span>
                    </td>
                    <td class="right bold">
                        <?= $simbolo ?><?= number_format((float)$d['subtotal'], 2) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <hr class="linea">

    <div class="total-fila">
        <span>TOTAL:</span>
        <span><?= $simbolo ?><?= number_format($total, 2) ?></span>
    </div>

    <?php if ($venta['tipo_pago'] === 'CONTADO' && $recibido !== null && $recibido > 0): ?>
        <div class="info-fila">
            <span>Recibido:</span>
            <span><?= $simbolo ?><?= number_format($recibido, 2) ?></span>
        </div>
        <div class="info-fila bold">
            <span>Cambio:</span>
            <span><?= $simbolo ?><?= number_format($cambio ?? 0, 2) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($venta['tipo_pago'] === 'CREDITO'): ?>
        <div class="info-fila bold">
            <span>Estado:</span>
            <span><?= htmlspecialchars($venta['estado']) ?></span>
        </div>
    <?php endif; ?>

    <hr class="linea">

    <div class="center">
        <p class="bold" style="margin: 4px 0 2px;"><?= htmlspecialchars($empresa['mensaje_ticket']) ?></p>
        <p class="subtitulo">Conserve este comprobante</p>
    </div>
</div>

<div class="acciones no-print" id="acciones-ticket">
    <button type="button" class="btn btn-imprimir" onclick="window.print()">Imprimir Ticket</button>
    <a href="tpv.php" class="btn btn-volver">Volver al TPV</a>
</div>

<script>
    if (window.self !== window.top) {
        document.getElementById('acciones-ticket').style.display = 'none';
    }
</script>

</body>
</html>
