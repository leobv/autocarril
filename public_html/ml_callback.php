<?php
/**
 * Callback de autorización OAuth de Mercado Libre
 * Recibe el código y obtiene los tokens de acceso
 */
require_once __DIR__ . '/ml_config.php';

$error = null;
$success = false;
$sync_res = null;

if (isset($_GET['code']) && !empty($_GET['code'])) {
    $code = trim($_GET['code']);
    $auth_res = ml_exchange_code($code);
    
    if ($auth_res['success']) {
        $success = true;
        // Ejecutar primera sincronización inmediata
        $sync_res = ml_sync_items();
    } else {
        $error = $auth_res['error'];
    }
} elseif (isset($_GET['error'])) {
    $error = isset($_GET['error_description']) ? $_GET['error_description'] : $_GET['error'];
} else {
    $error = 'No se recibió ningún código de autorización.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vinculación Mercado Libre - Autocarril</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <link href="css/font-awesome.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: 'Open Sans', sans-serif; padding-top: 50px; }
        .card-box { background: #fff; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); padding: 40px; max-width: 650px; margin: 0 auto; text-align: center; }
        .icon-success { color: #27ae60; font-size: 70px; margin-bottom: 20px; }
        .icon-error { color: #e74c3c; font-size: 70px; margin-bottom: 20px; }
        .btn-custom { margin: 10px 5px; padding: 12px 25px; font-weight: bold; border-radius: 30px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card-box">
            <?php if ($success): ?>
                <i class="fa fa-check-circle icon-success"></i>
                <h2 style="color: #2c3e50; font-weight: bold;">¡Conexión Exitosa con Mercado Libre!</h2>
                <p class="lead" style="color: #555;">Tu cuenta de Mercado Libre ha sido vinculada correctamente con Autocarril.</p>
                
                <?php if ($sync_res && $sync_res['success']): ?>
                    <div class="alert alert-success" style="text-align: left; margin-top: 20px;">
                        <strong><i class="fa fa-car"></i> Vehículos sincronizados:</strong> <?php echo (int)$sync_res['total']; ?> autos activos encontrados.
                    </div>
                <?php elseif ($sync_res && !$sync_res['success']): ?>
                    <div class="alert alert-warning" style="text-align: left; margin-top: 20px;">
                        <strong><i class="fa fa-exclamation-triangle"></i> Aviso en la sincronización inicial:</strong><br>
                        <?php echo htmlspecialchars(isset($sync_res['message']) ? $sync_res['message'] : 'No se pudieron sincronizar los vehículos.'); ?>
                    </div>
                <?php endif; ?>

                <div style="margin-top: 30px;">
                    <a href="index.php" class="btn btn-primary btn-custom"><i class="fa fa-home"></i> Ver Sitio Web</a>
                    <a href="ml_admin.php" class="btn btn-default btn-custom"><i class="fa fa-dashboard"></i> Ir al Panel de Control</a>
                </div>
            <?php else: ?>
                <i class="fa fa-times-circle icon-error"></i>
                <h2 style="color: #c0392b; font-weight: bold;">Error de Vinculación</h2>
                <p class="text-danger"><?php echo htmlspecialchars($error); ?></p>
                <div style="margin-top: 30px;">
                    <a href="ml_admin.php" class="btn btn-warning btn-custom"><i class="fa fa-repeat"></i> Volver a Intentar</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
