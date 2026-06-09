<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$page = substr(trim((string) request_value('page', '')), 0, 500);
$pageLabel = substr(trim((string) request_value('page_label', '')), 0, 500);
$source = substr(trim((string) request_value('source', '')), 0, 500);
$action = substr(trim((string) request_value('action', 'Visita')), 0, 80);
$visitorKey = substr(preg_replace('/[^a-zA-Z0-9._:-]/', '', trim((string) request_value('visitor_key', ''))) ?? '', 0, 120);
$signals = request_value('signals', []);
if (!is_array($signals)) {
    $signals = [];
}
$pageHost = strtolower((string) parse_url($page, PHP_URL_HOST));
$token = trim((string) request_value('token', ''));
$domain = null;

if ($token !== '') {
    $stmt = db()->prepare('SELECT id, domain FROM domains WHERE token = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$token]);
    $domain = $stmt->fetch();

    if (!$domain) {
        json_response(['success' => false, 'message' => 'Token invalido.'], 404);
    }
} else {
    if ($pageHost === '') {
        json_response(['success' => false, 'message' => 'Dominio da pagina nao identificado.'], 422);
    }

    $originHost = strtolower((string) parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST));
    if ($originHost !== '' && $originHost !== $pageHost) {
        json_response(['success' => false, 'message' => 'Origem nao autorizada para este dominio.'], 403);
    }

    $stmt = db()->query('SELECT id, domain FROM domains WHERE is_active = 1 ORDER BY LENGTH(domain) DESC');
    foreach ($stmt->fetchAll() as $row) {
        $candidate = strtolower((string) $row['domain']);
        if ($pageHost === $candidate || text_ends_with($pageHost, '.' . $candidate)) {
            $domain = $row;
            break;
        }
    }

    if (!$domain) {
        json_response(['success' => false, 'message' => 'Dominio nao cadastrado no painel.'], 404);
    }
}

$domainHost = strtolower((string) $domain['domain']);

if ($pageHost !== '' && $pageHost !== $domainHost && !text_ends_with($pageHost, '.' . $domainHost)) {
    json_response(['success' => false, 'message' => 'Origem nao autorizada para este dominio.'], 403);
}

$ip = current_ip();
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$blocked = false;

if (valid_ip($ip)) {
    $stmt = db()->prepare('SELECT COUNT(*) FROM blocked_ips WHERE ip = ?');
    $stmt->execute([$ip]);
    $blocked = (int) $stmt->fetchColumn() > 0;
}

$reverse = '';
$publicIp = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
if ($publicIp && function_exists('gethostbyaddr')) {
    $host = @gethostbyaddr($ip);
    if (is_string($host) && $host !== $ip) {
        $reverse = substr($host, 0, 255);
    }
}

$classification = classify_visit($ua, $reverse, $signals);
$device = $classification['device'];
$browser = $classification['browser'];
$country = $classification['country'];
$timezone = $classification['timezone'];
$language = $classification['language'];

if ($visitorKey === '') {
    $visitorKey = 'srv-' . substr(hash('sha256', implode('|', [
        (string) $domain['id'],
        $ip,
        substr($ua, 0, 220),
        date('YmdH'),
    ])), 0, 40);
}

$displayPage = $pageLabel !== '' ? $pageLabel : $page;
$now = now();
$created = true;

if ($visitorKey !== '') {
    $stmt = db()->prepare('SELECT id FROM visits WHERE domain_id = ? AND visitor_key = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([(int) $domain['id'], $visitorKey]);
    $visitId = $stmt->fetchColumn();

    if ($visitId !== false) {
        $stmt = db()->prepare("
            UPDATE visits
            SET
                last_seen_at = ?,
                ip = ?,
                device = ?,
                browser = ?,
                reverse_dns = ?,
                action = ?,
                page = ?,
                state = ?,
                country = ?,
                city = ?,
                user_agent = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $now,
            $ip,
            $device,
            $browser,
            $reverse,
            $blocked ? 'Bloqueado' : ($action ?: 'Visita'),
            $displayPage,
            $timezone,
            $country,
            $language,
            substr($ua, 0, 500),
            (int) $visitId,
        ]);

        $created = false;
    }
}

if ($created) {
    $stmt = db()->prepare("
    INSERT INTO visits (
        domain_id, visitor_key, occurred_at, last_seen_at, ip, device, browser, reverse_dns,
        action, page, source, city, state, country, user_agent
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        (int) $domain['id'],
        $visitorKey ?: null,
        $now,
        $now,
        $ip,
        $device,
        $browser,
        $reverse,
        $blocked ? 'Bloqueado' : ($action ?: 'Visita'),
        $displayPage,
        $source ?: 'Direto',
        $language,
        $timezone,
        $country,
        substr($ua, 0, 500),
    ]);
}

json_response([
    'success' => true,
    'blocked' => $blocked,
    'created' => $created,
]);
