<?php
// Variables esperadas: $empresa (desde config/conexion.php) y opcionalmente $modo_encabezado ('informe' | 'ticket')
$modoEncabezado = $modo_encabezado ?? 'informe';
$logoOk = !empty($empresa['logo']) && is_file(dirname(__DIR__, 2) . '/' . $empresa['logo']);
?>
<?php if ($modoEncabezado === 'ticket'): ?>
    <div style="text-align: center; margin-bottom: 6px;">
        <?php if ($logoOk): ?>
            <img src="../<?= htmlspecialchars($empresa['logo']) ?>" alt="Logo"
                 style="max-height: 55px; max-width: 160px; object-fit: contain; margin-bottom: 4px; display: block; margin-left: auto; margin-right: auto;">
        <?php endif; ?>
        <div style="font-size: 16px; font-weight: bold; letter-spacing: 0.5px;"><?= htmlspecialchars($empresa['nombre_negocio']) ?></div>
        <?php if (!empty($empresa['ruc'])): ?>
            <div style="font-size: 11px;">RUC: <?= htmlspecialchars($empresa['ruc']) ?></div>
        <?php endif; ?>
        <?php if (!empty($empresa['direccion'])): ?>
            <div style="font-size: 11px;"><?= htmlspecialchars($empresa['direccion']) ?></div>
        <?php endif; ?>
        <?php if (!empty($empresa['telefono'])): ?>
            <div style="font-size: 11px;">Tel: <?= htmlspecialchars($empresa['telefono']) ?></div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="d-flex align-items-center justify-content-end gap-3 text-end">
        <div>
            <div class="fw-bold fs-5 mb-0"><?= htmlspecialchars($empresa['nombre_negocio']) ?></div>
            <?php if (!empty($empresa['ruc'])): ?>
                <div class="small text-muted">RUC: <?= htmlspecialchars($empresa['ruc']) ?></div>
            <?php endif; ?>
            <?php if (!empty($empresa['direccion'])): ?>
                <div class="small text-muted"><?= htmlspecialchars($empresa['direccion']) ?></div>
            <?php endif; ?>
            <?php if (!empty($empresa['telefono']) || !empty($empresa['correo'])): ?>
                <div class="small text-muted">
                    <?= $empresa['telefono'] ? 'Tel: ' . htmlspecialchars($empresa['telefono']) : '' ?>
                    <?= ($empresa['telefono'] && $empresa['correo']) ? ' &middot; ' : '' ?>
                    <?= htmlspecialchars($empresa['correo']) ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($logoOk): ?>
            <img src="../<?= htmlspecialchars($empresa['logo']) ?>" alt="Logo"
                 style="max-height: 64px; max-width: 150px; object-fit: contain;">
        <?php endif; ?>
    </div>
<?php endif; ?>
