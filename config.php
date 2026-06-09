<?php
declare(strict_types=1);

const APP_NAME = 'Telas 2026';
const APP_TIMEZONE = 'America/Sao_Paulo';

date_default_timezone_set(APP_TIMEZONE);

define('APP_ROOT', __DIR__);
define('DATA_DIR', APP_ROOT . '/data');
define('DB_PATH', DATA_DIR . '/painel.sqlite');
define('DEFAULT_ADMIN_USER', getenv('PANEL_ADMIN_USER') ?: 'admin');
define('DEFAULT_ADMIN_PASSWORD', getenv('PANEL_ADMIN_PASSWORD') ?: 'admin123');

$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

if (session_status() === PHP_SESSION_NONE) {
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $secureCookie, true);
    }
    session_start();
}
