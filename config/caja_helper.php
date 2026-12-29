<?php
function calcularResumenCaja(PDO $pdo, array $caja): array
{
    $idCaja   = (int)$caja['id'];
    $inicio   = $caja['fecha_apertura'];
    $fin      = !empty($caja['fecha_cierre'])
                ? $caja['fecha_cierre']
                : $pdo->query("SELECT NOW()")->fetchColumn();

    $montoInicial = (float)$caja['monto_inicial'];

    // 1. Ventas al contado del turno (excluye anuladas), separadas por método
    $stmtVentas = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN tipo_pago = 'CONTADO' AND metodo_pago = 'EFECTIVO' THEN total ELSE 0 END), 0) AS ventas_efectivo,
            COALESCE(SUM(CASE WHEN tipo_pago = 'CONTADO' AND metodo_pago = 'TARJETA' THEN total ELSE 0 END), 0) AS ventas_tarjeta,
            COALESCE(SUM(CASE WHEN tipo_pago = 'CONTADO' AND metodo_pago = 'TRANSFERENCIA' THEN total ELSE 0 END), 0) AS ventas_transferencia,
            COALESCE(SUM(CASE WHEN tipo_pago = 'CREDITO' THEN total ELSE 0 END), 0) AS ventas_credito,
            COALESCE(SUM(CASE WHEN tipo_pago = 'CONTADO' THEN 1 ELSE 0 END), 0) AS cant_contado,
            COALESCE(SUM(CASE WHEN tipo_pago = 'CREDITO' THEN 1 ELSE 0 END), 0) AS cant_credito
        FROM ventas
        WHERE estado != 'ANULADA'
          AND fecha BETWEEN ? AND ?
    ");
    $stmtVentas->execute([$inicio, $fin]);
    $v = $stmtVentas->fetch() ?: [];

    // 2. Cobros / abonos de clientes sobre ventas a crédito en el turno
    $stmtCobros = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN pc.metodo_pago = 'EFECTIVO' THEN pc.monto ELSE 0 END), 0) AS cobros_efectivo,
            COALESCE(SUM(CASE WHEN pc.metodo_pago = 'TARJETA' THEN pc.monto ELSE 0 END), 0) AS cobros_tarjeta,
            COALESCE(SUM(CASE WHEN pc.metodo_pago = 'TRANSFERENCIA' THEN pc.monto ELSE 0 END), 0) AS cobros_transferencia
        FROM pagos_clientes pc
        INNER JOIN ventas v ON pc.id_venta = v.id
        WHERE v.tipo_pago = 'CREDITO'
          AND v.estado != 'ANULADA'
          AND pc.fecha_pago BETWEEN ? AND ?
    ");
    $stmtCobros->execute([$inicio, $fin]);
    $pc = $stmtCobros->fetch() ?: [];

    // 3. Movimientos de efectivo registrados directamente en ESTA caja
    $stmtMov = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN tipo = 'INGRESO' AND metodo_pago = 'EFECTIVO' THEN monto ELSE 0 END), 0) AS ingresos_caja,
            COALESCE(SUM(CASE WHEN tipo = 'GASTO'   AND metodo_pago = 'EFECTIVO' THEN monto ELSE 0 END), 0) AS gastos_caja
        FROM movimientos_caja
        WHERE id_caja = ?
    ");
    $stmtMov->execute([$idCaja]);
    $mc = $stmtMov->fetch() ?: [];

    // 4. Informativo: pagos a proveedores en efectivo durante el turno
    // (No se restan automático para no descuadrar la gaveta si se pagaron desde banco o billetera)
    $stmtProv = $pdo->prepare("
        SELECT COALESCE(SUM(monto), 0)
        FROM pagos_proveedores
        WHERE metodo_pago = 'EFECTIVO'
          AND fecha_pago BETWEEN ? AND ?
    ");
    $stmtProv->execute([$inicio, $fin]);
    $pagosProvEf = (float)$stmtProv->fetchColumn();

    $ventasEf   = (float)($v['ventas_efectivo'] ?? 0);
    $cobrosEf   = (float)($pc['cobros_efectivo'] ?? 0);
    $ingresosCj = (float)($mc['ingresos_caja'] ?? 0);
    $gastosCj   = (float)($mc['gastos_caja'] ?? 0);

    $esperadoEfectivo = round($montoInicial + $ventasEf + $cobrosEf + $ingresosCj - $gastosCj, 2);

    return [
        'fecha_fin'            => $fin,
        'monto_inicial'        => $montoInicial,
        'ventas_efectivo'      => $ventasEf,
        'ventas_tarjeta'       => (float)($v['ventas_tarjeta'] ?? 0),
        'ventas_transferencia' => (float)($v['ventas_transferencia'] ?? 0),
        'ventas_credito'       => (float)($v['ventas_credito'] ?? 0),
        'cant_contado'         => (int)($v['cant_contado'] ?? 0),
        'cant_credito'         => (int)($v['cant_credito'] ?? 0),
        'cobros_efectivo'      => $cobrosEf,
        'cobros_tarjeta'       => (float)($pc['cobros_tarjeta'] ?? 0),
        'cobros_transferencia' => (float)($pc['cobros_transferencia'] ?? 0),
        'ingresos_caja'        => $ingresosCj,
        'gastos_caja'          => $gastosCj,
        'pagos_prov_efectivo'  => $pagosProvEf,
        'esperado_efectivo'    => $esperadoEfectivo,
    ];
}
