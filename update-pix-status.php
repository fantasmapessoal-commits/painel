<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$providedToken = $_SERVER['HTTP_X_PANEL_TOKEN'] ?? (string) request_value('token', '');
$secret = get_setting('collector_secret', '');

if ($secret === '' || !hash_equals($secret, $providedToken)) {
    json_response(['success' => false, 'message' => 'Token invalido.'], 403);
}

$result = update_pix_event_status(request_data());
json_response($result, $result['success'] ? 200 : 422);
