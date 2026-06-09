<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$gateway = (string) request_value('gateway', '');
$allowed = gateway_options();

if (!array_key_exists($gateway, $allowed)) {
    json_response(['success' => false, 'message' => 'Gateway invalido.'], 422);
}

set_setting('selected_gateway', $gateway);
log_action('change_gateway', ['gateway' => $gateway]);

json_response([
    'success' => true,
    'gateway' => $gateway,
    'message' => 'Gateway alterado para ' . $allowed[$gateway] . '.',
]);
