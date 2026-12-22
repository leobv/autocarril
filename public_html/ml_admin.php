<?php
/**
 * Panel de Administración y Sincronización Mercado Libre
 * Autocarril Móviles
 */
require_once __DIR__ . '/ml_config.php';

// Iniciar flujo OAuth con PKCE solo cuando el usuario hace clic en Conectar/Re-vincular
if (isset($_GET['action']) && $_GET['action'] === 'connect') {
    $auth_url = ml_get_auth_url();
    header('Location: ' . $auth_url);
    exit;
}

$message = null;
$message_type = 'info';

// Procesar acción de sincronización manual
if (isset($_POST['action']) && $_POST['action'] === 'sync') {
    $res = ml_sync_items(false);
    if ($res['success']) {
        $message = "¡Sincronización completada! Se actualizaron {$res['total']} vehículos desde Mercado Libre.";
        if (!empty($res['warning'])) {
            $message .= ' (Aviso parcial: ' . $res['warning'] . ')';
            $message_type = 'warning';
        } else {
            $message_type = 'success';
        }
    } else {
        $message = "Error en la sincronización: " . $res['message'];
        $message_type = 'danger';
    }
}

// Obtener estado actual (sin sobrescribir el verificador PKCE)
$tokens = ml_get_tokens();
$token_status = ml_get_token_status();
$sync_status = ml_get_status();
$is_connected = $token_status['connected'];
$needs_reauth = (
    !$is_connected ||
    (!empty($sync_status['needs_reauth'])) ||
    ($token_status['is_expired'] && !$token_status['has_refresh_token'])
);
$connect_url = 'ml_admin.php?action=connect';

$autos_data = array();
$last_sync_time = null;
$total_autos = 0;

if (file_exists(ML_AUTOS_FILE)) {
    $raw_autos = json_decode(file_get_contents(ML_AUTOS_FILE), true);
    if ($raw_autos) {
        $autos_data = isset($raw_autos['autos']) ? $raw_autos['autos'] : array();
        $last_sync_time = isset($raw_autos['last_sync']) ? date('d/m/Y H:i:s', $raw_autos['last_sync']) : null;
        $total_autos = count($autos_data);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Sincronización Mercado Libre - Autocarril</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <link href="css/font-awesome.min.css" rel="stylesheet">
    <style>
        body { background-color: #eef2f5; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding-top: 30px; padding-bottom: 50px; }
        .panel-custom { border-radius: 10px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 25px; overflow: hidden; }
        .panel-custom .panel-heading { font-weight: bold; font-size: 18px; padding: 15px 20px; }
        .panel-custom > .panel-heading.bg-primary { background-color: #0f172a; color: #fff; border-color: #0f172a; }
        .panel-custom > .panel-heading.bg-info { background-color: #334155; color: #fff; border-color: #334155; }
        .btn-meli { background: #ffe600; color: #333; font-weight: bold; border: none; }
        .btn-meli:hover { background: #ecd300; color: #111; }
        .car-thumb { width: 70px; height: 50px; object-fit: cover; border-radius: 4px; }
        .badge-brand { background-color: #34495e; color: #fff; padding: 4px 8px; border-radius: 4px; font-size: 11px; }
        .badge-year { background-color: #2980b9; color: #fff; padding: 4px 8px; border-radius: 4px; font-size: 11px; }
        .badge-km { background-color: #7f8c8d; color: #fff; padding: 4px 8px; border-radius: 4px; font-size: 11px; }
        .table > tbody > tr > td { vertical-align: middle; }
    </style>
</head>
<body>
    <div class="container">
        
        <!-- Header -->
        <div class="row" style="margin-bottom: 20px;">
            <div class="col-md-8">
                <h2 style="margin-top: 0; color: #2c3e50; font-weight: bold;">
                    <i class="fa fa-car text-primary"></i> Panel de Sincronización - Mercado Libre
                </h2>
                <p class="text-muted">Gestiona la conexión automática de tus vehículos publicados en Mercado Libre hacia la web de Autocarril.</p>
            </div>
            <div class="col-md-4 text-right">
                <a href="index.php" class="btn btn-default"><i class="fa fa-external-link"></i> Ver Sitio Web</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible" role="alert">
                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($sync_status && isset($sync_status['success']) && $sync_status['success'] === false && !empty($sync_status['error'])): ?>
            <div class="alert alert-danger" role="alert">
                <strong><i class="fa fa-exclamation-triangle"></i> Último error de sincronización
                <?php if (!empty($sync_status['last_attempt'])): ?>
                    (<?php echo date('d/m/Y H:i:s', (int)$sync_status['last_attempt']); ?>)
                <?php endif; ?>:</strong><br>
                <?php echo htmlspecialchars($sync_status['error']); ?>
                <?php if (!empty($sync_status['code'])): ?>
                    <br><small>Código HTTP: <strong><?php echo (int)$sync_status['code']; ?></strong></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Estado de Conexión -->
        <div class="row">
            <div class="col-md-6">
                <div class="panel panel-default panel-custom">
                    <div class="panel-heading bg-primary" style="color: #fff;">
                        <i class="fa fa-plug"></i> Estado de Conexión
                    </div>
                    <div class="panel-body">
                        <?php if (!$is_connected): ?>
                            <div style="margin-bottom: 15px;">
                                <span class="label label-danger" style="font-size: 14px; padding: 6px 12px;">
                                    <i class="fa fa-times-circle"></i> NO CONECTADO
                                </span>
                            </div>
                            <p>Haz clic en el siguiente botón para autorizar a Autocarril a leer tus publicaciones de vehículos:</p>
                            <a href="<?php echo htmlspecialchars($connect_url); ?>" class="btn btn-meli btn-lg btn-block" style="text-align: center;">
                                <i class="fa fa-handshake-o"></i> Conectar con Mercado Libre
                            </a>
                        <?php elseif ($needs_reauth): ?>
                            <div style="margin-bottom: 15px;">
                                <span class="label label-warning" style="font-size: 13px; padding: 6px 12px; display: inline-block; margin-bottom: 8px;">
                                    <i class="fa fa-exclamation-triangle"></i> SESIÓN VENCIDA / REQUIERE RE-VINCULACIÓN
                                </span>
                                <?php if (!empty($token_status['user_id'])): ?>
                                    <br><span class="text-muted">ID de Vendedor: <strong><?php echo htmlspecialchars($token_status['user_id']); ?></strong></span>
                                <?php endif; ?>
                            </div>
                            <p class="text-danger" style="font-size: 13px;">
                                El token de acceso de Mercado Libre venció o no pudo renovarse automáticamente. Volvé a vincular tu cuenta para restablecer la sincronización.
                            </p>
                            <p class="text-muted" style="font-size: 12px;">
                                Refresh token guardado: <strong><?php echo $token_status['has_refresh_token'] ? 'Sí' : 'No'; ?></strong>
                                <?php if (!empty($token_status['expires_at'])): ?>
                                    &nbsp;|&nbsp; Vencimiento token: <strong><?php echo date('d/m/Y H:i:s', (int)$token_status['expires_at']); ?></strong>
                                <?php endif; ?>
                            </p>
                            <a href="<?php echo htmlspecialchars($connect_url); ?>" class="btn btn-meli btn-lg btn-block" style="text-align: center;">
                                <i class="fa fa-refresh"></i> Re-vincular con Mercado Libre
                            </a>
                        <?php else: ?>
                            <div style="display: flex; align-items: center; margin-bottom: 15px; flex-wrap: wrap;">
                                <span class="label label-success" style="font-size: 14px; padding: 6px 12px; margin-right: 10px;">
                                    <i class="fa fa-check-circle"></i> CONECTADO
                                </span>
                                <?php if (!empty($token_status['user_id'])): ?>
                                    <span class="text-muted">ID de Vendedor: <strong><?php echo htmlspecialchars($token_status['user_id']); ?></strong></span>
                                <?php endif; ?>
                            </div>
                            <p class="text-muted" style="font-size: 13px; margin-bottom: 8px;">
                                Tu cuenta se encuentra enlazada y el sistema renueva los permisos automáticamente.
                            </p>
                            <p class="text-muted" style="font-size: 12px;">
                                Refresh token: <strong><?php echo $token_status['has_refresh_token'] ? 'Sí' : 'No'; ?></strong>
                                &nbsp;|&nbsp;
                                <?php if ($token_status['is_expired']): ?>
                                    Token actual: <strong class="text-warning">Vencido (se renovará al sincronizar)</strong>
                                <?php else: ?>
                                    Vence: <strong><?php echo date('d/m/Y H:i:s', (int)$token_status['expires_at']); ?></strong>
                                <?php endif; ?>
                            </p>
                            <a href="<?php echo htmlspecialchars($connect_url); ?>" class="btn btn-xs btn-default">
                                <i class="fa fa-refresh"></i> Re-vincular cuenta
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Resumen de Autos -->
            <div class="col-md-6">
                <div class="panel panel-default panel-custom">
                    <div class="panel-heading bg-info" style="color: #fff;">
                        <i class="fa fa-refresh"></i> Acciones y Resumen
                    </div>
                    <div class="panel-body">
                        <div class="row">
                            <div class="col-xs-6 text-center" style="border-right: 1px solid #eee;">
                                <h3 style="margin: 5px 0; font-weight: bold; color: #2980b9;"><?php echo $total_autos; ?></h3>
                                <span class="text-muted">Autos en la web</span>
                            </div>
                            <div class="col-xs-6 text-center">
                                <h5 style="margin: 5px 0; font-weight: bold; color: #27ae60;">
                                    <?php echo $last_sync_time ? $last_sync_time : 'Nunca'; ?>
                                </h5>
                                <span class="text-muted">Última sincronización</span>
                            </div>
                        </div>
                        <hr style="margin: 15px 0;">
                        <?php if ($is_connected): ?>
                            <form method="POST" action="ml_admin.php">
                                <input type="hidden" name="action" value="sync">
                                <button type="submit" class="btn btn-success btn-block btn-lg" style="font-weight: bold;">
                                    <i class="fa fa-refresh fa-spin-hover"></i> Sincronizar Autos Ahora
                                </button>
                            </form>
                        <?php else: ?>
                            <button class="btn btn-default btn-block btn-lg" disabled>
                                Primero debes conectar tu cuenta
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Listado de Autos Sincronizados -->
        <div class="row">
            <div class="col-md-12">
                <div class="panel panel-default panel-custom">
                    <div class="panel-heading">
                        <i class="fa fa-list"></i> Vehículos Sincronizados Actualmente (<?php echo $total_autos; ?>)
                    </div>
                    <div class="panel-body">
                        <?php if (empty($autos_data)): ?>
                            <div class="alert alert-warning text-center">
                                <p><i class="fa fa-info-circle"></i> Aún no se han sincronizado vehículos o la lista está vacía.</p>
                                <?php if ($is_connected): ?>
                                    <p>Presiona el botón verde <strong>"Sincronizar Autos Ahora"</strong> arriba para cargar tu stock.</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-striped">
                                    <thead>
                                        <tr>
                                            <th>Foto</th>
                                            <th>Marca / Modelo</th>
                                            <th>Título</th>
                                            <th>Año</th>
                                            <th>Kilómetros</th>
                                            <th>Precio</th>
                                            <th>Enlace ML</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($autos_data as $auto): ?>
                                            <tr>
                                                <td>
                                                    <?php if (!empty($auto['picture'])): ?>
                                                        <img src="<?php echo htmlspecialchars($auto['picture']); ?>" class="car-thumb" alt="Foto">
                                                    <?php else: ?>
                                                        <span class="text-muted"><i class="fa fa-picture-o fa-2x"></i></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge-brand"><?php echo htmlspecialchars($auto['brand']); ?></span>
                                                    <?php if (!empty($auto['model'])): ?>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($auto['model']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><strong><?php echo htmlspecialchars($auto['title']); ?></strong></td>
                                                <td>
                                                    <?php if (!empty($auto['year'])): ?>
                                                        <span class="badge-year"><?php echo htmlspecialchars($auto['year']); ?></span>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($auto['km'])): ?>
                                                        <span class="badge-km"><?php echo htmlspecialchars(number_format((float)str_replace('.', '', $auto['km']), 0, ',', '.')); ?> km</span>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td style="font-weight: bold; color: #27ae60; font-size: 15px;">
                                                    <?php echo ml_format_price($auto['price'], $auto['currency']); ?>
                                                </td>
                                                <td>
                                                    <a href="<?php echo htmlspecialchars($auto['permalink']); ?>" target="_blank" class="btn btn-xs btn-primary">
                                                        <i class="fa fa-external-link"></i> Ver en ML
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <script src="js/jquery.js"></script>
    <script src="js/bootstrap.min.js"></script>
</body>
</html>
