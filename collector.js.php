<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');

$token = trim((string) ($_GET['token'] ?? ''));

if ($token !== '') {
    $stmt = db()->prepare('SELECT id, domain FROM domains WHERE token = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$token]);
    $domain = $stmt->fetch();

    if (!$domain) {
        echo "console.warn('Painel: token de domínio inválido.');";
        exit;
    }
}

$config = [
    'token' => $token,
    'collectUrl' => base_url() . '/collect.php',
    'cookieEnabled' => get_setting('cookie_enabled', '1') === '1',
];
?>
(function () {
    const config = <?= json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    const consentKey = 'painel_cookie_ok';
    const visitorKey = 'painel_visitor_' + String(config.token || window.location.hostname || 'site').replace(/[^a-z0-9_-]/gi, '_');
    const sourceKey = visitorKey + '_source';
    const lastSeenKey = visitorKey + '_last_seen';
    const heartbeatMs = 30000;
    const visitTimeoutMs = 30 * 60 * 1000;
    let memoryVisitor = '';
    let memoryVisitorLastSeen = 0;
    let lastSentUrl = '';
    let trackingActive = false;
    let customPageLabel = '';

    function storage() {
        try {
            const testKey = visitorKey + '_test';
            window.localStorage.setItem(testKey, '1');
            window.localStorage.removeItem(testKey);
            return window.localStorage;
        } catch (error) {}

        try {
            const testKey = visitorKey + '_test';
            window.sessionStorage.setItem(testKey, '1');
            window.sessionStorage.removeItem(testKey);
            return window.sessionStorage;
        } catch (error) {}

        return null;
    }

    function randomId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return String(Date.now()) + '-' + Math.random().toString(16).slice(2) + '-' + Math.random().toString(16).slice(2);
    }

    function getVisitorId() {
        const store = storage();
        const now = Date.now();

        if (store) {
            let value = store.getItem(visitorKey);
            const lastSeen = Number(store.getItem(lastSeenKey) || 0);
            const expired = !lastSeen || now - lastSeen > visitTimeoutMs;

            if (!value || expired) {
                value = randomId();
                store.setItem(visitorKey, value);
                store.setItem(sourceKey, document.referrer || '');
            }

            store.setItem(lastSeenKey, String(now));
            return value;
        }

        if (!memoryVisitor || !memoryVisitorLastSeen || now - memoryVisitorLastSeen > visitTimeoutMs) {
            memoryVisitor = randomId();
        }

        memoryVisitorLastSeen = now;
        return memoryVisitor;
    }

    function originalSource() {
        const store = storage();

        if (store) {
            const saved = store.getItem(sourceKey);
            if (saved !== null) return saved;
            const source = document.referrer || '';
            store.setItem(sourceKey, source);
            return source;
        }

        return document.referrer || '';
    }

    function clientSignals() {
        const screenInfo = window.screen || {};
        let timezone = '';

        try {
            timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (error) {}

        return {
            timezone,
            language: navigator.language || '',
            languages: Array.isArray(navigator.languages) ? navigator.languages.slice(0, 6) : [],
            platform: navigator.platform || '',
            user_agent_data_platform: navigator.userAgentData && navigator.userAgentData.platform ? navigator.userAgentData.platform : '',
            webdriver: navigator.webdriver === true,
            hardware_concurrency: Number(navigator.hardwareConcurrency || 0),
            max_touch_points: Number(navigator.maxTouchPoints || 0),
            visibility: document.visibilityState || '',
            screen_width: Number(screenInfo.width || 0),
            screen_height: Number(screenInfo.height || 0),
            color_depth: Number(screenInfo.colorDepth || 0),
            pixel_ratio: Number(window.devicePixelRatio || 0)
        };
    }

    function titleCase(value) {
        return String(value || '').replace(/\b([a-zà-ú])/gi, function (match) {
            return match.toUpperCase();
        });
    }

    function pageLabel() {
        if (customPageLabel) {
            return customPageLabel;
        }

        const path = window.location.pathname || '/';
        const cleanPath = path.replace(/^\/+|\/+$/g, '').toLowerCase();

        if (!cleanPath || cleanPath === 'index' || cleanPath === 'index.html' || cleanPath === 'home' || cleanPath === 'inicio') {
            return 'Página inicial';
        }

        if (cleanPath.includes('login') || cleanPath.includes('entrar')) return 'Login';
        if (cleanPath.includes('cadastro') || cleanPath.includes('cadastrar') || cleanPath.includes('register') || cleanPath.includes('signup')) return 'Cadastro';
        if (cleanPath.includes('checkout')) return 'Checkout';
        if (cleanPath.includes('pagamento') || cleanPath.includes('payment') || cleanPath.includes('pix')) return 'Pagamento';

        const segment = cleanPath.split('/').filter(Boolean).pop() || document.title || 'Página inicial';

        try {
            return titleCase(decodeURIComponent(segment).replace(/[-_]+/g, ' '));
        } catch (error) {
            return titleCase(segment.replace(/[-_]+/g, ' '));
        }
    }

    function payload(reason) {
        return {
            token: config.token,
            visitor_key: getVisitorId(),
            page: window.location.href,
            page_label: pageLabel(),
            source: originalSource(),
            signals: clientSignals(),
            action: 'Visita'
        };
    }

    function blockPage() {
        try {
            window.stop();
        } catch (error) {}

        document.documentElement.innerHTML = '<head><title>Acesso indisponível</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#010201;color:#8a908c;font:14px system-ui,-apple-system,Segoe UI,sans-serif;display:grid;min-height:100vh;place-items:center"></body>';
    }

    async function send(reason) {
        if (!trackingActive) {
            return;
        }

        if (reason === 'heartbeat' && document.visibilityState === 'hidden') {
            return;
        }

        const currentUrl = window.location.href;
        const force = reason === 'heartbeat' || reason === 'manual';

        if (!force && currentUrl === lastSentUrl) {
            return;
        }

        if (reason !== 'heartbeat') {
            lastSentUrl = currentUrl;
        }

        const body = JSON.stringify(payload(reason || 'page'));

        try {
            const response = await fetch(config.collectUrl, {
                method: 'POST',
                mode: 'cors',
                keepalive: true,
                headers: {'Content-Type': 'application/json'},
                body
            });
            const data = await response.json().catch(function () { return {}; });

            if (data && data.blocked) {
                blockPage();
            }
            return;
        } catch (error) {}

        if (navigator.sendBeacon) {
            const blob = new Blob([body], {type: 'application/json'});
            navigator.sendBeacon(config.collectUrl, blob);
        }
    }

    function track(reason) {
        send(reason || 'page');
    }

    function watchRouteChanges() {
        ['pushState', 'replaceState'].forEach(function (method) {
            const original = window.history && window.history[method];
            if (typeof original !== 'function') return;

            window.history[method] = function () {
                const result = original.apply(this, arguments);
                window.setTimeout(function () {
                    track('route');
                }, 0);
                return result;
            };
        });

        window.addEventListener('popstate', function () {
            track('route');
        });

        window.addEventListener('hashchange', function () {
            track('route');
        });
    }

    function accept() {
        try {
            window.localStorage.setItem(consentKey, '1');
        } catch (error) {}
        document.cookie = consentKey + '=1; max-age=31536000; path=/; SameSite=Lax';
        const banner = document.getElementById('painel-cookie-banner');
        if (banner) banner.remove();
        trackingActive = true;
        track('page');
    }

    function hasConsent() {
        try {
            if (window.localStorage.getItem(consentKey) === '1') return true;
        } catch (error) {}
        return document.cookie.indexOf(consentKey + '=1') !== -1;
    }

    function showBanner() {
        if (document.getElementById('painel-cookie-banner')) return;

        const banner = document.createElement('div');
        banner.id = 'painel-cookie-banner';
        banner.style.cssText = 'position:fixed;left:16px;right:16px;bottom:16px;z-index:2147483647;display:flex;gap:12px;align-items:center;justify-content:space-between;padding:12px 14px;border-radius:10px;background:#0b1020;color:#f8fafc;border:1px solid rgba(255,255,255,.14);font:14px system-ui,-apple-system,Segoe UI,sans-serif;box-shadow:0 18px 48px rgba(0,0,0,.35)';

        const text = document.createElement('span');
        text.textContent = 'Este site usa cookies para estatísticas e segurança.';

        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Aceitar';
        button.style.cssText = 'border:0;border-radius:8px;background:#2563eb;color:#fff;padding:8px 12px;font:700 13px system-ui,-apple-system,Segoe UI,sans-serif;cursor:pointer';
        button.addEventListener('click', accept);

        banner.appendChild(text);
        banner.appendChild(button);
        document.body.appendChild(banner);
    }

    function init() {
        if (!config.cookieEnabled || hasConsent()) {
            trackingActive = true;
            track('page');
            return;
        }
        showBanner();
    }

    window.PainelTracker = {
        update: function (label) {
            if (label) {
                customPageLabel = String(label);
                window.PainelTracker.page = customPageLabel;
            }
            track('manual');
        },
        page: ''
    };

    watchRouteChanges();
    window.setInterval(function () {
        track('heartbeat');
    }, heartbeatMs);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
