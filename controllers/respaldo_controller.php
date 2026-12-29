<?php
session_start();
require_once '../config/conexion.php';
require_once '../config/seguridad.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/configuracion.php');
    exit;
}

requerirPermisoControlador($pdo, 'configuracion');
csrf_validar();

if (($_SESSION['usuario_rol'] ?? '') !== 'ADMIN') {
    http_response_code(403);
    exit('Solo el propietario (ADMIN) puede descargar respaldos.');
}

// Limpiar cualquier salida previa
while (ob_get_level() > 0) {
    ob_end_clean();
}

$nombreArchivo = 'respaldo_tpvweb_' . date('Y-m-d_His') . '.sql';
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "-- Respaldo TPVWeb\n";
echo "-- Generado: " . date('Y-m-d H:i:s') . "\n\n";
echo "SET NAMES utf8mb4;\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

$tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

foreach ($tablas as $filaTabla) {
    $tabla = $filaTabla[0];
    $tablaSql = '`' . str_replace('`', '``', $tabla) . '`';

    echo "-- ---------------------------------------------\n";
    echo "-- Tabla: {$tablaSql}\n";
    echo "-- ---------------------------------------------\n";
    echo "DROP TABLE IF EXISTS {$tablaSql};\n";

    $createRow = $pdo->query("SHOW CREATE TABLE {$tablaSql}")->fetch(PDO::FETCH_NUM);
    echo $createRow[1] . ";\n\n";

    $stmtDatos = $pdo->query("SELECT * FROM {$tablaSql}");
    while ($row = $stmtDatos->fetch(PDO::FETCH_ASSOC)) {
        $columnas = array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
        $valores  = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
        echo "INSERT INTO {$tablaSql} (" . implode(', ', $columnas) . ") VALUES (" . implode(', ', $valores) . ");\n";
    }
    echo "\n";
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
exit;
