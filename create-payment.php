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

try {
    $result = create_payment(request_data());
    json_response($result, $result['success'] ? 200 : 422);
} catch (InvalidArgumentException $error) {
    json_response([
        'success' => false,
        'message' => $error->getMessage(),
    ], 422);
} catch (Throwable $error) {
    json_response([
        'success' => false,
        'message' => $error->getMessage(),
    ], 500);
}
