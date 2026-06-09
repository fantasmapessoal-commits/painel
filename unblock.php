<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$count = (int) db()->query('SELECT COUNT(*) FROM blocked_ips')->fetchColumn();
db()->exec('DELETE FROM blocked_ips');
log_action('unblock_all_ips', ['count' => $count]);

json_response([
    'success' => true,
    'message' => $count . ' IP(s) desbloqueado(s).',
]);
