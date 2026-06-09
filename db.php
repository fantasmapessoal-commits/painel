<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!class_exists('PDO')) {
        setup_error('A extensão PDO do PHP não está ativa.');
    }

    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        setup_error('A extensão pdo_sqlite do PHP não está ativa.');
    }

    if (!is_dir(DATA_DIR)) {
        if (!mkdir(DATA_DIR, 0775, true) && !is_dir(DATA_DIR)) {
            setup_error('Não foi possível criar a pasta data/. Verifique permissões.');
        }
    }

    try {
        $pdo = new PDO('sqlite:' . DB_PATH);
    } catch (Throwable $error) {
        setup_error('Não foi possível abrir o banco SQLite: ' . $error->getMessage());
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    migrate($pdo);

    return $pdo;
}

function setup_error(string $message): void
{
    http_response_code(500);

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $jsonScripts = [
        'service.php',
        'webhook.php',
        'changeGateway.php',
        'update_key.php',
        'test-api.php',
        'update_dns.php',
        'delete_dns.php',
        'enable_cookie.php',
        'block.php',
        'unblock.php',
        'delete.php',
        'collect.php',
        'pix-webhook.php',
        'create-payment.php',
        'update-pix-status.php',
        'test-payment.php',
    ];

    $expectsJson = stripos($accept, 'application/json') !== false
        || stripos($contentType, 'application/json') !== false
        || in_array($script, $jsonScripts, true);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
    } elseif ($expectsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        echo '<!doctype html><meta charset="utf-8"><title>Requisito faltando</title>';
        echo '<div style="font-family:system-ui;max-width:720px;margin:48px auto;padding:24px;border:1px solid #ddd;border-radius:12px">';
        echo '<h1>Configuração necessária</h1>';
        echo '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        echo '<p>Ative o PHP com PDO SQLite ou migre a camada de banco para MySQL na próxima etapa.</p>';
        echo '</div>';
    }

    exit;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS domains (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            domain TEXT NOT NULL UNIQUE,
            token TEXT NOT NULL UNIQUE,
            service_path TEXT NOT NULL DEFAULT '/',
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS blocked_ips (
            ip TEXT PRIMARY KEY,
            reason TEXT,
            created_at TEXT NOT NULL
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS visits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            domain_id INTEGER,
            visitor_key TEXT,
            occurred_at TEXT NOT NULL,
            last_seen_at TEXT NOT NULL,
            ip TEXT NOT NULL,
            device TEXT NOT NULL,
            browser TEXT NOT NULL,
            reverse_dns TEXT,
            action TEXT NOT NULL DEFAULT 'Visita',
            page TEXT,
            source TEXT,
            city TEXT,
            state TEXT,
            country TEXT,
            user_agent TEXT,
            FOREIGN KEY (domain_id) REFERENCES domains(id) ON DELETE SET NULL
        )
    ");

    ensure_columns($pdo, 'visits', [
        'visitor_key' => 'TEXT',
    ]);

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_visits_domain_visitor ON visits(domain_id, visitor_key)');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pix_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            occurred_at TEXT NOT NULL,
            value_cents INTEGER NOT NULL DEFAULT 0,
            ip TEXT,
            device TEXT,
            browser TEXT,
            pix_key TEXT,
            document TEXT,
            gateway TEXT,
            status TEXT NOT NULL DEFAULT 'generated'
        )
    ");

    ensure_columns($pdo, 'pix_events', [
        'domain_id' => 'INTEGER',
        'identifier' => 'TEXT',
        'transaction_id' => 'TEXT',
        'payment_url' => 'TEXT',
        'raw_payload' => 'TEXT',
        'updated_at' => 'TEXT',
    ]);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            action TEXT NOT NULL,
            details TEXT,
            ip TEXT,
            created_at TEXT NOT NULL
        )
    ");

    seed_database($pdo);
}

function ensure_columns(PDO $pdo, string $table, array $columns): void
{
    $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
    $existing = [];

    foreach ($stmt->fetchAll() as $column) {
        $existing[(string) $column['name']] = true;
    }

    foreach ($columns as $name => $definition) {
        if (isset($existing[$name])) {
            continue;
        }

        try {
            $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $name . ' ' . $definition);
        } catch (PDOException $error) {
            if (stripos($error->getMessage(), 'duplicate column') !== false) {
                continue;
            }

            throw $error;
        }
    }
}

function seed_database(PDO $pdo): void
{
    $now = date('Y-m-d H:i:s');

    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)');
        $stmt->execute([
            DEFAULT_ADMIN_USER,
            password_hash(DEFAULT_ADMIN_PASSWORD, PASSWORD_DEFAULT),
            $now,
        ]);
    }

    $defaults = [
        'selected_gateway' => 'chavePix',
        'gateway_key' => 'configure-sua-chave-pix',
        'gateway_secret' => '',
        'paradise_environment' => 'sandbox',
        'paradise_currency' => 'USD',
        'cookie_enabled' => '0',
        'collector_secret' => bin2hex(random_bytes(24)),
    ];

    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
    foreach ($defaults as $key => $value) {
        $stmt->execute([$key, $value]);
    }

    // Fresh installs start clean. Visits, Pix and domains are created only by real usage.
}
