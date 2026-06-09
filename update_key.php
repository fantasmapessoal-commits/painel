<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$key = trim((string) request_value('key', ''));
$gateway = get_setting('selected_gateway', 'chavePix');
$definition = gateway_definition($gateway);

if ($key === '' || strlen($key) > 1000) {
    json_response(['success' => false, 'message' => 'Informe uma chave valida.'], 422);
}

if (($definition['mode'] ?? 'manual') === 'api') {
    $credentials = parse_gateway_credentials($key);

    if ($gateway === 'ParadisePag') {
        $credentialValue = $credentials['secret_key'] ?: ($credentials['public_key'] !== '' ? $credentials['public_key'] : $key);
        set_setting('gateway_key', $credentialValue);
        set_setting('gateway_secret', $credentialValue);

        $environment = normalize_gateway_environment($credentials['environment']);
        if ($environment !== null) {
            set_setting('paradise_environment', $environment);
        }

        log_action('update_gateway_key', ['gateway' => $gateway, 'mode' => 'api']);

        json_response([
            'success' => true,
            'masked_key' => mask_key($credentialValue),
            'message' => 'Credencial ParadisePag atualizada.',
        ]);
    }

    if ($credentials['public_key'] === '') {
        json_response(['success' => false, 'message' => 'Informe a chave do gateway.'], 422);
    }

    set_setting('gateway_key', $credentials['public_key']);

    if ($credentials['secret_key'] !== null && $credentials['secret_key'] !== '') {
        set_setting('gateway_secret', $credentials['secret_key']);
    }

    $environment = normalize_gateway_environment($credentials['environment']);
    if ($gateway === 'ParadisePag' && $environment !== null) {
        set_setting('paradise_environment', $environment);
    }

    log_action('update_gateway_key', ['gateway' => $gateway, 'mode' => 'api']);

    json_response([
        'success' => true,
        'masked_key' => mask_key($credentials['public_key']),
        'message' => 'Credenciais Gateway atualizadas.',
    ]);
}

set_setting('gateway_key', $key);
log_action('update_gateway_key', ['gateway' => $gateway, 'mode' => 'manual']);

json_response([
    'success' => true,
    'masked_key' => mask_key($key),
    'message' => 'Chave Gateway / Pix atualizada.',
]);
