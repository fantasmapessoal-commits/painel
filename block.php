<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$ip = trim((string) request_value('ip', ''));

if (!valid_ip($ip)) {
    json_response(['success' => false, 'message' => 'IP inválido.'], 422);
}

$stmt = db()->prepare('REPLACE INTO blocked_ips (ip, reason, created_at) VALUES (?, ?, ?)');
$stmt->execute([$ip, 'Bloqueado pelo painel', now()]);
log_action('block_ip', ['ip' => $ip]);

json_response([
    'success' => true,
    'message' => 'IP ' . $ip . ' bloqueado.',
]);
