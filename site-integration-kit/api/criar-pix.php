<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$config = require __DIR__ . '/config.php';

function json_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function only_digits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function clean_key(string $value, string $fallback): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9_-]+/', '-', $value) ?? '';
    $value = trim($value, '-_');

    return $value !== '' ? $value : $fallback;
}

function money_to_cents($value): int
{
    if (is_int($value)) {
        return max(0, $value);
    }

    if (is_float($value)) {
        return max(0, (int) round($value * 100));
    }

    $value = trim((string) $value);
    if ($value === '') {
        return 0;
    }

    if (preg_match('/^\d+$/', $value)) {
        return max(0, (int) $value);
    }

    $normalized = str_replace(['R$', ' '], '', $value);
    $normalized = str_replace('.', '', $normalized);
    $normalized = str_replace(',', '.', $normalized);

    return max(0, (int) round(((float) $normalized) * 100));
}

function request_amount_cents(array $input, array $config): int
{
    foreach (['value_cents', 'amount_cents'] as $key) {
        if (isset($input[$key])) {
            return max(0, (int) $input[$key]);
        }
    }

    foreach (['amount', 'value', 'valor'] as $key) {
        if (isset($input[$key])) {
            return money_to_cents($input[$key]);
        }
    }

    return max(0, (int) ($config['amount_cents'] ?? 0));
}

function customer_from_request(array $input, array $config): array
{
    $defaults = is_array($config['customer'] ?? null) ? $config['customer'] : [];
    $customer = is_array($input['customer'] ?? null) ? $input['customer'] : [];

    return [
        'name' => trim((string) ($customer['name'] ?? $input['name'] ?? $defaults['name'] ?? '')),
        'email' => trim((string) ($customer['email'] ?? $input['email'] ?? $defaults['email'] ?? '')),
        'phone' => only_digits((string) ($customer['phone'] ?? $input['phone'] ?? $defaults['phone'] ?? '')),
        'document' => only_digits((string) ($customer['document'] ?? $input['document'] ?? $input['doc'] ?? $defaults['document'] ?? '')),
    ];
}

function detect_device(string $ua): string
{
    $ua = strtolower($ua);

    if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false) {
        return 'iPhone';
    }

    if (strpos($ua, 'android') !== false) {
        return 'Android';
    }

    if (strpos($ua, 'mobile') !== false) {
        return 'Mobile';
    }

    return 'Desktop';
}

function detect_browser(string $ua): string
{
    $ua = strtolower($ua);

    if (strpos($ua, 'edg/') !== false) {
        return 'Edge';
    }

    if (strpos($ua, 'firefox/') !== false) {
        return 'Firefox';
    }

    if (strpos($ua, 'chrome/') !== false && strpos($ua, 'edg/') === false) {
        return 'Chrome';
    }

    if (strpos($ua, 'safari/') !== false && strpos($ua, 'chrome/') === false) {
        return 'Safari';
    }

    return 'Outro';
}

function qr_code_url_from_pix_code(string $pixCode): string
{
    $pixCode = trim($pixCode);

    if ($pixCode === '') {
        return '';
    }

    return 'https://api.qrserver.com/v1/create-qr-code/?size=260x260&margin=8&data=' . rawurlencode($pixCode);
}

function http_json(string $url, array $headers, array $payload): array
{
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headerLines = array_merge(['Content-Type: application/json'], $headers);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
        ]);

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Falha ao conectar no painel: ' . $error);
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'content' => $body,
                'timeout' => 30,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $context);
        $status = 0;

        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) {
                    $status = (int) $match[1];
                    break;
                }
            }
        }

        if ($raw === false) {
            throw new RuntimeException('Falha ao conectar no painel.');
        }
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {
        throw new RuntimeException('O painel retornou uma resposta inválida.');
    }

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException((string) ($decoded['message'] ?? $decoded['error'] ?? 'O painel recusou a criação do Pix.'));
    }

    return $decoded;
}

function build_reference(array $config, array $input): string
{
    $siteKey = clean_key((string) ($config['site_key'] ?? 'site'), 'site');
    $code = clean_key((string) ($input['code'] ?? $input['product_id'] ?? $input['item'] ?? 'pix'), 'pix');

    if (!empty($input['reference'])) {
        return substr(clean_key((string) $input['reference'], $siteKey . '-' . $code), 0, 80);
    }

    return strtoupper($siteKey) . '-' . strtoupper($code) . '-' . date('YmdHis') . '-' . random_int(1000, 9999);
}

function create_panel_payment(array $config, array $input): array
{
    $panel = is_array($config['panel'] ?? null) ? $config['panel'] : [];
    $baseUrl = rtrim((string) ($panel['base_url'] ?? ''), '/');
    $serverToken = trim((string) ($panel['server_token'] ?? ''));

    if ($baseUrl === '') {
        throw new RuntimeException('Configure PANEL_BASE_URL em api/config.php.');
    }

    if ($serverToken === '' || stripos($serverToken, 'COLE_AQUI') === 0) {
        throw new RuntimeException('Configure o Token servidor do painel em api/config.php.');
    }

    $amountCents = request_amount_cents($input, $config);
    if ($amountCents <= 0) {
        throw new RuntimeException('Valor Pix inválido.');
    }

    $customer = customer_from_request($input, $config);
    if ($customer['name'] === '' || $customer['email'] === '' || $customer['document'] === '' || $customer['phone'] === '') {
        throw new RuntimeException('Informe nome, email, documento e telefone do cliente.');
    }

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $reference = build_reference($config, $input);
    $siteKey = clean_key((string) ($config['site_key'] ?? 'site'), 'site');

    $payload = [
        'value_cents' => $amountCents,
        'amount' => number_format($amountCents / 100, 2, '.', ''),
        'description' => substr(trim((string) ($input['description'] ?? $config['description'] ?? 'Pagamento do site')), 0, 120),
        'reference' => $reference,
        'customer' => $customer,
        'document' => $customer['document'],
        'site_domain' => (string) ($input['site_domain'] ?? $_SERVER['HTTP_HOST'] ?? ''),
        'page' => (string) ($input['page'] ?? $_SERVER['HTTP_REFERER'] ?? ''),
        'referrer' => (string) ($_SERVER['HTTP_REFERER'] ?? ''),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'device' => detect_device($ua),
        'browser' => detect_browser($ua),
        'tracking' => [
            'src' => $siteKey,
            'sck' => (string) ($input['code'] ?? $input['product_id'] ?? ''),
            'utm_source' => (string) ($input['utm_source'] ?? ''),
            'utm_medium' => (string) ($input['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($input['utm_campaign'] ?? ''),
            'utm_content' => (string) ($input['utm_content'] ?? ''),
            'utm_term' => (string) ($input['utm_term'] ?? ''),
        ],
    ];

    $response = http_json($baseUrl . '/create-payment.php', ['X-Panel-Token: ' . $serverToken], $payload);

    if (empty($response['success'])) {
        throw new RuntimeException((string) ($response['message'] ?? 'O painel recusou a criação do Pix.'));
    }

    $pixCode = (string) ($response['qr_code'] ?? $response['pix_key'] ?? $response['pix_code'] ?? '');
    if ($pixCode === '') {
        throw new RuntimeException('O painel não retornou o código Pix.');
    }

    $qrCodeUrl = (string) ($response['qr_code_url'] ?? '');

    return [
        'success' => true,
        'gateway' => (string) ($response['gateway'] ?? 'painel'),
        'panel_payment_id' => (int) ($response['panel_payment_id'] ?? $response['id'] ?? 0),
        'panel_pix_id' => (int) ($response['panel_payment_id'] ?? $response['id'] ?? 0),
        'transaction_id' => (string) ($response['transaction_id'] ?? $response['id'] ?? $reference),
        'reference' => (string) ($response['identifier'] ?? $reference),
        'panel_reference' => (string) ($response['identifier'] ?? $reference),
        'pix_code' => $pixCode,
        'qr_code_base64' => (string) ($response['qr_code_base64'] ?? ''),
        'qr_code_url' => $qrCodeUrl !== '' ? $qrCodeUrl : qr_code_url_from_pix_code($pixCode),
        'expires_at' => (string) ($response['expires_at'] ?? ''),
        'amount_cents' => $amountCents,
        'amount' => $amountCents,
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(405, [
        'success' => false,
        'message' => 'Método não permitido.',
    ]);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    json_response(400, [
        'success' => false,
        'message' => 'JSON inválido.',
    ]);
}

try {
    json_response(200, create_panel_payment($config, $input));
} catch (Throwable $error) {
    json_response(500, [
        'success' => false,
        'message' => $error->getMessage(),
    ]);
}
