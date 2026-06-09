<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login();

$selectedDomainId = domain_id_from_request(request_value('domain_id', 0));
$payload = dashboard_payload($selectedDomainId);
$domains = fetch_domains();
$gateways = gateway_options();
$selectedGateway = get_setting('selected_gateway', 'chavePix');
if (!array_key_exists($selectedGateway, $gateways)) {
    $selectedGateway = 'chavePix';
    set_setting('selected_gateway', $selectedGateway);
}
$gatewayKey = get_setting('gateway_key', '');
$collectorSecret = get_setting('collector_secret', '');
$cookieEnabled = get_setting('cookie_enabled', '1') === '1';
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/app.css">
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar">
            <div class="brand">
                <img class="brand-logo" src="assets/logo.png" alt="Logo">
            </div>

            <section class="side-section gateway-section">
                <p class="section-title">Gateway de Pagamento</p>
                <label class="muted gateway-label" for="gatewaySelect">Gateway de Pagamento</label>
                <select id="gatewaySelect" class="select">
                    <?php foreach ($gateways as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $selectedGateway === $value ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </section>

            <section class="side-section key-section">
                <div class="key-preview">
                    <span><b>chave pix:</b> <span id="maskedKey"><?= e(mask_key($gatewayKey)) ?></span></span>
                    <button class="icon-btn" id="copyKeyBtn" title="Copiar chave" type="button">
                        <i data-lucide="copy"></i>
                    </button>
                </div>
            </section>

            <section class="side-section domain-section">
                <p class="section-title">Domínios</p>
                <div class="domain-list" id="domainList"></div>
            </section>

            <section class="side-section action-section">
                <p class="section-title">Ações</p>
                <div class="action-grid">
                    <button class="tool-btn" id="addDomainBtn" type="button"><i data-lucide="plus"></i>add domínio</button>
                    <button class="tool-btn" id="testApiBtn" type="button"><i data-lucide="plug-zap"></i>Testar API</button>
                    <button class="tool-btn" id="testPaymentBtn" type="button"><i data-lucide="circle-dollar-sign"></i>Testar pagamento</button>
                    <button class="tool-btn" id="integrationBtn" type="button"><i data-lucide="braces"></i>Integração do site</button>
                    <button class="tool-btn" id="changeKeyBtn" type="button"><i data-lucide="key-round"></i>Trocar Chave Gateway / Pix</button>
                    <button class="tool-btn" id="reloadBtn" type="button"><i data-lucide="refresh-cw"></i>Atualizar Painel</button>
                    <button class="tool-btn" id="unblockBtn" type="button"><i data-lucide="unlock"></i>Desbloquear todos IPS</button>
                    <button class="danger-btn" id="clearAllBtn" type="button"><i data-lucide="trash-2"></i>Limpar tudo</button>
                </div>
            </section>

            <section class="side-section">
                <div class="toggle-row">
                    <label class="switch">
                        <input id="realtimeToggle" type="checkbox" checked>
                        <span class="slider"></span>
                    </label>
                    <span class="toggle-text"><strong>Atualização em tempo real</strong><small>Sincronização automática</small></span>
                </div>
                <div class="toggle-row">
                    <label class="switch">
                        <input id="cookieToggle" type="checkbox" <?= $cookieEnabled ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                    <span class="toggle-text"><strong>Cookie na página</strong></span>
                </div>
            </section>

            <section class="side-section">
                <a class="danger-btn" href="logout.php"><i data-lucide="log-out"></i>Sair</a>
            </section>
        </aside>

        <main class="main">
            <section class="dashboard-filter" aria-label="Filtro de domínio">
                <label for="domainFilter">
                    <span>Domínio</span>
                    <select id="domainFilter" class="select">
                        <option value="">Todos os domínios</option>
                        <?php foreach ($domains as $domain): ?>
                            <option value="<?= (int) $domain['id'] ?>" <?= $selectedDomainId === (int) $domain['id'] ? 'selected' : '' ?>>
                                <?= e($domain['domain']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </section>

            <section class="summary-grid" aria-label="Indicadores">
                <article class="kpi-card kpi-visitas">
                    <p>Visitas</p>
                    <strong id="visitas"><?= (int) $payload['total_visitas'] ?></strong>
                    <small class="kpi-bot-count" id="visitasBots"><?= (int) ($payload['total_bots'] ?? 0) ?> bots</small>
                </article>
                <article class="kpi-card kpi-pix">
                    <p>Pix Gerados</p>
                    <strong id="vendas"><?= (int) $payload['total_infos'] ?></strong>
                </article>
                <article class="kpi-card kpi-faturamento">
                    <p>Faturamento Estimado</p>
                    <strong id="total"><?= e($payload['total_valor_formatado']) ?></strong>
                </article>
                <article class="kpi-card kpi-online">
                    <p>Pessoas Online</p>
                    <strong id="leads"><?= (int) $payload['usuarios_online'] ?></strong>
                </article>
                <div class="conversion-grid">
                    <article class="conversion-card">
                        <h3>Conversão Gateway</h3>
                        <div class="gauge-ring" id="gatewayGauge" style="--value: <?= e((string) $payload['conversions']['gateway']['percent']) ?>">
                            <span id="gatewayPercent"><?= e(number_format((float) $payload['conversions']['gateway']['percent'], 1, ',', '.')) ?>%</span>
                        </div>
                        <p><span id="gatewayPaid"><?= (int) $payload['conversions']['gateway']['paid'] ?></span> pagos / <span id="gatewayTotal"><?= (int) $payload['conversions']['gateway']['total'] ?></span> Pix</p>
                    </article>
                    <article class="conversion-card">
                        <h3>Cliques → Pix</h3>
                        <div class="gauge-ring" id="clicksPixGauge" style="--value: <?= e((string) $payload['conversions']['clicks_pix']['percent']) ?>">
                            <span id="clicksPixPercent"><?= e(number_format((float) $payload['conversions']['clicks_pix']['percent'], 1, ',', '.')) ?>%</span>
                        </div>
                        <p><span id="clicksTotal"><?= (int) $payload['conversions']['clicks_pix']['clicks'] ?></span> cliques / <span id="clicksPixTotal"><?= (int) $payload['conversions']['clicks_pix']['pix'] ?></span> Pix <small class="conversion-bots" id="clicksBots"><?= (int) ($payload['conversions']['clicks_pix']['bots'] ?? 0) ?> bots</small></p>
                    </article>
                </div>
            </section>

            <section class="table-card visits-table">
                <div class="table-head">
                    <h3>Lista de Visitas</h3>
                    <div class="table-head-actions">
                        <span class="muted" id="visitsCount"></span>
                        <div class="column-config">
                            <button class="column-config-btn" id="visitColumnsBtn" title="Colunas" type="button">
                                <i data-lucide="menu"></i>
                            </button>
                            <div class="column-config-panel" id="visitColumnsPanel" hidden>
                                <div class="column-config-list" id="visitColumnsList"></div>
                                <button class="ghost-btn column-reset-btn" data-action="table-column-reset" data-table="visits" type="button">Restaurar</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <colgroup id="visitsColgroup"></colgroup>
                        <thead>
                            <tr id="visitsHeader"></tr>
                        </thead>
                        <tbody id="tabela-visitas"></tbody>
                    </table>
                </div>
                <div class="pagination" id="paginacao-visitas"></div>
            </section>

            <section class="table-card pix-table">
                <div class="table-head">
                    <h3>Total Pix Gerados</h3>
                    <div class="table-head-actions">
                        <span class="muted" id="pixCount"></span>
                        <div class="column-config">
                            <button class="column-config-btn" id="pixColumnsBtn" title="Colunas" type="button">
                                <i data-lucide="menu"></i>
                            </button>
                            <div class="column-config-panel" id="pixColumnsPanel" hidden>
                                <div class="column-config-list" id="pixColumnsList"></div>
                                <button class="ghost-btn column-reset-btn" data-action="table-column-reset" data-table="pix" type="button">Restaurar</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <colgroup id="pixColgroup"></colgroup>
                        <thead>
                            <tr id="pixHeader"></tr>
                        </thead>
                        <tbody id="tabela-vendas"></tbody>
                    </table>
                </div>
                <div class="pagination" id="paginacao-vendas"></div>
            </section>
        </main>
    </div>

    <div class="toast-stack" id="toastStack"></div>

    <div class="modal-backdrop" id="modalBackdrop" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal">
            <h3 id="modalTitle"></h3>
            <form id="modalForm">
                <label>
                    <span id="modalLabel"></span>
                    <input class="field" id="modalInput" type="text" autocomplete="off" required>
                </label>
                <div class="modal-actions">
                    <button class="ghost-btn" id="modalCancel" type="button">Cancelar</button>
                    <button class="primary-btn" id="modalSubmit" type="submit">Salvar</button>
                </div>
            </form>
            <div class="payment-result" id="paymentResult" hidden>
                <img class="payment-qr" id="paymentQr" alt="QR Code Pix" hidden>
                <label>
                    <span>Código Pix</span>
                    <textarea class="field payment-code" id="paymentCode" readonly></textarea>
                </label>
                <p class="payment-meta" id="paymentMeta"></p>
                <div class="modal-actions">
                    <button class="ghost-btn" id="paymentCopy" type="button">Copiar</button>
                    <button class="primary-btn" id="paymentClose" type="button">Fechar</button>
                </div>
            </div>
            <div class="integration-result" id="integrationResult" hidden>
                <label>
                    <span>Domínio</span>
                    <select class="field" id="integrationDomain"></select>
                </label>
                <label>
                    <span>Script de visitas</span>
                    <textarea class="field code-area" id="integrationScript" readonly></textarea>
                </label>
                <label>
                    <span>Endpoint de pagamento</span>
                    <input class="field" id="integrationEndpoint" type="text" readonly>
                </label>
                <label>
                    <span>Token servidor</span>
                    <input class="field" id="integrationToken" type="text" readonly>
                </label>
                <label>
                    <span>Exemplo PHP</span>
                    <textarea class="field code-area large" id="integrationPhp" readonly></textarea>
                </label>
                <div class="modal-actions">
                    <button class="ghost-btn" id="copyIntegrationScript" type="button">Copiar script</button>
                    <button class="ghost-btn" id="copyIntegrationPhp" type="button">Copiar PHP</button>
                    <button class="primary-btn" id="integrationClose" type="button">Fechar</button>
                </div>
            </div>
            <div class="clear-result" id="clearResult" hidden>
                <button class="clear-option" id="clearVisitsBtn" type="button">
                    <span>Limpar visitas</span>
                    <small>Zera somente a Lista de Visitas.</small>
                </button>
                <button class="clear-option" id="clearPixBtn" type="button">
                    <span>Limpar Pix gerados</span>
                    <small>Zera somente o Total Pix Gerados.</small>
                </button>
                <div class="modal-actions">
                    <button class="ghost-btn" id="clearClose" type="button">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    const app = {
        csrf: '<?= e(csrf_token()) ?>',
        baseUrl: '<?= e(base_url()) ?>',
        data: <?= json_encode($payload, $jsonFlags) ?>,
        domains: <?= json_encode($domains, $jsonFlags) ?>,
        selectedGateway: '<?= e($selectedGateway) ?>',
        gatewayKey: '<?= e($gatewayKey) ?>',
        collectorSecret: '<?= e($collectorSecret) ?>',
        cookieEnabled: <?= $cookieEnabled ? 'true' : 'false' ?>,
        selectedDomainId: <?= $selectedDomainId !== null ? (int) $selectedDomainId : 'null' ?>
    };

    const state = {
        visitsPage: 1,
        pixPage: 1,
        perPage: 8,
        realtime: true,
        lastPixCount: Number(app.data.total_infos || 0),
        selectedDomainId: app.selectedDomainId,
        visitColumns: [],
        pixColumns: [],
        modalMode: null,
        realtimeErrorShown: false,
        charts: {}
    };

    let draggedTableColumn = null;

    const $ = (selector) => document.querySelector(selector);

    function safe(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    function attr(value) {
        return safe(value).replace(/`/g, '&#096;');
    }

    function refreshIcons() {
        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    function toast(title, message = '', type = 'success') {
        const stack = $('#toastStack');
        const item = document.createElement('div');
        item.className = 'toast ' + type;
        item.innerHTML = `<strong>${safe(title)}</strong><p>${safe(message)}</p>`;
        stack.appendChild(item);
        window.setTimeout(() => item.remove(), 4200);
    }

    async function api(url, body = {}, method = 'POST') {
        const options = {
            method,
            headers: {'X-CSRF-Token': app.csrf}
        };

        if (method !== 'GET') {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }

        const response = await fetch(url, options);
        const text = await response.text();
        let data = {};

        try {
            data = text ? JSON.parse(text) : {};
        } catch (error) {
            throw new Error('Resposta invalida do servidor.');
        }

        if (!response.ok || data.success === false) {
            throw new Error(data.message || 'Nao foi possivel concluir a acao.');
        }

        return data;
    }

    function dateBR(value) {
        const date = new Date(String(value || '').replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) {
            return value || '';
        }
        return date.toLocaleString('pt-BR');
    }

    function moneyBR(value) {
        return Number(value || 0).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
    }

    function maskKey(value) {
        const text = String(value || '');
        if (text.length <= 8) {
            return '*'.repeat(Math.max(4, text.length));
        }
        return text.slice(0, 5) + '*'.repeat(Math.max(4, text.length - 9)) + text.slice(-4);
    }

    function isOnline(updated) {
        const date = new Date(String(updated || '').replace(' ', 'T'));
        return !Number.isNaN(date.getTime()) && Date.now() - date.getTime() < 120000;
    }

    function iconPath(type, value) {
        const text = String(value || '').toLowerCase();

        if (type === 'device') {
            if (text.includes('bot')) return 'assets/icons/browser.svg';
            if (text.includes('android')) return 'assets/icons/android.svg';
            if (text.includes('iphone') || text.includes('ios') || text.includes('ipad')) return 'assets/icons/iphone.svg';
            if (text.includes('mobile') || text.includes('celular')) return 'assets/icons/mobile.svg';
            if (text.includes('desktop') || text.includes('windows') || text.includes('mac') || text.includes('linux')) return 'assets/icons/desktop.svg';
            return 'assets/icons/mobile.svg';
        }

        if (text.includes('chrome')) return 'assets/icons/chrome.svg';
        if (text.includes('safari')) return 'assets/icons/safari.svg';
        if (text.includes('firefox')) return 'assets/icons/firefox.svg';
        if (text.includes('edge')) return 'assets/icons/edge.svg';
        return 'assets/icons/browser.svg';
    }

    function iconBadge(type, value, className) {
        const label = safe(value || '-');
        const src = attr(iconPath(type, value));
        const alt = type === 'device' ? `Ícone ${label}` : `Ícone navegador ${label}`;
        const modifier = type === 'device' && String(value || '').toLowerCase().includes('bot') ? ' is-bot' : '';
        return `<span class="${className}${modifier}"><img src="${src}" alt="${attr(alt)}" loading="lazy">${label}</span>`;
    }

    const tableColumnDefinitions = {
        visits: [
            {key: 'block', label: 'Block', width: 72},
            {key: 'delete', label: 'Ação', menuLabel: 'Excluir', width: 82},
            {key: 'time', label: 'Horário', width: 170},
            {key: 'ip', label: 'IP', width: 150},
            {key: 'device', label: 'Dispositivo', width: 130},
            {key: 'browser', label: 'Navegador', width: 130},
            {key: 'reverse', label: 'Reverso', width: 220},
            {key: 'status', label: 'Status', width: 96},
            {key: 'action', label: 'Ação', menuLabel: 'Ação da visita', width: 118},
            {key: 'page', label: 'Página', width: 115},
            {key: 'source', label: 'Proviniente', width: 250},
            {key: 'domain', label: 'Domínio', defaultVisible: false, width: 190},
            {key: 'city', label: 'Idioma', defaultVisible: false, width: 110},
            {key: 'state', label: 'Fuso', defaultVisible: false, width: 165},
            {key: 'country', label: 'Origem', defaultVisible: false, width: 125}
        ],
        pix: [
            {key: 'block', label: 'Block', width: 72},
            {key: 'delete', label: 'Ação', menuLabel: 'Excluir', width: 82},
            {key: 'time', label: 'Horário', width: 170},
            {key: 'value', label: 'Valor Pix', width: 125},
            {key: 'ip', label: 'IP', width: 150},
            {key: 'status', label: 'Status', width: 96},
            {key: 'device', label: 'Dispositivo', width: 130},
            {key: 'browser', label: 'Navegador', width: 130},
            {key: 'key', label: 'Chave Pix', width: 170},
            {key: 'document', label: 'Documento', width: 140},
            {key: 'gateway', label: 'Gateway', defaultVisible: false, width: 130},
            {key: 'domain', label: 'Domínio', defaultVisible: false, width: 190}
        ]
    };

    const tableColumnStorageKeys = {
        visits: 'painel_visit_columns_v1',
        pix: 'painel_pix_columns_v1'
    };

    const tableColumnStateKeys = {
        visits: 'visitColumns',
        pix: 'pixColumns'
    };

    function defaultTableColumns(table) {
        return (tableColumnDefinitions[table] || []).map((column) => ({
            key: column.key,
            visible: column.defaultVisible !== false
        }));
    }

    function normalizeTableColumns(table, savedColumns) {
        const definitions = tableColumnDefinitions[table] || [];
        const validKeys = new Set(definitions.map((column) => column.key));
        const normalized = [];
        const used = new Set();

        if (Array.isArray(savedColumns)) {
            savedColumns.forEach((column) => {
                if (!column || !validKeys.has(column.key) || used.has(column.key)) return;
                normalized.push({key: column.key, visible: column.visible !== false});
                used.add(column.key);
            });
        }

        definitions.forEach((column) => {
            if (used.has(column.key)) return;
            normalized.push({key: column.key, visible: column.defaultVisible !== false});
        });

        if (!normalized.some((column) => column.visible) && normalized.length) {
            normalized[0].visible = true;
        }

        return normalized;
    }

    function loadTableColumns(table) {
        try {
            const saved = window.localStorage.getItem(tableColumnStorageKeys[table]);
            return normalizeTableColumns(table, saved ? JSON.parse(saved) : null);
        } catch (error) {
            return defaultTableColumns(table);
        }
    }

    function tableColumns(table) {
        return state[tableColumnStateKeys[table]] || [];
    }

    function columnDefinition(table, key) {
        return (tableColumnDefinitions[table] || []).find((column) => column.key === key);
    }

    function activeTableColumns(table) {
        return tableColumns(table)
            .filter((column) => column.visible && columnDefinition(table, column.key))
            .map((column) => columnDefinition(table, column.key));
    }

    function saveTableColumns(table) {
        try {
            window.localStorage.setItem(tableColumnStorageKeys[table], JSON.stringify(tableColumns(table)));
        } catch (error) {}
    }

    function renderTableHeader(table) {
        const header = table === 'pix' ? $('#pixHeader') : $('#visitsHeader');
        if (!header) return;

        const columns = activeTableColumns(table);
        const tableElement = header.closest('table');
        const colgroup = table === 'pix' ? $('#pixColgroup') : $('#visitsColgroup');
        const minWidth = Math.max(320, columns.reduce((total, column) => total + Number(column.width || 120), 0));

        if (tableElement) {
            tableElement.style.setProperty('--table-min-width', `${minWidth}px`);
        }

        if (colgroup) {
            colgroup.innerHTML = columns
                .map((column) => `<col style="width: ${Number(column.width || 120)}px">`)
                .join('');
        }

        header.innerHTML = columns
            .map((column) => `<th>${safe(column.label)}</th>`)
            .join('');
    }

    function renderColumnConfig(table) {
        const list = table === 'pix' ? $('#pixColumnsList') : $('#visitColumnsList');
        if (!list) return;

        list.innerHTML = tableColumns(table).map((column) => {
            const definition = columnDefinition(table, column.key);
            if (!definition) return '';
            const label = definition.menuLabel || definition.label;

            return `
                <div class="column-config-row" data-table="${attr(table)}" data-key="${attr(column.key)}">
                    <button class="column-drag-btn" title="Arrastar" type="button" aria-label="Arrastar coluna">
                        <i data-lucide="grip-vertical"></i>
                    </button>
                    <span class="column-config-name">${safe(label)}</span>
                    <input class="column-visibility-check" type="checkbox" data-action="table-column-toggle" data-table="${attr(table)}" data-key="${attr(column.key)}" aria-label="Mostrar ${attr(label)}" ${column.visible ? 'checked' : ''}>
                </div>
            `;
        }).join('');

        refreshIcons();
    }

    function renderColumnConfigs() {
        renderColumnConfig('visits');
        renderColumnConfig('pix');
    }

    function setTableColumnVisibility(table, key, visible) {
        const columns = tableColumns(table);
        const column = columns.find((item) => item.key === key);
        if (!column) return;

        column.visible = visible;
        if (!columns.some((item) => item.visible)) {
            column.visible = true;
            toast('Coluna obrigatória', 'Mantenha pelo menos uma coluna visível.', 'warn');
        }

        saveTableColumns(table);
        table === 'pix' ? renderPix() : renderVisits();
        renderColumnConfig(table);
    }

    function moveTableColumnTo(table, key, targetKey, position = 'before') {
        if (!table || !key || !targetKey || key === targetKey) return;

        const columns = tableColumns(table);
        const currentIndex = columns.findIndex((column) => column.key === key);
        const originalTargetIndex = columns.findIndex((column) => column.key === targetKey);

        if (currentIndex < 0 || originalTargetIndex < 0) return;

        const [column] = columns.splice(currentIndex, 1);
        const targetIndex = columns.findIndex((item) => item.key === targetKey);
        const insertIndex = position === 'after' ? targetIndex + 1 : targetIndex;

        columns.splice(insertIndex, 0, column);
        saveTableColumns(table);
        table === 'pix' ? renderPix() : renderVisits();
        renderColumnConfig(table);
    }

    function clearColumnDropTargets() {
        document.querySelectorAll('.column-config-row.is-drop-before, .column-config-row.is-drop-after')
            .forEach((row) => {
                row.classList.remove('is-drop-before', 'is-drop-after');
                delete row.dataset.dropPosition;
            });
    }

    function clearColumnDragState() {
        document.querySelectorAll('.column-config-row.is-dragging')
            .forEach((row) => row.classList.remove('is-dragging'));
        clearColumnDropTargets();
        draggedTableColumn = null;
        document.body.classList.remove('is-column-dragging');
    }

    function moveTableColumn(table, key, direction) {
        const columns = tableColumns(table);
        const index = columns.findIndex((column) => column.key === key);
        const nextIndex = index + direction;

        if (index < 0 || nextIndex < 0 || nextIndex >= columns.length) return;

        const [column] = columns.splice(index, 1);
        columns.splice(nextIndex, 0, column);
        saveTableColumns(table);
        table === 'pix' ? renderPix() : renderVisits();
        renderColumnConfig(table);
    }

    function resetTableColumns(table) {
        state[tableColumnStateKeys[table]] = defaultTableColumns(table);
        saveTableColumns(table);
        table === 'pix' ? renderPix() : renderVisits();
        renderColumnConfig(table);
    }

    function closeColumnPanels(exceptTable = '') {
        const panels = [
            ['visits', $('#visitColumnsPanel')],
            ['pix', $('#pixColumnsPanel')]
        ];

        panels.forEach(([table, panel]) => {
            if (panel && table !== exceptTable) panel.hidden = true;
        });
    }

    function toggleColumnPanel(table) {
        const panel = table === 'pix' ? $('#pixColumnsPanel') : $('#visitColumnsPanel');
        if (!panel) return;

        const willOpen = panel.hidden;
        closeColumnPanels(table);
        panel.hidden = !willOpen;
        renderColumnConfig(table);
    }

    function scriptForDomain(domain) {
        const src = `${app.baseUrl}/collector.js.php`;
        return '<script defer src="' + src + '"></scr' + 'ipt>';
    }

    async function copyText(text) {
        if (navigator.clipboard) {
            await navigator.clipboard.writeText(text);
            return;
        }

        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.left = '-9999px';
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        textarea.remove();
    }

    function renderDomains() {
        const list = $('#domainList');

        if (!app.domains.length) {
            list.innerHTML = '<div class="mini-card muted">Nenhum domínio cadastrado</div>';
            renderDomainFilter();
            return;
        }

        const domain = selectedDomain();

        if (!domain) {
            list.innerHTML = `
                <div class="domain-row current-domain-row is-muted">
                    <div class="domain-name" title="Todos os domínios">Todos os domínios</div>
                </div>
            `;
        } else {
            list.innerHTML = `
                <div class="domain-row current-domain-row">
                    <div class="domain-name" title="${attr(domain.domain)}">${safe(domain.domain)}</div>
                    <button class="current-domain-copy" type="button" data-action="copy-domain" data-domain-id="${attr(domain.id)}" title="Copiar domínio" aria-label="Copiar domínio">
                        <i data-lucide="copy"></i>
                    </button>
                </div>
            `;
        }

        renderDomainFilter();
        refreshIcons();
    }

    function selectedDomain() {
        return app.domains.find((domain) => String(domain.id) === String(state.selectedDomainId));
    }

    function renderDomainFilter() {
        const select = $('#domainFilter');
        if (!select) return;

        const value = state.selectedDomainId ? String(state.selectedDomainId) : '';
        select.innerHTML = '<option value="">Todos os domínios</option>' + app.domains.map((domain) => `
            <option value="${attr(domain.id)}">${safe(domain.domain)}</option>
        `).join('');
        select.value = value;

    }

    function filteredUrl(url) {
        if (!state.selectedDomainId) {
            return url;
        }

        const separator = url.includes('?') ? '&' : '?';
        return `${url}${separator}domain_id=${encodeURIComponent(state.selectedDomainId)}`;
    }

    function updateFilterUrl() {
        const url = new URL(window.location.href);
        if (state.selectedDomainId) {
            url.searchParams.set('domain_id', String(state.selectedDomainId));
        } else {
            url.searchParams.delete('domain_id');
        }
        window.history.replaceState({}, '', url.toString());
    }

    function pageSlice(items, page) {
        const start = (page - 1) * state.perPage;
        return items.slice(start, start + state.perPage);
    }

    function renderPagination(containerId, total, currentPage, callbackName) {
        const container = $(containerId);
        const totalPages = Math.max(1, Math.ceil(total / state.perPage));
        if (totalPages <= 1) {
            container.innerHTML = '';
            return;
        }

        let html = '';

        for (let page = 1; page <= totalPages; page++) {
            html += `<button class="${page === currentPage ? 'active' : ''}" data-page="${page}" data-callback="${callbackName}" type="button">${page}</button>`;
        }

        container.innerHTML = html;
    }

    function renderVisits() {
        const visits = app.data.visitas || [];
        const tbody = $('#tabela-visitas');
        const columns = activeTableColumns('visits');
        renderTableHeader('visits');
        $('#visitsCount').textContent = `${visits.length} registros`;

        const rows = pageSlice(visits, state.visitsPage);
        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="${Math.max(1, columns.length)}" class="empty-row">Nenhuma visita registrada.</td></tr>`;
            renderPagination('#paginacao-visitas', visits.length, state.visitsPage, 'visits');
            return;
        }

        tbody.innerHTML = rows.map((item) => `
            <tr>${columns.map((column) => `<td>${renderVisitCell(column.key, item)}</td>`).join('')}</tr>
        `).join('');

        renderPagination('#paginacao-visitas', visits.length, state.visitsPage, 'visits');
    }

    function tagValue(value, fallback = 'Não disponível') {
        return `<span class="tag tag-purple">${safe(value || fallback)}</span>`;
    }

    function renderVisitCell(key, item) {
        const online = isOnline(item.updated);

        if (key === 'block') {
            return item.blocked
                ? '<span class="blocked-label"><span class="minus-dot"></span>Bloqueado</span>'
                : `<button class="block-action" type="button" data-action="block-ip" data-ip="${attr(item.ip)}"><span class="minus-dot"></span><span>Block<br>IP</span></button>`;
        }

        if (key === 'delete') {
            return `<button class="delete-action" type="button" data-action="delete-visit" data-id="${attr(item.id)}"><span>▮</span>Excluir</button>`;
        }

        if (key === 'time') return safe(dateBR(item.horario));
        if (key === 'ip') return safe(item.ip || '-');
        if (key === 'device') return iconBadge('device', item.tipo_dispositivo, 'device-badge');
        if (key === 'browser') return iconBadge('browser', item.navegador, 'browser-badge');
        if (key === 'reverse') return tagValue(item.reverso);
        if (key === 'status') return `<span class="badge ${online ? 'online' : 'offline'}">${online ? 'Online' : 'Offline'}</span>`;
        if (key === 'action') return tagValue(item.action, 'Indisponível');
        if (key === 'page') return tagValue(item.page ? item.page.replace(/^\/+/, '') || 'Index' : '', 'Indisponível');
        if (key === 'source') return tagValue(item.proveniente || item.dns);
        if (key === 'domain') return tagValue(item.dns);
        if (key === 'city') return tagValue(item.cidade);
        if (key === 'state') return tagValue(item.estado);
        if (key === 'country') return tagValue(item.pais);

        return '-';
    }

    function renderPix() {
        const pix = app.data.infos || [];
        const tbody = $('#tabela-vendas');
        const columns = activeTableColumns('pix');
        renderTableHeader('pix');
        $('#pixCount').textContent = `${pix.length} registros`;

        const rows = pageSlice(pix, state.pixPage);
        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="${Math.max(1, columns.length)}" class="empty-row">Nenhum Pix gerado.</td></tr>`;
            renderPagination('#paginacao-vendas', pix.length, state.pixPage, 'pix');
            return;
        }

        tbody.innerHTML = rows.map((item) => `
            <tr>${columns.map((column) => `<td>${renderPixCell(column.key, item)}</td>`).join('')}</tr>
        `).join('');

        renderPagination('#paginacao-vendas', pix.length, state.pixPage, 'pix');
    }

    function renderPixCell(key, item) {
        if (key === 'block') {
            return item.blocked
                ? '<span class="blocked-label"><span class="minus-dot"></span>Bloqueado</span>'
                : `<button class="block-action" type="button" data-action="block-ip" data-ip="${attr(item.ip)}"><span class="minus-dot"></span><span>Block<br>IP</span></button>`;
        }

        if (key === 'delete') {
            return `<button class="delete-action" type="button" data-action="delete-pix" data-id="${attr(item.id)}"><span>▮</span>Excluir</button>`;
        }

        if (key === 'time') return safe(dateBR(item.horario));
        if (key === 'value') return `<span class="pix-value-amount">${safe(moneyBR(item.valor))}</span>`;
        if (key === 'ip') return safe(item.ip || '-');
        if (key === 'status') return pixStatusBadge(item.status);
        if (key === 'device') return iconBadge('device', item.dispositivo || '-', 'device-badge');
        if (key === 'browser') return iconBadge('browser', item.navegador || '-', 'browser-badge');
        if (key === 'key') return tagValue(maskKey(item.chave || '-'));
        if (key === 'document') return tagValue(item.doc || '-');
        if (key === 'gateway') return tagValue(item.gateway);
        if (key === 'domain') return tagValue(item.dns);

        return '-';
    }

    function pixStatusInfo(status) {
        const normalized = String(status || '').toLowerCase().trim();

        if (['paid', 'pago', 'approved', 'aprovado', 'confirmed', 'confirmado', 'completed', 'complete', 'success', 'succeeded'].includes(normalized)) {
            return {label: 'Pago', className: 'paid'};
        }

        if (['copied', 'copiado', 'copy', 'copia', 'copied_pix'].includes(normalized)) {
            return {label: 'Copiado', className: 'copied'};
        }

        if (['pending', 'pendente', 'processing', 'processando', 'under_review'].includes(normalized)) {
            return {label: 'Gerado', className: 'generated'};
        }

        if (['failed', 'cancelled', 'canceled', 'expirado', 'expired', 'recusado'].includes(normalized)) {
            return {label: 'Falhou', className: 'failed'};
        }

        if (['refunded', 'reembolsado', 'chargeback'].includes(normalized)) {
            return {label: 'Devolvido', className: 'refunded'};
        }

        return {label: 'Gerado', className: 'generated'};
    }

    function pixStatusBadge(status) {
        const info = pixStatusInfo(status);
        return `<span class="pix-status ${info.className}">${safe(info.label)}</span>`;
    }

    function formatPercent(value) {
        const number = Number(value || 0);
        const formatted = Number.isInteger(number) ? String(number) : number.toFixed(1).replace('.', ',');
        return `${formatted}%`;
    }

    function setGauge(id, percent) {
        const gauge = $(id);
        if (!gauge) {
            return;
        }

        const value = Math.max(0, Math.min(100, Number(percent || 0)));
        gauge.style.setProperty('--value', value);
    }

    function renderConversions(conversions = {}) {
        const gateway = conversions.gateway || {};
        const clicksPix = conversions.clicks_pix || {};

        setGauge('#gatewayGauge', gateway.percent);
        $('#gatewayPercent').textContent = formatPercent(gateway.percent);
        $('#gatewayPaid').textContent = gateway.paid ?? 0;
        $('#gatewayTotal').textContent = gateway.total ?? 0;

        setGauge('#clicksPixGauge', clicksPix.percent);
        $('#clicksPixPercent').textContent = formatPercent(clicksPix.percent);
        $('#clicksTotal').textContent = clicksPix.clicks ?? 0;
        $('#clicksPixTotal').textContent = clicksPix.pix ?? 0;
        $('#clicksBots').textContent = `${clicksPix.bots ?? 0} bots`;
    }

    function refreshDashboard(payload, updateTables = true) {
        app.data = payload;
        $('#visitas').textContent = payload.total_visitas ?? 0;
        $('#visitasBots').textContent = `${payload.total_bots ?? 0} bots`;
        $('#vendas').textContent = payload.total_infos ?? 0;
        $('#total').textContent = payload.total_valor_formatado ?? 'R$ 0,00';
        $('#leads').textContent = payload.usuarios_online ?? 0;
        renderConversions(payload.conversions || {});

        if (updateTables) {
            renderVisits();
            renderPix();
        }
    }

    async function loadRealtime(suppressToast = false, forceTables = false) {
        try {
            const response = await fetch(filteredUrl('webhook.php'), {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': app.csrf
                }
            });
            const text = await response.text();
            let payload = {};

            try {
                payload = text ? JSON.parse(text) : {};
            } catch (error) {
                const preview = text.trim().slice(0, 80).replace(/\s+/g, ' ');
                const htmlReturned = preview.startsWith('<!DOCTYPE') || preview.startsWith('<html') || preview.startsWith('<');
                throw new Error(htmlReturned
                    ? 'webhook.php retornou uma página HTML. Confira se o arquivo existe no servidor e se a sessão continua ativa.'
                    : 'webhook.php retornou uma resposta inválida.');
            }

            if (!response.ok || payload.success === false) {
                throw new Error(payload.message || 'Falha ao buscar dados em tempo real.');
            }

            if (!suppressToast && Number(payload.total_infos || 0) > state.lastPixCount) {
                toast('Nova venda!', 'Um novo Pix foi registrado.', 'success');
            }

            state.realtimeErrorShown = false;
            state.lastPixCount = Number(payload.total_infos || 0);
            refreshDashboard(payload, forceTables || state.realtime);
        } catch (error) {
            if (!suppressToast && !state.realtimeErrorShown) {
                toast('Tempo real pausado', error.message || 'Falha ao buscar dados.', 'warn');
            }
            state.realtimeErrorShown = true;
        }
    }

    function openModal(mode, title, label, placeholder, value = '', submitText = 'Salvar', inputMode = 'text') {
        state.modalMode = mode;
        $('#modalTitle').textContent = title;
        $('#modalLabel').textContent = label;
        $('#modalInput').placeholder = placeholder;
        $('#modalInput').value = value;
        $('#modalInput').inputMode = inputMode;
        $('#modalSubmit').textContent = submitText;
        $('#modalForm').hidden = false;
        $('#paymentResult').hidden = true;
        $('#integrationResult').hidden = true;
        $('#clearResult').hidden = true;
        $('#paymentQr').hidden = true;
        $('#paymentQr').removeAttribute('src');
        $('#paymentCode').value = '';
        $('#paymentMeta').textContent = '';
        $('#modalBackdrop').classList.add('open');
        $('#modalInput').focus();
    }

    function closeModal() {
        $('#modalBackdrop').classList.remove('open');
        state.modalMode = null;
        $('#modalForm').reset();
        $('#modalForm').hidden = false;
        $('#paymentResult').hidden = true;
        $('#integrationResult').hidden = true;
        $('#clearResult').hidden = true;
        $('#modalSubmit').textContent = 'Salvar';
        $('#modalInput').inputMode = 'text';
        $('#paymentQr').hidden = true;
        $('#paymentQr').removeAttribute('src');
        $('#paymentCode').value = '';
        $('#paymentMeta').textContent = '';
    }

    function gatewayKeyPlaceholder() {
        if (app.selectedGateway === 'ParadisePag') {
            return 'Cole a chave da ParadisePag';
        }

        return 'Digite a chave Pix ou token do gateway';
    }

    function showPaymentResult(data) {
        const qrImage = String(data.qr_code_base64 || '');
        const code = String(data.qr_code || data.pix_key || '');
        const transaction = data.transaction_id ? `ID ${data.transaction_id}` : '';
        const gateway = data.gateway ? String(data.gateway) : app.selectedGateway;
        const meta = [data.amount_formatted, gateway, transaction].filter(Boolean).join(' · ');

        state.modalMode = 'payment-result';
        $('#modalTitle').textContent = 'Pagamento teste';
        $('#modalForm').hidden = true;
        $('#paymentResult').hidden = false;
        $('#integrationResult').hidden = true;
        $('#clearResult').hidden = true;
        $('#paymentCode').value = code;
        $('#paymentMeta').textContent = meta;

        if (qrImage.startsWith('data:image/')) {
            $('#paymentQr').src = qrImage;
            $('#paymentQr').hidden = false;
        } else {
            $('#paymentQr').hidden = true;
            $('#paymentQr').removeAttribute('src');
        }

        $('#modalBackdrop').classList.add('open');
    }

    function buildPhpExample() {
        return `<` + `?php
$payload = [
    'amount' => 1000,
    'description' => 'Produto do site',
    'reference' => 'PED-' . time(),
    'customer' => [
        'name' => $_POST['name'] ?? '',
        'email' => $_POST['email'] ?? '',
        'document' => preg_replace('/\\D+/', '', $_POST['document'] ?? ''),
        'phone' => preg_replace('/\\D+/', '', $_POST['phone'] ?? ''),
    ],
    'site_domain' => $_SERVER['HTTP_HOST'] ?? '',
    'page' => $_SERVER['HTTP_REFERER'] ?? '',
    'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    'browser' => $_SERVER['HTTP_USER_AGENT'] ?? '',
];

$ch = curl_init('${app.baseUrl}/create-payment.php');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Panel-Token: ${app.collectorSecret}',
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
]);

header('Content-Type: application/json');
echo curl_exec($ch);`;
    }

    function refreshIntegration() {
        const select = $('#integrationDomain');
        const domain = app.domains.find((item) => String(item.id) === String(select.value)) || app.domains[0];

        $('#integrationScript').value = domain ? scriptForDomain(domain) : '';
        $('#integrationEndpoint').value = `${app.baseUrl}/create-payment.php`;
        $('#integrationToken').value = app.collectorSecret;
        $('#integrationPhp').value = buildPhpExample();
    }

    function showIntegration() {
        state.modalMode = 'integration';
        $('#modalTitle').textContent = 'Integração do site';
        $('#modalForm').hidden = true;
        $('#paymentResult').hidden = true;
        $('#integrationResult').hidden = false;
        $('#clearResult').hidden = true;

        const select = $('#integrationDomain');
        select.innerHTML = app.domains.length
            ? app.domains.map((domain) => `<option value="${attr(domain.id)}">${safe(domain.domain)}</option>`).join('')
            : '<option value="">Nenhum domínio cadastrado</option>';

        refreshIntegration();
        $('#modalBackdrop').classList.add('open');
    }

    function showClearOptions() {
        state.modalMode = 'clear';
        $('#modalTitle').textContent = 'Limpar dados';
        $('#modalForm').hidden = true;
        $('#paymentResult').hidden = true;
        $('#integrationResult').hidden = true;
        $('#clearResult').hidden = false;
        $('#modalBackdrop').classList.add('open');
    }

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) {
            return;
        }

        const action = button.dataset.action;

        try {
            if (action === 'table-column-toggle') {
                setTableColumnVisibility(button.dataset.table, button.dataset.key, button.checked);
                return;
            }

            if (action === 'table-column-up') {
                moveTableColumn(button.dataset.table, button.dataset.key, -1);
                return;
            }

            if (action === 'table-column-down') {
                moveTableColumn(button.dataset.table, button.dataset.key, 1);
                return;
            }

            if (action === 'table-column-reset') {
                resetTableColumns(button.dataset.table);
                return;
            }

            if (action === 'copy-domain') {
                const domain = app.domains.find((item) => String(item.id) === String(button.dataset.domainId));
                if (!domain) return;
                await copyText(domain.domain);
                toast('Domínio copiado', domain.domain, 'success');
            }

            if (action === 'delete-domain') {
                if (!confirm('Deseja deletar este domínio?')) return;
                const data = await api('delete_dns.php', {id: button.dataset.domainId});
                app.domains = data.domains || app.domains.filter((item) => String(item.id) !== String(button.dataset.domainId));
                if (state.selectedDomainId && !app.domains.some((item) => String(item.id) === String(state.selectedDomainId))) {
                    state.selectedDomainId = null;
                    updateFilterUrl();
                    await loadRealtime(true);
                }
                renderDomains();
                toast('Domínio removido', data.message || 'Domínio deletado com sucesso.', 'success');
            }

            if (action === 'block-ip') {
                const ip = button.dataset.ip;
                if (!ip || !confirm(`Bloquear o IP ${ip}?`)) return;
                const data = await api('block.php', {ip});
                await loadRealtime();
                toast('IP bloqueado', data.message || `${ip} foi bloqueado.`, 'success');
            }

            if (action === 'delete-visit') {
                const data = await api('delete.php', {idVisita: button.dataset.id});
                await loadRealtime();
                toast('Visita removida', data.message || 'Registro removido.', 'success');
            }

            if (action === 'delete-pix') {
                const data = await api('delete.php', {idCheckout: button.dataset.id});
                await loadRealtime();
                toast('Pix removido', data.message || 'Registro removido.', 'success');
            }
        } catch (error) {
            toast('Erro', error.message, 'error');
        }
    });

    document.addEventListener('click', (event) => {
        const pageButton = event.target.closest('[data-page][data-callback]');
        if (!pageButton) {
            return;
        }

        if (pageButton.dataset.callback === 'visits') {
            state.visitsPage = Number(pageButton.dataset.page);
            renderVisits();
        }

        if (pageButton.dataset.callback === 'pix') {
            state.pixPage = Number(pageButton.dataset.page);
            renderPix();
        }
    });

    document.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('.column-drag-btn');
        const row = handle?.closest('.column-config-row[data-table][data-key]');
        if (!handle || !row || (event.pointerType === 'mouse' && event.button !== 0)) return;

        event.preventDefault();
        draggedTableColumn = {
            table: row.dataset.table,
            key: row.dataset.key,
            dropKey: '',
            dropPosition: 'before'
        };

        row.classList.add('is-dragging');
        document.body.classList.add('is-column-dragging');
    });

    document.addEventListener('pointermove', (event) => {
        if (!draggedTableColumn) return;

        event.preventDefault();
        const element = document.elementFromPoint(event.clientX, event.clientY);
        const row = element?.closest?.('.column-config-row[data-table][data-key]');

        if (!row || row.dataset.table !== draggedTableColumn.table || row.dataset.key === draggedTableColumn.key) {
            clearColumnDropTargets();
            draggedTableColumn.dropKey = '';
            return;
        }

        const rect = row.getBoundingClientRect();
        const position = event.clientY > rect.top + rect.height / 2 ? 'after' : 'before';

        clearColumnDropTargets();
        row.classList.add(position === 'after' ? 'is-drop-after' : 'is-drop-before');
        row.dataset.dropPosition = position;
        draggedTableColumn.dropKey = row.dataset.key;
        draggedTableColumn.dropPosition = position;
    });

    document.addEventListener('pointerup', (event) => {
        if (!draggedTableColumn) return;

        event.preventDefault();
        const {table, key, dropKey, dropPosition} = draggedTableColumn;

        if (dropKey) {
            moveTableColumnTo(table, key, dropKey, dropPosition);
        }

        clearColumnDragState();
        document.body.classList.remove('is-column-dragging');
    });

    document.addEventListener('pointercancel', () => {
        clearColumnDragState();
        document.body.classList.remove('is-column-dragging');
    });

    $('#addDomainBtn').addEventListener('click', () => {
        openModal('domain', 'Adicionar domínio', 'Domínio', 'exemplo.com');
    });

    $('#changeKeyBtn').addEventListener('click', () => {
        openModal('key', 'Trocar Chave Gateway / Pix', 'Nova chave', gatewayKeyPlaceholder(), app.gatewayKey);
    });

    $('#testPaymentBtn').addEventListener('click', () => {
        openModal('payment-test', 'Testar pagamento', 'Valor', 'Ex: 10,00', '', 'Gerar', 'decimal');
    });

    $('#visitColumnsBtn').addEventListener('click', (event) => {
        event.stopPropagation();
        toggleColumnPanel('visits');
    });

    $('#pixColumnsBtn').addEventListener('click', (event) => {
        event.stopPropagation();
        toggleColumnPanel('pix');
    });

    document.addEventListener('click', (event) => {
        const path = typeof event.composedPath === 'function' ? event.composedPath() : [];
        const clickedColumnConfig = path.some((item) => item?.classList?.contains?.('column-config'))
            || event.target.closest('.column-config');

        if (!clickedColumnConfig) {
            closeColumnPanels();
        }
    });

    $('#integrationBtn').addEventListener('click', showIntegration);
    $('#modalCancel').addEventListener('click', closeModal);
    $('#paymentClose').addEventListener('click', closeModal);
    $('#integrationClose').addEventListener('click', closeModal);
    $('#clearClose').addEventListener('click', closeModal);
    $('#integrationDomain').addEventListener('change', refreshIntegration);
    $('#copyIntegrationScript').addEventListener('click', async () => {
        await copyText($('#integrationScript').value);
        toast('Script copiado', 'Cole antes de </body> no site cadastrado.', 'success');
    });
    $('#copyIntegrationPhp').addEventListener('click', async () => {
        await copyText($('#integrationPhp').value);
        toast('Exemplo copiado', 'Use no backend do seu site para gerar Pix.', 'success');
    });
    $('#paymentCopy').addEventListener('click', async () => {
        const code = $('#paymentCode').value.trim();
        if (!code) {
            toast('Código indisponível', 'A gateway nao retornou código Pix.', 'warn');
            return;
        }

        await copyText(code);
        toast('Código copiado', 'Pix copia e cola enviado para a área de transferência.', 'success');
    });

    $('#modalBackdrop').addEventListener('click', (event) => {
        if (event.target.id === 'modalBackdrop') closeModal();
    });

    $('#modalForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        const value = $('#modalInput').value.trim();

        if (!value) {
            toast('Campo obrigatório', 'Informe um valor antes de salvar.', 'warn');
            return;
        }

        try {
            if (state.modalMode === 'domain') {
                const data = await api('update_dns.php', {domain: value});
                app.domains = data.domains || app.domains;
                renderDomains();
                closeModal();
                toast('Domínio salvo', data.message || 'Domínio cadastrado.', 'success');
                if (data.nameservers && data.nameservers.length) {
                    toast('DNS encontrado', data.nameservers.join(', '), 'success');
                }
            }

            if (state.modalMode === 'key') {
                const data = await api('update_key.php', {key: value});
                app.gatewayKey = value;
                $('#maskedKey').textContent = data.masked_key || maskKey(value);
                closeModal();
                toast('Chave atualizada', data.message || 'Gateway atualizado.', 'success');
            }

            if (state.modalMode === 'payment-test') {
                const data = await api('test-payment.php', {amount: value});
                await loadRealtime();
                showPaymentResult(data);
                toast('Pagamento teste gerado', data.message || 'Cobrança criada.', 'success');
            }
        } catch (error) {
            toast('Erro', error.message, 'error');
        }
    });

    $('#gatewaySelect').addEventListener('change', async (event) => {
        try {
            const data = await api('changeGateway.php', {gateway: event.target.value});
            app.selectedGateway = event.target.value;
            toast('Gateway alterado', data.message || 'Gateway salvo.', 'success');
        } catch (error) {
            toast('Erro', error.message, 'error');
        }
    });

    $('#testApiBtn').addEventListener('click', async () => {
        try {
            const response = await fetch('test-api.php?select=ME', {headers: {'X-CSRF-Token': app.csrf}});
            const data = await response.json();
            toast(data.success ? 'API funcionando' : 'API nao configurada', data.message || '', data.success ? 'success' : 'warn');
        } catch (error) {
            toast('Erro no teste', error.message, 'error');
        }
    });

    $('#reloadBtn').addEventListener('click', () => window.location.reload());

    $('#domainFilter').addEventListener('change', async (event) => {
        state.selectedDomainId = event.target.value ? Number(event.target.value) : null;
        app.selectedDomainId = state.selectedDomainId;
        state.visitsPage = 1;
        state.pixPage = 1;
        updateFilterUrl();
        renderDomains();
        await loadRealtime(true);
        toast('Filtro aplicado', selectedDomain() ? selectedDomain().domain : 'Todos os domínios', 'success');
    });

    $('#unblockBtn').addEventListener('click', async () => {
        if (!confirm('Deseja desbloquear todos os IPs?')) return;
        try {
            const data = await api('unblock.php');
            await loadRealtime();
            toast('IPs desbloqueados', data.message || 'Lista de bloqueios limpa.', 'success');
        } catch (error) {
            toast('Erro', error.message, 'error');
        }
    });

    $('#clearAllBtn').addEventListener('click', showClearOptions);

    async function clearDashboardData(target) {
        const label = target === 'pix' ? 'Pix gerados' : 'visitas';
        if (!confirm(`Deseja limpar ${label}?`)) return;

        try {
            const data = await api('delete.php', {clear: target});
            state.visitsPage = 1;
            state.pixPage = 1;
            await loadRealtime(true, true);
            closeModal();
            toast('Dados limpos', data.message || 'Registros removidos.', 'success');
        } catch (error) {
            toast('Erro', error.message, 'error');
        }
    }

    $('#clearVisitsBtn').addEventListener('click', () => {
        clearDashboardData('visits');
    });

    $('#clearPixBtn').addEventListener('click', () => {
        clearDashboardData('pix');
    });

    $('#realtimeToggle').addEventListener('change', (event) => {
        state.realtime = event.target.checked;
        toast('Atualização em tempo real', state.realtime ? 'Tabelas serão atualizadas automaticamente.' : 'KPIs continuam atualizando; tabelas ficam pausadas.', 'success');
    });

    $('#cookieToggle').addEventListener('change', async (event) => {
        try {
            const data = await api('enable_cookie.php', {id: event.target.checked ? 1 : 0});
            toast('Cookie página', data.message || 'Configuração salva.', 'success');
        } catch (error) {
            event.target.checked = !event.target.checked;
            toast('Erro', error.message, 'error');
        }
    });

    $('#copyKeyBtn').addEventListener('click', async () => {
        await copyText(app.gatewayKey);
        toast('Chave copiada', 'Chave atual copiada para a área de transferência.', 'success');
    });

    state.visitColumns = loadTableColumns('visits');
    state.pixColumns = loadTableColumns('pix');
    renderColumnConfigs();
    renderDomains();
    renderDomainFilter();
    renderVisits();
    renderPix();
    renderConversions(app.data.conversions || {});
    refreshIcons();
    window.setInterval(loadRealtime, 2000);
    </script>
</body>
</html>
