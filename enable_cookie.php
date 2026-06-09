<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$enabled = (int) request_value('id', 0) === 1 ? '1' : '0';
set_setting('cookie_enabled', $enabled);
log_action('cookie_toggle', ['enabled' => $enabled === '1']);

json_response([
    'success' => true,
    'cookie_enabled' => $enabled === '1',
    'message' => $enabled === '1' ? 'Cookie página ativado.' : 'Cookie página desativado.',
]);
