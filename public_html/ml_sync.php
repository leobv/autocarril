<?php
/**
 * Script de sincronización autónomo
 * Puede ser llamado por Cron Job o HTTP GET (ej: ml_sync.php?key=autocarril_cron)
 */
require_once __DIR__ . '/ml_config.php';

header('Content-Type: application/json; charset=utf-8');

$res = ml_sync_items(false);

if (!$res['success']) {
    http_response_code(500);
}

echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
