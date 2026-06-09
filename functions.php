<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function current_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        $_SERVER['HTTP_TRUE_CLIENT_IP'] ?? '',
        $_SERVER['HTTP_X_REAL_IP'] ?? '',
    ];

    $forwardedFor = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($forwardedFor !== '') {
        foreach (explode(',', $forwardedFor) as $ip) {
            $candidates[] = trim($ip);
        }
    }

    $candidates[] = $_SERVER['REMOTE_ADDR'] ?? '';

    foreach ($candidates as $ip) {
        $ip = trim((string) $ip);
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }

    return '0.0.0.0';
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function require_login(bool $json = false): void
{
    if (is_logged_in()) {
        return;
    }

    if ($json) {
        json_response(['success' => false, 'message' => 'Sessao expirada. Faca login novamente.'], 401);
    }

    header('Location: index.php');
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function request_data(): array
{
    static $data = null;

    if (is_array($data)) {
        return $data;
    }

    $raw = file_get_contents('php://input');
    $json = [];

    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }

    $data = array_merge($_GET, $_POST, $json);
    return $data;
}

function request_value(string $key, $default = null)
{
    $data = request_data();
    return $data[$key] ?? $default;
}

function require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (string) request_value('_csrf', '');

    if (!$token || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        json_response(['success' => false, 'message' => 'Token de seguranca invalido.'], 419);
    }
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function get_setting(string $key, string $default = ''): string
{
    $stmt = db()->prepare('SELECT value FROM settings WHERE key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();

    return $value === false ? $default : (string) $value;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('REPLACE INTO settings (key, value) VALUES (?, ?)');
    $stmt->execute([$key, $value]);
}

function mask_key(string $key): string
{
    $key = trim($key);
    $length = strlen($key);

    if ($length <= 8) {
        return str_repeat('*', max(4, $length));
    }

    return substr($key, 0, 5) . str_repeat('*', max(4, $length - 9)) . substr($key, -4);
}

function normalize_domain(string $domain): ?string
{
    $domain = trim(strtolower($domain));
    $domain = preg_replace('/^https?:\/\//i', '', $domain) ?? $domain;
    $domain = preg_replace('/[\/?#].*$/', '', $domain) ?? $domain;
    $domain = trim($domain, ". \t\n\r\0\x0B");

    if ($domain === '' || strlen($domain) > 253 || preg_match('/[^a-z0-9.-]/', $domain)) {
        return null;
    }

    if (!filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
        return null;
    }

    return $domain;
}

function valid_ip(string $ip): bool
{
    return filter_var($ip, FILTER_VALIDATE_IP) !== false;
}

function money_to_cents($value): int
{
    $value = trim((string) $value);
    $value = str_replace(['R$', ' '], '', $value);

    if (text_contains($value, ',')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }

    return max(0, (int) round(((float) $value) * 100));
}

function format_brl(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function detect_device(string $ua): string
{
    $uaLower = strtolower($ua);

    if (is_known_bot_user_agent($ua)) {
        return 'Bot';
    }

    if (text_contains($uaLower, 'iphone') || text_contains($uaLower, 'ipad')) {
        return 'iPhone';
    }

    if (text_contains($uaLower, 'android')) {
        return 'Android';
    }

    if (text_contains($uaLower, 'mobile')) {
        return 'Mobile';
    }

    return 'Desktop';
}

function detect_browser(string $ua): string
{
    $uaLower = strtolower($ua);

    $botName = bot_name_from_user_agent($ua);
    if ($botName !== null) {
        return $botName;
    }

    if (text_contains($uaLower, 'edg/')) {
        return 'Edge';
    }

    if (text_contains($uaLower, 'firefox/')) {
        return 'Firefox';
    }

    if (text_contains($uaLower, 'chrome/') && !text_contains($uaLower, 'edg/')) {
        return 'Chrome';
    }

    if (text_contains($uaLower, 'safari/') && !text_contains($uaLower, 'chrome/')) {
        return 'Safari';
    }

    return 'Outro';
}

function is_known_bot_user_agent(string $ua): bool
{
    return bot_name_from_user_agent($ua) !== null;
}

function bot_name_from_user_agent(string $ua): ?string
{
    $uaLower = strtolower(trim($ua));

    if ($uaLower === '') {
        return 'Bot';
    }

    $knownBots = [
        'adsbot-google' => 'Google AdsBot',
        'googlebot' => 'Googlebot',
        'mediapartners-google' => 'Googlebot',
        'bingbot' => 'Bingbot',
        'duckduckbot' => 'DuckDuckBot',
        'baiduspider' => 'Baidu Spider',
        'yandexbot' => 'YandexBot',
        'yandex' => 'YandexBot',
        'facebookexternalhit' => 'Facebook Bot',
        'facebot' => 'Facebook Bot',
        'twitterbot' => 'Twitter Bot',
        'linkedinbot' => 'LinkedIn Bot',
        'telegrambot' => 'Telegram Bot',
        'whatsapp' => 'WhatsApp Bot',
        'applebot' => 'Applebot',
        'petalbot' => 'PetalBot',
        'semrushbot' => 'SemrushBot',
        'ahrefsbot' => 'AhrefsBot',
        'mj12bot' => 'MJ12Bot',
        'dotbot' => 'DotBot',
        'bytespider' => 'ByteSpider',
        'gptbot' => 'GPTBot',
        'chatgpt-user' => 'ChatGPT Bot',
        'claude' => 'Claude Bot',
        'anthropic' => 'Claude Bot',
        'amazonbot' => 'AmazonBot',
    ];

    foreach ($knownBots as $needle => $name) {
        if (text_contains($uaLower, $needle)) {
            return $name;
        }
    }

    if (preg_match('/\b(bot|crawler|spider|crawl|slurp|headlesschrome|phantomjs|selenium|puppeteer|playwright|curl|wget|python-requests|httpclient|node-fetch|okhttp)\b/i', $ua) === 1) {
        return 'Bot';
    }

    return null;
}

function visit_signals_value(array $signals, string $key): string
{
    $value = $signals[$key] ?? '';

    if (is_array($value)) {
        return implode(',', array_map('strval', $value));
    }

    return trim((string) $value);
}

function is_brazil_timezone(string $timezone): bool
{
    static $timezones = [
        'America/Sao_Paulo',
        'America/Bahia',
        'America/Fortaleza',
        'America/Recife',
        'America/Belem',
        'America/Maceio',
        'America/Cuiaba',
        'America/Manaus',
        'America/Boa_Vista',
        'America/Porto_Velho',
        'America/Rio_Branco',
        'America/Eirunepe',
        'America/Noronha',
        'America/Santarem',
        'America/Araguaina',
        'America/Campo_Grande',
    ];

    return in_array($timezone, $timezones, true);
}

function classify_visit(string $ua, string $reverse = '', array $signals = []): array
{
    $timezone = substr(visit_signals_value($signals, 'timezone'), 0, 80);
    $language = substr(visit_signals_value($signals, 'language'), 0, 40);
    $languages = strtolower(visit_signals_value($signals, 'languages'));
    $platform = strtolower(visit_signals_value($signals, 'platform') . ' ' . visit_signals_value($signals, 'user_agent_data_platform'));
    $uaLower = strtolower($ua);
    $reverseLower = strtolower($reverse);
    $isBrazilLanguage = stripos($language, 'pt-BR') === 0 || text_contains($languages, 'pt-br');
    $hasBrazilTimezone = $timezone !== '' && is_brazil_timezone($timezone);
    $hasForeignTimezone = $timezone !== '' && !$hasBrazilTimezone;
    $botName = bot_name_from_user_agent($ua);
    $score = 0;

    if ($botName !== null) {
        $score += 90;
    }

    if ($reverseLower !== '' && preg_match('/(googlebot|googleusercontent|crawl|spider|bot|search\.msn|yandex|baidu|facebook|applebot)/i', $reverseLower) === 1) {
        $score += 70;
        $botName ??= 'Bot';
    }

    if (!empty($signals['webdriver'])) {
        $score += 90;
        $botName ??= 'Bot';
    }

    if (text_contains($uaLower, 'headless') || text_contains($platform, 'headless')) {
        $score += 90;
        $botName ??= 'Bot';
    }

    if ($hasForeignTimezone) {
        $score += 65;
    }

    if ($language === '' && $timezone === '') {
        $score += 20;
    }

    $screenWidth = (int) ($signals['screen_width'] ?? 0);
    $screenHeight = (int) ($signals['screen_height'] ?? 0);
    if (($screenWidth > 0 && $screenWidth < 240) || ($screenHeight > 0 && $screenHeight < 240)) {
        $score += 35;
    }

    $isBot = $score >= 60;
    $outsideBrazil = $hasForeignTimezone;
    $device = ($isBot || $outsideBrazil) ? 'Bot' : detect_device($ua);
    $country = $isBot ? ($outsideBrazil ? 'Bot / Exterior' : 'Bot') : ($outsideBrazil ? 'Exterior' : ($hasBrazilTimezone || $isBrazilLanguage ? 'Brasil' : 'Indisponível'));
    $browser = $botName ?? detect_browser($ua);

    return [
        'device' => $device,
        'browser' => $browser,
        'country' => $country,
        'timezone' => $timezone,
        'language' => $language !== '' ? $language : substr($languages, 0, 40),
        'is_bot' => $isBot || $outsideBrazil,
    ];
}

function base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim($dir, '/');

    return $scheme . '://' . $host . (($dir === '' || $dir === '.') ? '' : $dir);
}

function log_action(string $action, array $details = []): void
{
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, details, ip, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $_SESSION['user_id'] ?? null,
        $action,
        json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        current_ip(),
        now(),
    ]);
}

function fetch_domains(): array
{
    $stmt = db()->query('SELECT id, domain, token, service_path, is_active, created_at FROM domains ORDER BY id DESC');
    return $stmt->fetchAll();
}

function normalize_domain_candidate(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    if (preg_match('/^https?:\/\//i', $value)) {
        $host = parse_url($value, PHP_URL_HOST);
        $value = is_string($host) ? $host : '';
    } else {
        $value = preg_replace('/[\/?#].*$/', '', $value) ?? $value;
    }

    $value = preg_replace('/:\d+$/', '', $value) ?? $value;
    return normalize_domain($value);
}

function find_domain_by_host(string $host): ?array
{
    $host = normalize_domain_candidate($host);
    if ($host === null) {
        return null;
    }

    $stmt = db()->query('SELECT id, domain FROM domains WHERE is_active = 1 ORDER BY LENGTH(domain) DESC');
    foreach ($stmt->fetchAll() as $domain) {
        $candidate = strtolower((string) $domain['domain']);
        if ($host === $candidate || text_ends_with($host, '.' . $candidate)) {
            return $domain;
        }
    }

    return null;
}

function domain_id_from_request($value = null): ?int
{
    $id = (int) ($value ?? request_value('domain_id', 0));
    if ($id <= 0) {
        return null;
    }

    $stmt = db()->prepare('SELECT id FROM domains WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$id]);
    $found = $stmt->fetchColumn();

    return $found === false ? null : (int) $found;
}

function resolve_payment_domain_id(array $input): ?int
{
    $domainId = domain_id_from_request($input['domain_id'] ?? null);
    if ($domainId !== null) {
        return $domainId;
    }

    foreach (['domain', 'site_domain', 'host', 'hostname'] as $key) {
        if (!empty($input[$key])) {
            $domain = find_domain_by_host((string) $input[$key]);
            if ($domain !== null) {
                return (int) $domain['id'];
            }
        }
    }

    foreach (['page', 'url', 'source', 'referer', 'referrer'] as $key) {
        if (!empty($input[$key])) {
            $domain = find_domain_by_host((string) $input[$key]);
            if ($domain !== null) {
                return (int) $domain['id'];
            }
        }
    }

    foreach (['HTTP_ORIGIN', 'HTTP_REFERER', 'HTTP_HOST'] as $key) {
        if (!empty($_SERVER[$key])) {
            $domain = find_domain_by_host((string) $_SERVER[$key]);
            if ($domain !== null) {
                return (int) $domain['id'];
            }
        }
    }

    return null;
}

function dashboard_payload(?int $domainId = null): array
{
    $pdo = db();
    $onlineSince = date('Y-m-d H:i:s', time() - 120);
    $domainId = domain_id_from_request($domainId);
    $botSql = "LOWER(COALESCE(device, '')) = 'bot'";

    if ($domainId !== null) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE domain_id = ?');
        $stmt->execute([$domainId]);
        $totalVisits = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE domain_id = ? AND $botSql");
        $stmt->execute([$domainId]);
        $totalBots = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM pix_events WHERE domain_id = ?');
        $stmt->execute([$domainId]);
        $totalInfos = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(value_cents), 0) FROM pix_events WHERE domain_id = ?');
        $stmt->execute([$domainId]);
        $totalCents = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(visitor_key, ''), ip)) FROM visits WHERE last_seen_at >= ? AND domain_id = ?");
        $stmt->execute([$onlineSince, $domainId]);
    } else {
        $totalVisits = (int) $pdo->query('SELECT COUNT(*) FROM visits')->fetchColumn();
        $totalBots = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE $botSql")->fetchColumn();
        $totalInfos = (int) $pdo->query('SELECT COUNT(*) FROM pix_events')->fetchColumn();
        $totalCents = (int) $pdo->query('SELECT COALESCE(SUM(value_cents), 0) FROM pix_events')->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(visitor_key, ''), ip)) FROM visits WHERE last_seen_at >= ?");
        $stmt->execute([$onlineSince]);
    }
    $online = (int) $stmt->fetchColumn();

    return [
        'selected_domain_id' => $domainId,
        'total_visitas' => $totalVisits,
        'total_bots' => $totalBots,
        'usuarios_online' => $online,
        'total_valor_formatado' => format_brl($totalCents),
        'total_valor_centavos' => $totalCents,
        'total_infos' => $totalInfos,
        'conversions' => conversion_metrics($totalVisits, $totalInfos, $domainId, $totalBots),
        'visitas' => recent_visits($domainId),
        'infos' => recent_pix_events($domainId),
        'series' => dashboard_series($domainId),
    ];
}

function conversion_metrics(int $totalVisits, int $totalPix, ?int $domainId = null, int $totalBots = 0): array
{
    $paidStatuses = ['paid', 'pago', 'approved', 'aprovado', 'confirmed', 'confirmado', 'completed', 'complete', 'success', 'succeeded'];
    $placeholders = implode(',', array_fill(0, count($paidStatuses), '?'));
    $params = $paidStatuses;
    $domainSql = '';

    if ($domainId !== null) {
        $domainSql = ' AND domain_id = ?';
        $params[] = $domainId;
    }

    $stmt = db()->prepare("SELECT COUNT(*) FROM pix_events WHERE LOWER(status) IN ($placeholders)$domainSql");
    $stmt->execute($params);
    $paidPix = (int) $stmt->fetchColumn();

    $clickBase = max(0, $totalVisits);

    return [
        'gateway' => [
            'percent' => percent_value($paidPix, $totalPix),
            'paid' => $paidPix,
            'total' => $totalPix,
        ],
        'clicks_pix' => [
            'percent' => percent_value($totalPix, $clickBase),
            'clicks' => $clickBase,
            'pix' => $totalPix,
            'bots' => $totalBots,
        ],
    ];
}

function percent_value(int $part, int $total): float
{
    if ($total <= 0) {
        return 0.0;
    }

    return round(min(100, max(0, ($part / $total) * 100)), 1);
}

function recent_visits(?int $domainId = null): array
{
    $where = $domainId !== null ? 'WHERE v.domain_id = ?' : '';
    $stmt = db()->prepare("
        SELECT
            v.*,
            d.domain AS dns,
            CASE WHEN b.ip IS NULL THEN 0 ELSE 1 END AS blocked
        FROM visits v
        LEFT JOIN domains d ON d.id = v.domain_id
        LEFT JOIN blocked_ips b ON b.ip = v.ip
        $where
        ORDER BY datetime(v.last_seen_at) DESC, datetime(v.occurred_at) DESC
        LIMIT 100
    ");
    $stmt->execute($domainId !== null ? [$domainId] : []);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'horario' => $row['occurred_at'],
            'ip' => $row['ip'],
            'tipo_dispositivo' => $row['device'],
            'navegador' => $row['browser'],
            'reverso' => $row['reverse_dns'] ?: '',
            'updated' => $row['last_seen_at'],
            'action' => $row['action'],
            'page' => $row['page'] ?: '',
            'dns' => $row['dns'] ?: '',
            'proveniente' => $row['source'] ?: '',
            'cidade' => $row['city'] ?: '',
            'estado' => $row['state'] ?: '',
            'pais' => $row['country'] ?: '',
            'blocked' => (bool) $row['blocked'],
        ];
    }

    return $rows;
}

function recent_pix_events(?int $domainId = null): array
{
    $where = $domainId !== null ? 'WHERE p.domain_id = ?' : '';
    $stmt = db()->prepare("
        SELECT p.*, d.domain AS dns, CASE WHEN b.ip IS NULL THEN 0 ELSE 1 END AS blocked
        FROM pix_events p
        LEFT JOIN domains d ON d.id = p.domain_id
        LEFT JOIN blocked_ips b ON b.ip = p.ip
        $where
        ORDER BY datetime(p.occurred_at) DESC
        LIMIT 100
    ");
    $stmt->execute($domainId !== null ? [$domainId] : []);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'horario' => $row['occurred_at'],
            'valor' => number_format(((int) $row['value_cents']) / 100, 2, '.', ''),
            'ip' => $row['ip'] ?: '',
            'dispositivo' => $row['device'] ?: '',
            'navegador' => $row['browser'] ?: '',
            'chave' => $row['pix_key'] ?: '',
            'doc' => $row['document'] ?: '',
            'gateway' => $row['gateway'] ?: '',
            'status' => $row['status'] ?: '',
            'domain_id' => isset($row['domain_id']) ? (int) $row['domain_id'] : null,
            'dns' => $row['dns'] ?: '',
            'blocked' => (bool) $row['blocked'],
        ];
    }

    return $rows;
}

function dashboard_series(?int $domainId = null): array
{
    $pdo = db();
    $labels = [];
    $visits = [];
    $pix = [];
    $revenue = [];
    $online = [];

    for ($i = 3; $i >= 0; $i--) {
        $startTs = strtotime('-' . $i . ' hours');
        $startTs = strtotime(date('Y-m-d H:00:00', $startTs));
        $endTs = strtotime('+1 hour', $startTs);
        $start = date('Y-m-d H:i:s', $startTs);
        $end = date('Y-m-d H:i:s', $endTs);

        $labels[] = $i === 0 ? 'Agora' : '-' . $i;

        $domainSql = $domainId !== null ? ' AND domain_id = ?' : '';
        $params = $domainId !== null ? [$start, $end, $domainId] : [$start, $end];

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE occurred_at >= ? AND occurred_at < ?' . $domainSql);
        $stmt->execute($params);
        $visits[] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM pix_events WHERE occurred_at >= ? AND occurred_at < ?' . $domainSql);
        $stmt->execute($params);
        $pix[] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(value_cents), 0) FROM pix_events WHERE occurred_at >= ? AND occurred_at < ?' . $domainSql);
        $stmt->execute($params);
        $revenue[] = round(((int) $stmt->fetchColumn()) / 100, 2);

        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(visitor_key, ''), ip)) FROM visits WHERE last_seen_at >= ? AND last_seen_at < ?" . $domainSql);
        $stmt->execute($params);
        $online[] = (int) $stmt->fetchColumn();
    }

    return [
        'labels' => $labels,
        'visitas' => $visits,
        'pix' => $pix,
        'faturamento' => $revenue,
        'online' => $online,
    ];
}

function gateway_definitions(): array
{
    return [
        'chavePix' => [
            'label' => 'Chave Pix',
            'mode' => 'manual',
            'requires_api' => false,
        ],
        'PodPay' => [
            'label' => 'Podpay / Nuviapay',
            'mode' => 'api',
            'requires_api' => true,
        ],
        'Anubis' => [
            'label' => 'Anubis',
            'mode' => 'api',
            'requires_api' => true,
        ],
        'BlackCat' => [
            'label' => 'BlackCat',
            'mode' => 'api',
            'requires_api' => true,
        ],
        'ParadisePag' => [
            'label' => 'ParadisePag',
            'mode' => 'api',
            'requires_api' => true,
        ],
    ];
}

function gateway_options(): array
{
    $options = [];

    foreach (gateway_definitions() as $key => $definition) {
        $options[$key] = $definition['label'];
    }

    return $options;
}

function gateway_definition(string $gateway): ?array
{
    $definitions = gateway_definitions();
    return $definitions[$gateway] ?? null;
}

function gateway_label(string $gateway): string
{
    $definition = gateway_definition($gateway);
    return $definition['label'] ?? $gateway;
}

function gateway_key_configured(?string $key = null): bool
{
    $key = trim($key ?? get_setting('gateway_key', ''));
    return $key !== '' && $key !== 'configure-sua-chave-pix';
}

function gateway_test_result(?string $gateway = null): array
{
    $gateway = $gateway ?: get_setting('selected_gateway', 'chavePix');
    $definition = gateway_definition($gateway);

    if ($definition === null) {
        return [
            'success' => false,
            'code' => 'invalid_gateway',
            'gateway' => $gateway,
            'message' => 'Gateway invalido.',
        ];
    }

    $key = trim(get_setting('gateway_key', ''));
    $label = $definition['label'];

    if (!gateway_key_configured($key)) {
        return [
            'success' => false,
            'code' => 'missing_key',
            'gateway' => $gateway,
            'mode' => $definition['mode'],
            'message' => 'Configure a chave do gateway antes de testar ' . $label . '.',
        ];
    }

    if ($definition['mode'] === 'manual') {
        return [
            'success' => true,
            'code' => 'manual_key_ready',
            'gateway' => $gateway,
            'mode' => $definition['mode'],
            'message' => 'Chave Pix local configurada.',
        ];
    }

    if ($gateway === 'ParadisePag') {
        return paradise_test_api();
    }

    return [
        'success' => false,
        'code' => 'api_integration_pending',
        'gateway' => $gateway,
        'mode' => $definition['mode'],
        'message' => $label . ' precisa da integração real da API para concluir o teste.',
    ];
}

function parse_gateway_credentials(string $value): array
{
    $value = trim($value);
    $credentials = [
        'public_key' => '',
        'secret_key' => null,
        'environment' => null,
    ];

    if ($value === '') {
        return $credentials;
    }

    if ($value[0] === '{') {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            $credentials['public_key'] = trim((string) ($decoded['public_key'] ?? $decoded['public'] ?? $decoded['key'] ?? ''));

            foreach (['secret_key', 'secret', 'api_key', 'x_api_key', 'x-api-key'] as $secretKey) {
                if (array_key_exists($secretKey, $decoded)) {
                    $credentials['secret_key'] = trim((string) $decoded[$secretKey]);
                    break;
                }
            }

            $credentials['environment'] = array_key_exists('environment', $decoded)
                ? trim((string) $decoded['environment'])
                : (array_key_exists('mode', $decoded) ? trim((string) $decoded['mode']) : null);

            return $credentials;
        }
    }

    $parts = array_map('trim', explode('|', $value));
    $credentials['public_key'] = $parts[0] ?? '';
    $credentials['secret_key'] = $parts[1] ?? null;
    $credentials['environment'] = $parts[2] ?? null;

    return $credentials;
}

function normalize_gateway_environment(?string $environment): ?string
{
    if ($environment === null || trim($environment) === '') {
        return null;
    }

    $environment = strtolower(trim($environment));
    return in_array($environment, ['sandbox', 'live'], true) ? $environment : null;
}

function paradise_environment(): string
{
    $environment = normalize_gateway_environment(get_setting('paradise_environment', 'sandbox'));
    return $environment ?: 'sandbox';
}

function paradise_endpoint(string $path): string
{
    return 'https://multi.paradisepags.com/api/v1/' . ltrim($path, '/');
}

function paradise_headers(): array
{
    return [
        'X-API-Key' => trim(get_setting('gateway_key', '')),
    ];
}

function http_json_request(string $method, string $url, array $headers = [], ?array $payload = null, int $timeout = 20): array
{
    $method = strtoupper($method);
    $body = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headerLines = [];

    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }

    if ($payload !== null) {
        $headerLines[] = 'Content-Type: application/json';
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headerLines,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return decode_http_response($responseBody === false ? '' : (string) $responseBody, $status, $error ?: null);
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines) . "\r\n",
            'content' => $body ?? '',
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ]);

    $responseBody = @file_get_contents($url, false, $context);
    $status = 0;

    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) {
                $status = (int) $match[1];
                break;
            }
        }
    }

    $error = $responseBody === false ? 'Falha de conexão com o gateway.' : null;
    return decode_http_response($responseBody === false ? '' : (string) $responseBody, $status, $error);
}

function decode_http_response(string $body, int $status, ?string $error = null): array
{
    $json = null;
    if (trim($body) !== '') {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }

    return [
        'ok' => $error === null && ($status === 0 || ($status >= 200 && $status < 300)),
        'status' => $status,
        'body' => $body,
        'json' => $json,
        'error' => $error,
    ];
}

function paradise_default_urls(): array
{
    $base = base_url();

    return [
        'postback_url' => $base . '/pix-webhook.php',
        'success_url' => $base . '/dashboard.php',
        'cancel_url' => $base . '/dashboard.php',
        'site_logo' => $base . '/assets/logo.png',
    ];
}

function payment_amount_cents(array $input, bool $amountAsCents = false): int
{
    foreach (['value_cents', 'amount_cents'] as $key) {
        if (isset($input[$key])) {
            return max(0, (int) $input[$key]);
        }
    }

    if (isset($input['amount']) && $amountAsCents) {
        $amount = trim((string) $input['amount']);
        if (preg_match('/^\d+$/', $amount)) {
            return max(0, (int) $amount);
        }
    }

    return money_to_cents($input['valor'] ?? $input['value'] ?? $input['amount'] ?? 0);
}

function only_digits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function paradise_transaction_payload(array $input): array
{
    $urls = paradise_default_urls();
    $amountCents = payment_amount_cents($input, true);

    if ($amountCents <= 0) {
        throw new InvalidArgumentException('Valor do pagamento invalido.');
    }

    $customer = is_array($input['customer'] ?? null) ? $input['customer'] : [];
    $name = trim((string) ($customer['name'] ?? $input['customer_name'] ?? $input['name'] ?? ''));
    $email = trim((string) ($customer['email'] ?? $input['customer_email'] ?? $input['email'] ?? ''));
    $document = only_digits((string) ($customer['document'] ?? $input['document'] ?? $input['doc'] ?? ''));
    $phone = only_digits((string) ($customer['phone'] ?? $input['phone'] ?? ''));

    if ($name === '' || $email === '' || $document === '' || $phone === '') {
        throw new InvalidArgumentException('Informe nome, email, documento e telefone do cliente para gerar Pix na ParadisePag.');
    }

    $reference = trim((string) ($input['reference'] ?? $input['identifier'] ?? 'PP' . date('YmdHis') . strtoupper(bin2hex(random_bytes(4)))));
    $payload = [
        'amount' => $amountCents,
        'description' => substr(trim((string) ($input['description'] ?? $input['details'] ?? 'Pagamento')), 0, 120),
        'reference' => substr($reference, 0, 80),
        'postback_url' => trim((string) ($input['postback_url'] ?? $urls['postback_url'])),
        'source' => trim((string) ($input['source'] ?? 'api_externa')),
        'customer' => [
            'name' => substr($name, 0, 120),
            'email' => substr($email, 0, 120),
            'document' => substr($document, 0, 20),
            'phone' => substr($phone, 0, 20),
        ],
    ];

    foreach (['productHash', 'orderbump', 'tracking', 'splits'] as $optional) {
        if (array_key_exists($optional, $input)) {
            $payload[$optional] = $input[$optional];
        }
    }

    return $payload;
}

function paradise_create_transaction(array $input): array
{
    $payload = paradise_transaction_payload($input);
    $response = http_json_request('POST', paradise_endpoint('transaction.php'), paradise_headers(), $payload);
    $json = $response['json'];

    if (!is_array($json)) {
        return [
            'success' => false,
            'code' => 'invalid_gateway_response',
            'message' => 'Resposta invalida da ParadisePag.',
            'gateway_status' => $response['status'],
            'gateway_error' => $response['error'],
        ];
    }

    if (($json['status'] ?? '') === 'success' && !empty($json['qr_code'])) {
        return [
            'success' => true,
            'code' => 'payment_initiated',
            'message' => 'Transação Pix criada na ParadisePag.',
            'gateway' => 'ParadisePag',
            'identifier' => (string) ($json['id'] ?? $payload['reference']),
            'transaction_id' => (string) ($json['transaction_id'] ?? ''),
            'amount_cents' => (int) ($json['amount'] ?? $payload['amount']),
            'qr_code' => (string) $json['qr_code'],
            'qr_code_base64' => (string) ($json['qr_code_base64'] ?? ''),
            'expires_at' => (string) ($json['expires_at'] ?? ''),
            'raw' => $json,
        ];
    }

    $gatewayMessage = (string) ($json['message'] ?? $json['error'] ?? 'A ParadisePag recusou a solicitação.');
    $unauthorized = $response['status'] === 401;

    return [
        'success' => false,
        'code' => $unauthorized ? 'invalid_gateway_key' : 'gateway_rejected',
        'message' => $unauthorized ? 'Chave secreta ParadisePag invalida ou ausente.' : $gatewayMessage,
        'gateway' => 'ParadisePag',
        'gateway_status' => $response['status'],
        'raw' => $json,
    ];
}

function paradise_test_api(): array
{
    $response = http_json_request('GET', paradise_endpoint('seller.php'), paradise_headers());
    $json = $response['json'];

    if ($response['status'] === 401) {
        return [
            'success' => false,
            'code' => 'invalid_gateway_key',
            'gateway' => 'ParadisePag',
            'mode' => 'api',
            'message' => 'Chave secreta ParadisePag invalida ou ausente.',
        ];
    }

    if (!is_array($json)) {
        return [
            'success' => false,
            'code' => 'invalid_gateway_response',
            'gateway' => 'ParadisePag',
            'mode' => 'api',
            'message' => 'Nao foi possivel ler a resposta da ParadisePag.',
            'gateway_status' => $response['status'],
        ];
    }

    return [
        'success' => $response['ok'],
        'code' => $response['ok'] ? 'api_connected' : 'gateway_test_failed',
        'gateway' => 'ParadisePag',
        'mode' => 'api',
        'message' => $response['ok']
            ? 'ParadisePag conectada: ' . (string) ($json['name'] ?? $json['company_name'] ?? 'vendedor localizado') . '.'
            : (string) ($json['message'] ?? $json['error'] ?? 'Falha ao testar ParadisePag.'),
        'seller' => $json,
    ];
}

function create_payment(array $input): array
{
    $gateway = get_setting('selected_gateway', 'chavePix');
    $domainId = resolve_payment_domain_id($input);

    if ($gateway === 'chavePix') {
        return create_manual_pix_event($input, $domainId);
    }

    if ($gateway === 'ParadisePag') {
        $result = paradise_create_transaction($input);

        if (!$result['success']) {
            return $result;
        }

        $id = save_pix_event([
            'domain_id' => $domainId,
            'value_cents' => $result['amount_cents'],
            'ip' => (string) ($input['ip'] ?? current_ip()),
            'device' => (string) ($input['device'] ?? $input['dispositivo'] ?? detect_device($_SERVER['HTTP_USER_AGENT'] ?? '')),
            'browser' => (string) ($input['browser'] ?? $input['navegador'] ?? detect_browser($_SERVER['HTTP_USER_AGENT'] ?? '')),
            'pix_key' => $result['qr_code'],
            'document' => (string) ($input['document'] ?? $input['doc'] ?? ''),
            'gateway' => 'ParadisePag',
            'status' => 'pending',
            'identifier' => $result['identifier'],
            'transaction_id' => $result['transaction_id'],
            'raw_payload' => json_encode($result['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $result['id'] = $id;
        $result['panel_payment_id'] = $id;
        return $result;
    }

    return [
        'success' => false,
        'code' => 'gateway_not_implemented',
        'message' => gateway_label($gateway) . ' ainda nao tem criacao de pagamento integrada.',
        'gateway' => $gateway,
    ];
}

function create_manual_pix_event(array $input, ?int $domainId = null): array
{
    $amountCents = payment_amount_cents($input, true);
    if ($amountCents <= 0) {
        return [
            'success' => false,
            'code' => 'invalid_amount',
            'message' => 'Valor Pix invalido.',
        ];
    }

    $id = save_pix_event([
        'domain_id' => $domainId ?? resolve_payment_domain_id($input),
        'value_cents' => $amountCents,
        'ip' => (string) ($input['ip'] ?? current_ip()),
        'device' => (string) ($input['device'] ?? $input['dispositivo'] ?? detect_device($_SERVER['HTTP_USER_AGENT'] ?? '')),
        'browser' => (string) ($input['browser'] ?? $input['navegador'] ?? detect_browser($_SERVER['HTTP_USER_AGENT'] ?? '')),
        'pix_key' => get_setting('gateway_key', ''),
        'document' => (string) ($input['document'] ?? $input['doc'] ?? ''),
        'gateway' => 'chavePix',
        'status' => 'generated',
    ]);

    return [
        'success' => true,
        'code' => 'manual_pix_registered',
        'message' => 'Pix manual registrado.',
        'id' => $id,
        'panel_payment_id' => $id,
        'pix_key' => get_setting('gateway_key', ''),
    ];
}

function save_pix_event(array $event): int
{
    $stmt = db()->prepare("
        INSERT INTO pix_events (
            domain_id, occurred_at, value_cents, ip, device, browser, pix_key, document,
            gateway, status, identifier, transaction_id, payment_url, raw_payload, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $event['domain_id'] ?? null,
        now(),
        (int) ($event['value_cents'] ?? 0),
        substr((string) ($event['ip'] ?? ''), 0, 80),
        substr((string) ($event['device'] ?? ''), 0, 80),
        substr((string) ($event['browser'] ?? ''), 0, 80),
        substr((string) ($event['pix_key'] ?? ''), 0, 255),
        substr((string) ($event['document'] ?? ''), 0, 120),
        substr((string) ($event['gateway'] ?? ''), 0, 80),
        substr((string) ($event['status'] ?? 'generated'), 0, 40),
        substr((string) ($event['identifier'] ?? ''), 0, 80),
        substr((string) ($event['transaction_id'] ?? ''), 0, 120),
        substr((string) ($event['payment_url'] ?? ''), 0, 500),
        substr((string) ($event['raw_payload'] ?? ''), 0, 4000),
        now(),
    ]);

    return (int) db()->lastInsertId();
}

function update_pix_event_status(array $payload): array
{
    $status = strtolower(trim((string) ($payload['status'] ?? '')));
    $statusMap = [
        'copy' => 'copied',
        'copied' => 'copied',
        'copiado' => 'copied',
        'copia' => 'copied',
        'copied_pix' => 'copied',
    ];
    $status = $statusMap[$status] ?? $status;

    if ($status !== 'copied') {
        return [
            'success' => false,
            'code' => 'invalid_pix_status',
            'message' => 'Status Pix invalido.',
        ];
    }

    $id = (int) ($payload['id'] ?? $payload['pix_id'] ?? $payload['payment_id'] ?? $payload['panel_payment_id'] ?? 0);
    $identifier = trim((string) ($payload['identifier'] ?? $payload['reference'] ?? $payload['external_id'] ?? ''));
    $transactionId = trim((string) ($payload['transaction_id'] ?? ''));

    $where = [];
    $params = [];

    if ($id > 0) {
        $where[] = 'id = ?';
        $params[] = $id;
    }

    if ($identifier !== '') {
        $where[] = '(identifier != "" AND identifier = ?)';
        $params[] = substr($identifier, 0, 80);
    }

    if ($transactionId !== '') {
        $where[] = '(transaction_id != "" AND transaction_id = ?)';
        $params[] = substr($transactionId, 0, 120);
    }

    if (!$where) {
        return [
            'success' => false,
            'code' => 'missing_pix_identifier',
            'message' => 'Informe o ID ou referencia do Pix.',
        ];
    }

    $stmt = db()->prepare('SELECT id, status FROM pix_events WHERE ' . implode(' OR ', $where) . ' ORDER BY id DESC LIMIT 1');
    $stmt->execute($params);
    $event = $stmt->fetch();

    if (!$event) {
        return [
            'success' => false,
            'code' => 'pix_not_found',
            'message' => 'Pix nao encontrado no painel.',
        ];
    }

    $currentStatus = strtolower((string) ($event['status'] ?? ''));
    $finalStatuses = ['paid', 'pago', 'approved', 'aprovado', 'confirmed', 'confirmado', 'completed', 'complete', 'success', 'succeeded', 'refunded', 'reembolsado', 'chargeback'];

    if (!in_array($currentStatus, $finalStatuses, true)) {
        $stmt = db()->prepare('UPDATE pix_events SET status = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$status, now(), (int) $event['id']]);
    }

    log_action('pix_status_update', [
        'id' => (int) $event['id'],
        'from' => $currentStatus,
        'to' => $status,
    ]);

    return [
        'success' => true,
        'message' => 'Status Pix atualizado.',
        'id' => (int) $event['id'],
        'status' => in_array($currentStatus, $finalStatuses, true) ? $currentStatus : $status,
    ];
}

function handle_paradise_ipn(array $payload): array
{
    $status = strtolower(trim((string) ($payload['status'] ?? '')));
    $identifier = trim((string) ($payload['external_id'] ?? $payload['id'] ?? ''));
    $transactionId = trim((string) ($payload['transaction_id'] ?? ''));

    if ($status === '' || ($identifier === '' && $transactionId === '')) {
        return [
            'success' => false,
            'code' => 'invalid_ipn_payload',
            'message' => 'Webhook ParadisePag incompleto.',
        ];
    }

    $valueCents = isset($payload['amount']) ? (int) $payload['amount'] : 0;
    $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];

    $stmt = db()->prepare('
        SELECT id FROM pix_events
        WHERE (identifier != "" AND identifier = ?)
           OR (transaction_id != "" AND transaction_id = ?)
        LIMIT 1
    ');
    $stmt->execute([$identifier, $transactionId]);
    $id = $stmt->fetchColumn();

    if ($id !== false) {
        $stmt = db()->prepare("
            UPDATE pix_events
            SET status = ?, value_cents = CASE WHEN ? > 0 THEN ? ELSE value_cents END,
                transaction_id = ?, pix_key = COALESCE(NULLIF(?, ''), pix_key),
                raw_payload = ?, updated_at = ?
            WHERE id = ?
        ");
        $stmt->execute([
            substr($status, 0, 40),
            $valueCents,
            $valueCents,
            substr($transactionId, 0, 120),
            substr((string) ($payload['pix_code'] ?? ''), 0, 255),
            substr((string) $raw, 0, 4000),
            now(),
            (int) $id,
        ]);
    } else {
        $id = save_pix_event([
            'domain_id' => resolve_payment_domain_id($payload),
            'value_cents' => $valueCents,
            'ip' => current_ip(),
            'device' => detect_device($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'browser' => detect_browser($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'pix_key' => (string) ($payload['pix_code'] ?? ''),
            'document' => (string) ($customer['document'] ?? ''),
            'gateway' => 'ParadisePag',
            'status' => $status,
            'identifier' => $identifier,
            'transaction_id' => $transactionId,
            'raw_payload' => $raw,
        ]);
    }

    log_action('paradise_webhook', ['identifier' => $identifier, 'transaction_id' => $transactionId, 'status' => $status]);

    return [
        'success' => true,
        'message' => 'Webhook ParadisePag recebido.',
        'id' => (int) $id,
        'identifier' => $identifier,
        'transaction_id' => $transactionId,
        'status' => $status,
    ];
}

function text_contains(string $haystack, string $needle): bool
{
    return $needle === '' || strpos($haystack, $needle) !== false;
}

function text_ends_with(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }

    return substr($haystack, -strlen($needle)) === $needle;
}
