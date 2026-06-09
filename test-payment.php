<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$amount = request_value('amount', request_value('valor', ''));
$amountCents = money_to_cents($amount);

if ($amountCents <= 0) {
    json_response(['success' => false, 'message' => 'Informe um valor valido para o teste.'], 422);
}

$gateway = get_setting('selected_gateway', 'chavePix');
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$reference = 'TEST-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));

$result = create_payment([
    'value_cents' => $amountCents,
    'amount' => number_format($amountCents / 100, 2, '.', ''),
    'description' => 'Pagamento teste painel',
    'reference' => $reference,
    'customer' => [
        'name' => 'Cliente Teste',
        'email' => 'cliente.teste@example.com',
        'document' => '05531510101',
        'phone' => '11999999999',
    ],
    'tracking' => [
        'src' => 'painel',
        'sck' => 'teste_pagamento',
    ],
    'ip' => current_ip(),
    'device' => detect_device($ua),
    'browser' => detect_browser($ua),
]);

if (!$result['success']) {
    json_response($result, 422);
}

log_action('test_payment', [
    'gateway' => $gateway,
    'amount_cents' => $amountCents,
    'reference' => $result['identifier'] ?? $reference,
    'transaction_id' => $result['transaction_id'] ?? '',
]);

json_response([
    'success' => true,
    'message' => $gateway === 'chavePix' ? 'Pix manual de teste registrado.' : 'Cobrança de teste criada na gateway.',
    'gateway' => $gateway,
    'amount_cents' => $amountCents,
    'amount_formatted' => format_brl($amountCents),
    'id' => $result['id'] ?? null,
    'identifier' => $result['identifier'] ?? $reference,
    'transaction_id' => $result['transaction_id'] ?? '',
    'qr_code' => $result['qr_code'] ?? '',
    'qr_code_base64' => $result['qr_code_base64'] ?? '',
    'pix_key' => $result['pix_key'] ?? '',
    'expires_at' => $result['expires_at'] ?? '',
]);
