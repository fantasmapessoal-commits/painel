<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$payload = request_data();
$isParadiseWebhook = (($payload['webhook_type'] ?? '') === 'transaction' && isset($payload['transaction_id'], $payload['status']))
    || (isset($payload['transaction_id'], $payload['external_id'], $payload['status'], $payload['payment_method'])
        && strtolower((string) $payload['payment_method']) === 'pix');

if ($isParadiseWebhook) {
    $result = handle_paradise_ipn($payload);
    json_response($result, $result['success'] ? 200 : 422);
}

$providedToken = $_SERVER['HTTP_X_PANEL_TOKEN'] ?? (string) request_value('token', '');
$secret = get_setting('collector_secret', '');

if ($secret === '' || !hash_equals($secret, $providedToken)) {
    json_response(['success' => false, 'message' => 'Token invalido.'], 403);
}

$value = request_value('value_cents', null);
$valueCents = $value === null ? money_to_cents(request_value('valor', request_value('value', request_value('amount', 0)))) : (int) $value;

if ($valueCents <= 0) {
    json_response(['success' => false, 'message' => 'Valor Pix invalido.'], 422);
}

$ip = trim((string) request_value('ip', current_ip()));
if (!valid_ip($ip)) {
    $ip = current_ip();
}

$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$device = trim((string) request_value('dispositivo', request_value('device', detect_device($ua))));
$browser = trim((string) request_value('navegador', request_value('browser', detect_browser($ua))));
$pixKey = trim((string) request_value('chave', request_value('pix_key', get_setting('gateway_key', ''))));
$document = trim((string) request_value('doc', request_value('document', '')));
$gateway = trim((string) request_value('gateway', get_setting('selected_gateway', 'chavePix')));
$status = trim((string) request_value('status', 'generated'));

$stmt = db()->prepare("
    INSERT INTO pix_events (
        occurred_at, value_cents, ip, device, browser, pix_key, document, gateway, status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->execute([
    now(),
    $valueCents,
    $ip,
    substr($device, 0, 80),
    substr($browser, 0, 80),
    substr($pixKey, 0, 255),
    substr($document, 0, 120),
    substr($gateway, 0, 80),
    substr($status, 0, 40),
]);

json_response([
    'success' => true,
    'message' => 'Pix registrado.',
    'id' => (int) db()->lastInsertId(),
]);
