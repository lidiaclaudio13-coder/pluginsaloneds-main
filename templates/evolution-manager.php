<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$config    = \CoreBusinessApp\Modules\Notifications\WhatsAppService::getConfig();
$serverUrl = rtrim((string) ($config['evolution_server_url'] ?? ''), '/');
$restBase  = esc_url_raw(rest_url('core-app/v1/shop/evolution-manager'));
$nonce     = wp_create_nonce('wp_rest');
$appUrl    = esc_url(home_url('/app'));
?><!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Evolution Manager — DoubleStyle</title>
    <style>
        :root {
            --bg: #F8F5F0;
            --surface: #FFFFFF;
            --text: #1A1A1A;
            --muted: #6B655D;
            --gold: #C09A5B;
            --gold-dark: #A68247;
            --border: rgba(26, 26, 26, 0.1);
            --ok: #1F7A4D;
            --ok-bg: #EAF6EF;
            --warn: #B26A00;
            --warn-bg: #FFF5E6;
            --err: #9E2A2B;
            --err-bg: #FDECEC;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            padding: 20px 16px 60px;
        }
        .wrap { max-width: 680px; margin: 0 auto; }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 20px;
        }
        .brand { font-size: 1.35rem; font-weight: 700; letter-spacing: -0.02em; }
        .brand span { color: var(--gold-dark); font-weight: 500; font-size: 0.9rem; display: block; }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        }
        .row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid var(--border);
        }
        .row:last-child { border-bottom: none; }
        .label { color: var(--muted); font-size: 0.9rem; }
        .val { font-weight: 600; word-break: break-all; text-align: right; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .badge.is-open { background: var(--ok-bg); color: var(--ok); }
        .badge.is-connecting { background: var(--warn-bg); color: var(--warn); }
        .badge.is-close { background: var(--err-bg); color: var(--err); }
        .actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 10px;
            margin-top: 16px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border: 1px solid transparent;
            border-radius: 12px;
            padding: 11px 16px;
            font-size: 0.92rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: opacity 0.15s ease, transform 0.1s ease;
        }
        .btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .btn-primary { background: var(--gold); color: #fff; }
        .btn-secondary { background: #F1ECE3; color: var(--text); border-color: var(--border); }
        .btn-danger { background: var(--err-bg); color: var(--err); border-color: rgba(158, 42, 43, 0.25); }
        .qr-box {
            text-align: center;
            padding: 20px;
            background: #fff;
            border: 1px dashed var(--border);
            border-radius: 14px;
            margin-top: 14px;
        }
        .qr-box img { max-width: 260px; width: 100%; height: auto; border-radius: 8px; }
        .msg {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 0.9rem;
            margin-bottom: 14px;
            display: none;
        }
        .msg.is-visible { display: block; }
        .msg.is-ok { background: var(--ok-bg); color: var(--ok); }
        .msg.is-err { background: var(--err-bg); color: var(--err); }
    </style>
</head>
<body>
<div class="wrap">
    <div class="topbar">
        <div class="brand">
            Evolution Manager
            <span>Accesso diretto admin · Nessuna API Key richiesta</span>
        </div>
        <a href="<?php echo $appUrl; ?>" class="btn btn-secondary">← Torna all'App</a>
    </div>

    <div id="evo-alert" class="msg"></div>

    <section class="card">
        <div class="row">
            <span class="label">Stato WhatsApp</span>
            <span id="evo-state-badge" class="badge is-connecting">Verifica in corso...</span>
        </div>
        <div class="row">
            <span class="label">Istanza</span>
            <span id="evo-instance" class="val">—</span>
        </div>
        <div class="row">
            <span class="label">Profilo / Numero</span>
            <span id="evo-profile" class="val">—</span>
        </div>
        <div class="row">
            <span class="label">Server VPS (auto-aggiornato)</span>
            <span id="evo-server" class="val">—</span>
        </div>

        <div class="actions">
            <button type="button" class="btn btn-secondary" id="btn-refresh">Aggiorna Stato</button>
            <button type="button" class="btn btn-primary" id="btn-qr">Mostra QR Code</button>
            <button type="button" class="btn btn-secondary" id="btn-change-number">Cambia Numero WhatsApp</button>
            <button type="button" class="btn btn-secondary" id="btn-test">Invia Messaggio Prova</button>
            <button type="button" class="btn btn-secondary" id="btn-restart">Riavvia Istanza</button>
            <button type="button" class="btn btn-danger" id="btn-logout">Disconnetti WhatsApp</button>
        </div>

        <div id="qr-container" class="qr-box" style="display:none;">
            <p style="margin:0 0 10px;font-weight:600;">Inquadra il QR Code da WhatsApp → Dispositivi collegati</p>
            <img id="qr-img" src="" alt="QR Code WhatsApp">
            <p id="qr-hint" class="label" style="margin:10px 0 0;">Controllo automatico stato connessione attivo...</p>
        </div>

        <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--border);">
            <div style="font-weight:600;font-size:0.95rem;margin-bottom:4px;">Oppure collega con Codice a 8 cifre (senza inquadrare QR)</div>
            <p class="label" style="margin:0 0 10px;">Utile se stai usando lo stesso telefono. Inserisci il numero WhatsApp da collegare:</p>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <input id="evo-pairing-phone" type="tel" placeholder="Es. 3331234567" style="flex:1;min-width:180px;padding:11px 12px;border-radius:12px;border:1px solid var(--border);font-size:0.95rem;">
                <button type="button" class="btn btn-secondary" id="btn-pairing-code">Genera Codice 8 cifre</button>
            </div>
            <div id="pairing-container" class="qr-box" style="display:none;">
                <p style="margin:0 0 6px;font-weight:600;">Su WhatsApp: Impostazioni → Dispositivi collegati → Collega un dispositivo → "Collega con numero di telefono"</p>
                <div id="pairing-code-text" style="font-size:2rem;font-weight:800;letter-spacing:0.15em;color:var(--gold-dark);margin:10px 0;">—</div>
                <p class="label" style="margin:0;">Controllo automatico stato connessione attivo...</p>
            </div>
        </div>
    </section>

    <section class="card">
        <div style="font-weight:700;font-size:1.05rem;margin-bottom:4px;">Gruppo Staff del Negozio</div>
        <p class="label" style="margin:0 0 14px;">Seleziona il gruppo WhatsApp (tra quelli in cui il numero collegato è presente) dove inviare le notifiche di nuove prenotazioni.</p>

        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <select id="evo-group-select" style="flex:1;min-width:220px;padding:11px 12px;border-radius:12px;border:1px solid var(--border);background:#fff;font-size:0.95rem;color:var(--text);">
                <option value="">Caricamento gruppi...</option>
            </select>
            <button type="button" class="btn btn-secondary" id="btn-reload-groups">Ricarica Gruppi</button>
        </div>

        <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
            <span id="evo-current-recipient" class="label">Attuale: —</span>
            <button type="button" class="btn btn-primary" id="btn-save-group">Salva Gruppo Staff</button>
        </div>
    </section>

    <?php if ($serverUrl !== '') : ?>
    <div style="text-align:center;">
        <a href="<?php echo esc_url($serverUrl . '/manager'); ?>" target="_blank" rel="noopener" class="label" style="text-decoration:underline;">
            Apri pannello Evolution originale (:8080/manager)
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
(() => {
    const REST_BASE = <?php echo wp_json_encode($restBase); ?>;
    const NONCE = <?php echo wp_json_encode($nonce); ?>;

    const alertEl = document.getElementById('evo-alert');
    const badgeEl = document.getElementById('evo-state-badge');
    const instEl = document.getElementById('evo-instance');
    const profEl = document.getElementById('evo-profile');
    const srvEl = document.getElementById('evo-server');
    const qrBox = document.getElementById('qr-container');
    const qrImg = document.getElementById('qr-img');
    const pairingBox = document.getElementById('pairing-container');
    const pairingCodeEl = document.getElementById('pairing-code-text');
    const pairingPhoneInput = document.getElementById('evo-pairing-phone');
    const groupSelect = document.getElementById('evo-group-select');
    const currentRecEl = document.getElementById('evo-current-recipient');

    let pollTimer = null;

    function showMsg(text, isErr = false) {
        alertEl.textContent = text;
        alertEl.className = 'msg is-visible ' + (isErr ? 'is-err' : 'is-ok');
    }

    function clearMsg() {
        alertEl.className = 'msg';
    }

    async function api(path, method = 'GET', body = null) {
        const opts = {
            method,
            headers: {
                'X-WP-Nonce': NONCE,
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin'
        };
        if (body) opts.body = JSON.stringify(body);
        const res = await fetch(REST_BASE + path, opts);
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.ok === false) {
            throw new Error(data.message || 'Errore richiesta');
        }
        return data.data || data;
    }

    function renderState(data) {
        instEl.textContent = data.instance_name || '—';
        srvEl.textContent = data.server_url || '—';

        const info = data.instance_info || {};
        const phone = (info.owner_jid || '').replace(/@.*$/, '');
        const prof = [info.profile_name, phone ? '+' + phone : ''].filter(Boolean).join(' · ');
        profEl.textContent = prof || 'Non connesso';

        const st = (data.state || 'close').toLowerCase();
        if (st === 'open') {
            badgeEl.className = 'badge is-open';
            badgeEl.textContent = '● Connessa (open)';
            qrBox.style.display = 'none';
            pairingBox.style.display = 'none';
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
                loadGroups();
            }
        } else if (st === 'connecting') {
            badgeEl.className = 'badge is-connecting';
            badgeEl.textContent = '◐ In connessione...';
        } else {
            badgeEl.className = 'badge is-close';
            badgeEl.textContent = '○ Disconnessa (' + st + ')';
        }
    }

    async function loadGroups() {
        groupSelect.innerHTML = '<option value="">Caricamento gruppi...</option>';
        try {
            const data = await api('/groups');
            const groups = data.groups || [];
            const current = data.current_recipient || '';
            currentRecEl.textContent = 'Attuale: ' + (current || 'Nessuno');

            groupSelect.innerHTML = '';
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = groups.length ? '-- Seleziona un gruppo WhatsApp --' : '-- Nessun gruppo trovato --';
            groupSelect.appendChild(emptyOpt);

            let matched = false;
            groups.forEach((g) => {
                const opt = document.createElement('option');
                opt.value = g.id;
                opt.textContent = g.subject + (g.size ? ' (' + g.size + ' membri)' : '');
                if (g.id === current) {
                    opt.selected = true;
                    matched = true;
                }
                groupSelect.appendChild(opt);
            });

            if (current && !matched) {
                const curOpt = document.createElement('option');
                curOpt.value = current;
                curOpt.textContent = 'Attuale personalizzato: ' + current;
                curOpt.selected = true;
                groupSelect.appendChild(curOpt);
            }
        } catch (err) {
            groupSelect.innerHTML = '<option value="">Connetti WhatsApp per vedere i gruppi</option>';
        }
    }

    async function loadStatus(silent = false) {
        if (!silent) clearMsg();
        try {
            const data = await api('/status');
            renderState(data);
        } catch (err) {
            badgeEl.className = 'badge is-close';
            badgeEl.textContent = 'Errore connessione';
            if (!silent) showMsg(err.message, true);
        }
    }

    async function runAction(action, btn, confirmText = '') {
        if (confirmText && !window.confirm(confirmText)) return;
        clearMsg();
        const prevText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Attendere...';
        try {
            const res = await api('/action', 'POST', { action });
            if (action === 'connect' || action === 'change_number') {
                const b64 = res.result?.base64 || '';
                if (b64) {
                    qrImg.src = b64.startsWith('data:') ? b64 : 'data:image/png;base64,' + b64;
                    qrBox.style.display = 'block';
                    if (action === 'change_number') {
                        showMsg('Numero precedente scollegato. Inquadra il nuovo QR Code con il nuovo telefono.');
                    }
                    if (!pollTimer) {
                        pollTimer = setInterval(() => loadStatus(true), 4000);
                    }
                } else {
                    showMsg('Istanza già connessa o nessun QR disponibile.');
                    await loadStatus(true);
                }
            } else if (action === 'test') {
                showMsg(res.message || 'Messaggio di test inviato!');
            } else if (action === 'restart') {
                showMsg('Istanza riavviata!');
                setTimeout(() => loadStatus(true), 1500);
            } else if (action === 'logout') {
                showMsg('Sessione WhatsApp disconnessa.');
                await loadStatus(true);
            }
        } catch (err) {
            showMsg(err.message, true);
        } finally {
            btn.disabled = false;
            btn.textContent = prevText;
        }
    }

    document.getElementById('btn-refresh').addEventListener('click', () => loadStatus());
    document.getElementById('btn-qr').addEventListener('click', (e) => runAction('connect', e.currentTarget));
    document.getElementById('btn-change-number').addEventListener('click', (e) => runAction('change_number', e.currentTarget, 'Vuoi scollegare il numero attuale e generare un nuovo QR Code per collegare un altro telefono?'));
    document.getElementById('btn-pairing-code').addEventListener('click', async (e) => {
        const phone = (pairingPhoneInput.value || '').trim();
        if (!phone) {
            showMsg('Inserisci il numero di telefono WhatsApp da collegare.', true);
            return;
        }
        if (!window.confirm('Generare il codice a 8 cifre per il numero ' + phone + '? (Se un altro numero è già collegato, verrà scollegato)')) {
            return;
        }
        const btn = e.currentTarget;
        clearMsg();
        const prevText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Generazione...';
        try {
            const res = await api('/action', 'POST', { action: 'pairing_code', phone, logout_first: true });
            const code = res.result?.pairingCode || res.result?.code || '';
            if (code) {
                pairingCodeEl.textContent = code;
                pairingBox.style.display = 'block';
                qrBox.style.display = 'none';
                showMsg('Codice generato! Inseriscilo su WhatsApp → Dispositivi collegati → Collega con numero di telefono.');
                if (!pollTimer) {
                    pollTimer = setInterval(() => loadStatus(true), 4000);
                }
            } else {
                showMsg('Nessun codice di abbinamento ricevuto da Evolution API.', true);
            }
        } catch (err) {
            showMsg(err.message, true);
        } finally {
            btn.disabled = false;
            btn.textContent = prevText;
        }
    });
    document.getElementById('btn-test').addEventListener('click', (e) => runAction('test', e.currentTarget));
    document.getElementById('btn-restart').addEventListener('click', (e) => runAction('restart', e.currentTarget));
    document.getElementById('btn-logout').addEventListener('click', (e) => runAction('logout', e.currentTarget, 'Vuoi davvero disconnettere WhatsApp da questa istanza?'));
    document.getElementById('btn-reload-groups').addEventListener('click', () => loadGroups());
    document.getElementById('btn-save-group').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const val = groupSelect.value;
        if (!val) {
            showMsg('Seleziona un gruppo dal menù a tendina.', true);
            return;
        }
        clearMsg();
        const prevText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Salvataggio...';
        try {
            const res = await api('/team-recipient', 'POST', { recipient: val });
            currentRecEl.textContent = 'Attuale: ' + (res.recipient || val);
            showMsg(res.message || 'Gruppo staff salvato!');
        } catch (err) {
            showMsg(err.message, true);
        } finally {
            btn.disabled = false;
            btn.textContent = prevText;
        }
    });

    loadStatus().then(() => loadGroups());
})();
</script>
</body>
</html>
