<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$domain = normalize_domain((string) request_value('domain', ''));

if ($domain === null) {
    json_response(['success' => false, 'message' => 'Domínio inválido. Use apenas o host, exemplo.com.'], 422);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id FROM domains WHERE domain = ? LIMIT 1');
$stmt->execute([$domain]);
$existingId = $stmt->fetchColumn();

if ($existingId === false) {
    $stmt = $pdo->prepare('INSERT INTO domains (domain, token, service_path, is_active, created_at) VALUES (?, ?, ?, 1, ?)');
    $stmt->execute([$domain, bin2hex(random_bytes(16)), '/', now()]);
    log_action('add_domain', ['domain' => $domain]);
}

$nameservers = [];
if (function_exists('dns_get_record')) {
    $records = @dns_get_record($domain, DNS_NS);
    if (is_array($records)) {
        foreach ($records as $record) {
            if (!empty($record['target'])) {
                $nameservers[] = rtrim((string) $record['target'], '.');
            }
        }
    }
}

json_response([
    'success' => true,
    'message' => $existingId === false ? 'Domínio cadastrado.' : 'Domínio já estava cadastrado.',
    'nameservers' => array_values(array_unique($nameservers)),
    'domains' => fetch_domains(),
]);
