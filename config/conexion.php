<?php
// En producción: no exponer errores técnicos al usuario
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('America/Managua');

$host    = 'localhost';
$db      = 'tpvweb';
$user    = 'root';
$pass    = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die('Error de conexión a la base de datos: ' . $e->getMessage());
}

// Cargar configuración general (moneda + datos del negocio)
$cfg = $pdo->query("SELECT * FROM configuracion WHERE id = 1")->fetch() ?: [];

if (!defined('MONEDA_CODIGO')) {
    define('MONEDA_CODIGO', $cfg['moneda_codigo'] ?? 'NIO');
}
if (!defined('MONEDA')) {
    define('MONEDA', $cfg['moneda_simbolo'] ?? 'C$');
}
if (!defined('TASA_CAMBIO')) {
    define('TASA_CAMBIO', (float)($cfg['tasa_cambio'] ?? 36.6243));
}

$empresa = [
    'nombre_negocio' => !empty($cfg['nombre_negocio']) ? $cfg['nombre_negocio'] : 'TPVWeb',
    'ruc'            => $cfg['ruc'] ?? '',
    'telefono'       => $cfg['telefono'] ?? '',
    'correo'         => $cfg['correo'] ?? '',
    'direccion'      => $cfg['direccion'] ?? '',
    'logo'           => $cfg['logo'] ?? '',
    'mensaje_ticket' => !empty($cfg['mensaje_ticket']) ? $cfg['mensaje_ticket'] : '¡Gracias por su compra!',
];
