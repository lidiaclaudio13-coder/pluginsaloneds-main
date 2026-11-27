11. assets/js/modules/shop-manage.js

'use strict';

import { apiFetch, showToast } from '../app.js?ver=3.5.0';
import { escapeHtml, formatEuro, formatPrice } from '../utils.js?ver=3.5.0';

const MAX_FEATURED_SERVICES = 3;

function formatServicePrice(price, priceMax, pricePerGram) {
    return formatPrice(price, priceMax, pricePerGram, { gramPrefix: 'al grammo ' });
}

export function renderShopManageView(viewport) {
    let activeSubTab = 'services'; // 'services' | 'calendar' | 'rules'
    let services = [];
    let closures = [];
    let settings = {
        require_approval: true,
        min_notice_hours: 2,
        cancel_limit_hours: 24,
        slot_step_min: 15
    };
    let isLoading = true;
    let showServiceForm = false;
    let editingService = null;
    let selectedPhotoFile = null;
    let photoPreviewUrl = '';
    let existingImageUrl = '';

    function getFeaturedCount(excludeId = null) {
        return services.filter((item) => Boolean(item.is_featured) && item.id !== excludeId).length;
    }

    function resetServicePhotoState(srv = null) {
        if (photoPreviewUrl && photoPreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(photoPreviewUrl);
        }
        selectedPhotoFile = null;
        photoPreviewUrl = '';
        existingImageUrl = srv?.image_url ? String(srv.image_url) : '';
    }

    async function loadAllData() {
        isLoading = true;
        render();
        try {
            const [srvRes, cloRes, setRes] = await Promise.all([
                apiFetch('services'),
                apiFetch('shop/closures'),
                apiFetch('shop/settings')
            ]);
            services = srvRes.ok && Array.isArray(srvRes.data) ? srvRes.data : [];
            closures = cloRes.ok && Array.isArray(cloRes.data) ? cloRes.data : [];
            if (setRes.ok && setRes.data) {
                settings = { ...settings, ...setRes.data };
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            isLoading = false;
            render();
        }
    }

    function openCreateService() {
        editingService = null;
        resetServicePhotoState(null);
        showServiceForm = true;
        render();
    }

    function openEditService(srv) {
        editingService = srv;
        resetServicePhotoState(srv);
        showServiceForm = true;
        render();
    }

    function closeServiceForm() {
        showServiceForm = false;
        editingService = null;
        resetServicePhotoState(null);
        render();
    }

    function renderServicesTab() {
        const s = editingService || {
            name: '',
            description: '',
            image_url: '',
            duration_min: 45,
            buffer_min: 0,
            price: '',
            price_max: '',
            price_per_gram: '',
            is_featured: false,
            is_active: true
        };

        const activePreview = photoPreviewUrl || existingImageUrl;
        const featuredCount = getFeaturedCount();

        return `
            <section class="cba-card">
                <div class="cba-row-between">
                    <div>
                        <h3 class="cba-section-heading">Servizi del Salone</h3>
                        <p class="cba-card__desc">
                            Aggiungi o modifica i trattamenti prenotabili • <strong>${featuredCount}/${MAX_FEATURED_SERVICES} in evidenza</strong> nelle card home.
                        </p>
                    </div>
                    <button type="button" id="cba-toggle-srv-form" class="cba-btn cba-btn--sm">
                        ${showServiceForm ? 'Chiudi' : '+ Nuovo Servizio'}
                    </button>
                </div>

                ${showServiceForm ? `
                    <form id="cba-service-form" class="cba-form" style="margin-top:16px;padding-top:16px;border-top:1px solid var(--cba-border);" novalidate>
                        <div class="cba-field">
                            <label class="cba-label" for="srv-name">Nome Servizio *</label>
                            <input id="srv-name" name="name" type="text" class="cba-input" placeholder="es. Piega Glamour Signature" value="${escapeHtml(s.name)}" required>
                        </div>

                        <div class="cba-grid-2">
                            <div class="cba-field">
                                <label class="cba-label" for="srv-dur">Durata (min) *</label>
                                <input id="srv-dur" name="duration_min" type="number" min="5" step="5" class="cba-input" value="${escapeHtml(s.duration_min)}" required>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="srv-buf">Pausa/Buffer</label>
                                <input id="srv-buf" name="buffer_min" type="number" min="0" step="5" class="cba-input" value="${escapeHtml(s.buffer_min)}">
                            </div>
                        </div>

                        <div class="cba-grid-2">
                            <div class="cba-field">
                                <label class="cba-label" for="srv-price">A partire da (€) *</label>
                                <input id="srv-price" name="price" type="number" min="0" step="0.50" class="cba-input" placeholder="35.00" value="${escapeHtml(s.price)}">
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="srv-price-max">Prezzo fino a (€) (opzionale)</label>
                                <input id="srv-price-max" name="price_max" type="number" min="0" step="0.50" class="cba-input" placeholder="Lascia vuoto se fisso" value="${escapeHtml(s.price_max ?? '')}">
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="srv-price-per-gram">Prezzo al grammo (€) (opzionale)</label>
                                <input id="srv-price-per-gram" name="price_per_gram" type="number" min="0" step="0.50" class="cba-input" placeholder="es. 0.50" value="${escapeHtml(s.price_per_gram ?? '')}">
                            </div>
                        </div>

                        <div class="cba-field">
                            <label class="cba-label" for="srv-desc">Descrizione breve (opzionale)</label>
                            <input id="srv-desc" name="description" type="text" class="cba-input" placeholder="Dettagli visibili alla cliente" value="${escapeHtml(s.description)}">
                        </div>

                        <div class="cba-field">
                            <span class="cba-label">Foto del servizio</span>
                            <input id="srv-photo-input" type="file" accept="image/*" style="display:none;">
                            <div class="cba-row-actions">
                                <label for="srv-photo-input" class="cba-btn cba-btn--secondary cba-btn--sm" style="cursor:pointer;">
                                    <span class="material-symbols-outlined" style="font-size:16px;">add_photo_alternate</span>
                                    <span>Foto da allegare</span>
                                </label>
                                ${activePreview ? `
                                    <button type="button" id="cba-remove-photo" class="cba-btn cba-btn--danger cba-btn--sm">
                                        Rimuovi foto
                                    </button>
                                ` : ''}
                            </div>
                            ${activePreview ? `
                                <div style="margin-top:8px;">
                                    <img src="${escapeHtml(activePreview)}" alt="Anteprima foto servizio" style="width:100%;max-width:220px;aspect-ratio:4/3;object-fit:cover;border-radius:var(--cba-radius-input);border:1px solid var(--cba-border);">
                                </div>
                            ` : ''}
                        </div>

                        <label class="cba-checkbox-row">
                            <input type="checkbox" name="is_featured" ${s.is_featured ? 'checked' : ''}>
                            <span>In evidenza nelle 3 card della home (max ${MAX_FEATURED_SERVICES})</span>
                        </label>

                        <label class="cba-checkbox-row">
                            <input type="checkbox" name="is_active" ${s.is_active ? 'checked' : ''}>
                            <span>Servizio attivo e prenotabile online</span>
                        </label>

                        <button type="submit" class="cba-btn" id="cba-srv-submit">
                            ${editingService ? 'Salva Modifiche' : 'Salva Servizio'}
                        </button>
                    </form>
                ` : ''}
            </section>

            <div class="cba-list">
                ${isLoading ? `
                    <div class="cba-card"><div class="cba-skeleton cba-skeleton--title"></div><div class="cba-skeleton cba-skeleton--text"></div></div>
                ` : services.length === 0 ? `
                    <div class="cba-card">
                        <p class="cba-card__desc">Nessun servizio inserito. Clicca su <strong>+ Nuovo Servizio</strong> per aggiungere il primo trattamento di prova.</p>
                    </div>
                ` : services.map((item) => {
                    const isFeatured = Boolean(item.is_featured);
                    return `
                        <article class="cba-card">
                            <div class="cba-row-between" style="align-items:flex-start;">
                                <div style="flex:1;min-width:0;">
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px;">
                                        ${isFeatured ? `<span class="cba-pill">In evidenza</span>` : ''}
                                        ${!item.is_active ? `<span class="cba-pill cba-pill--warn">Nascosto</span>` : ''}
                                    </div>
                                    <strong>${escapeHtml(item.name)}</strong>
                                    <div class="cba-card__desc">
                                        ${item.duration_min} min${item.buffer_min > 0 ? ` (+${item.buffer_min} min buffer)` : ''} • <strong>${escapeHtml(formatServicePrice(item.price, item.price_max, item.price_per_gram))}</strong>
                                    </div>
                                    ${item.description ? `<div class="cba-card__desc" style="margin-top:4px;">${escapeHtml(item.description)}</div>` : ''}
                                </div>
                                ${item.image_url ? `
                                    <img src="${escapeHtml(item.image_url)}" alt="${escapeHtml(item.name)}" style="width:68px;height:68px;object-fit:cover;border-radius:var(--cba-radius-input);border:1px solid var(--cba-border);flex-shrink:0;">
                                ` : ''}
                            </div>

                            <div class="cba-row-actions" style="margin-top:12px;">
                                <button type="button" class="cba-btn ${isFeatured ? '' : 'cba-btn--secondary'} cba-btn--sm cba-srv-featured" data-id="${item.id}" data-featured="${isFeatured ? '1' : '0'}">
                                    ${isFeatured ? 'In evidenza ✓' : 'Metti in evidenza'}
                                </button>
                                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm cba-srv-edit" data-id="${item.id}">
                                    Modifica
                                </button>
                                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm cba-srv-toggle" data-id="${item.id}" data-active="${item.is_active ? '1' : '0'}">
                                    ${item.is_active ? 'Disattiva' : 'Attiva'}
                                </button>
                                <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-srv-del" data-id="${item.id}">
                                    Elimina
                                </button>
                            </div>
                        </article>
                    `;
                }).join('')}
            </div>
        `;
    }

    function renderCalendarTab() {
        return `
            <section class="cba-card">
                <h3 class="cba-section-heading">Chiusure Straordinarie & Ferie</h3>
                <p class="cba-card__desc" style="margin-top:4px;">Comunica festività, ferie del salone o giorni di chiusura eccezionali.</p>

                <form id="cba-closure-form" class="cba-form" style="margin-top:14px;" novalidate>
                    <div class="cba-grid-2">
                        <div class="cba-field">
                            <label class="cba-label" for="clo-from">Dal giorno *</label>
                            <input id="clo-from" name="date_from" type="date" class="cba-input" required>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="clo-to">Al giorno (opzionale)</label>
                            <input id="clo-to" name="date_to" type="date" class="cba-input">
                        </div>
                    </div>
                    <div class="cba-field">
                        <label class="cba-label" for="clo-note">Motivo / Messaggio</label>
                        <input id="clo-note" name="note" type="text" class="cba-input" placeholder="es. Ferie estive, Festività patronale">
                    </div>
                    <button type="submit" class="cba-btn" id="cba-clo-submit">Aggiungi Chiusura</button>
                </form>
            </section>

            <div class="cba-list">
                ${closures.length === 0 ? `
                    <div class="cba-card"><p class="cba-card__desc">Nessuna chiusura straordinaria programmata.</p></div>
                ` : closures.map((c) => `
                    <article class="cba-card cba-row-between">
                        <div>
                            <strong>${escapeHtml(c.note || 'Chiusura salone')}</strong>
                            <div class="cba-card__desc">
                                ${c.date_from === c.date_to ? escapeHtml(c.date_from) : `Dal ${escapeHtml(c.date_from)} al ${escapeHtml(c.date_to)}`}
                            </div>
                        </div>
                        <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-clo-del" data-id="${c.id}">
                            Rimuovi
                        </button>
                    </article>
                `).join('')}
            </div>
        `;
    }

    function renderRulesTab() {
        return `
            <section class="cba-card">
                <h3 class="cba-section-heading">Regole di Prenotazione</h3>
                <p class="cba-card__desc" style="margin-top:4px;">Configura come vengono gestite le richieste delle clienti.</p>

                <form id="cba-rules-form" class="cba-form" style="margin-top:14px;" novalidate>
                    <label class="cba-checkbox-row">
                        <input type="checkbox" name="require_approval" ${settings.require_approval ? 'checked' : ''}>
                        <span><strong>Conferma manuale:</strong> le prenotazioni arrivano in Home come richieste da approvare</span>
                    </label>

                    <div class="cba-grid-2">
                        <div class="cba-field">
                            <label class="cba-label" for="rule-notice">Preavviso minimo (ore)</label>
                            <input id="rule-notice" name="min_notice_hours" type="number" min="0" max="72" class="cba-input" value="${escapeHtml(settings.min_notice_hours)}">
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="rule-cancel">Limite disdetta cliente (ore)</label>
                            <input id="rule-cancel" name="cancel_limit_hours" type="number" min="0" max="168" class="cba-input" value="${escapeHtml(settings.cancel_limit_hours)}">
                        </div>
                    </div>

                    <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--cba-border);">
                        <h4 class="cba-card__title" style="font-size:1.05rem;">🔔 Notifiche WhatsApp Salone &amp; Clienti</h4>
                        <p class="cba-card__desc" style="margin-top:4px;">
                            Invia le nuove prenotazioni al Gruppo WhatsApp del Salone e notifica in tempo reale la cliente all'accettazione, rifiuto o modifica dell'appuntamento.
                        </p>

                        <label class="cba-checkbox-row" style="margin-top:12px;">
                            <input type="checkbox" id="rule-wa-enabled" name="whatsapp_enabled" ${Boolean(settings.whatsapp_enabled || settings.ultramsg_enabled) ? 'checked' : ''}>
                            <span><strong>Abilita Notifiche WhatsApp Automatiche</strong></span>
                        </label>

                        <div id="cba-wa-details-box" style="margin-top:14px;display:${Boolean(settings.whatsapp_enabled || settings.ultramsg_enabled) ? 'block' : 'none'};">
                            <div class="cba-field">
                                <label class="cba-label" for="rule-wa-provider">Provider WhatsApp</label>
                                <select id="rule-wa-provider" name="whatsapp_provider" class="cba-input">
                                    <option value="evolution" ${(settings.whatsapp_provider || 'evolution') === 'evolution' ? 'selected' : ''}>Evolution API (Consigliato / Self-Hosted)</option>
                                    <option value="greenapi" ${settings.whatsapp_provider === 'greenapi' ? 'selected' : ''}>Green-API (Cloud)</option>
                                    <option value="ultramsg" ${settings.whatsapp_provider === 'ultramsg' ? 'selected' : ''}>UltraMsg (Cloud)</option>
                                </select>
                            </div>

                            <!-- Campi Evolution API -->
                            <div id="cba-wa-fields-evolution" style="display:${(settings.whatsapp_provider || 'evolution') === 'evolution' ? 'block' : 'none'};margin-top:12px;">
                                <div class="cba-field">
                                    <label class="cba-label" for="rule-evo-url">URL Server Evolution API</label>
                                    <input id="rule-evo-url" name="evolution_server_url" type="url" class="cba-input" placeholder="es. https://wa.dublestyle.it oppure http://IP_VPS:8080" value="${escapeHtml(settings.evolution_server_url || '')}">
                                </div>
                                <div class="cba-grid-2" style="margin-top:10px;">
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-evo-inst">Nome Istanza</label>
                                        <input id="rule-evo-inst" name="evolution_instance_name" type="text" class="cba-input" placeholder="es. dublestyle" value="${escapeHtml(settings.evolution_instance_name || '')}">
                                    </div>
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-evo-key">API Key</label>
                                        <input id="rule-evo-key" name="evolution_api_key" type="password" class="cba-input" placeholder="Chiave API segreta" value="${escapeHtml(settings.evolution_api_key || '')}">
                                    </div>
                                </div>
                            </div>

                            <!-- Campi Green-API -->
                            <div id="cba-wa-fields-greenapi" style="display:${settings.whatsapp_provider === 'greenapi' ? 'block' : 'none'};margin-top:12px;">
                                <div class="cba-grid-2">
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-green-inst">Id Instance</label>
                                        <input id="rule-green-inst" name="greenapi_instance_id" type="text" class="cba-input" placeholder="es. 1101234567" value="${escapeHtml(settings.greenapi_instance_id || '')}">
                                    </div>
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-green-tok">API Token</label>
                                        <input id="rule-green-tok" name="greenapi_api_token" type="password" class="cba-input" placeholder="Token Green-API" value="${escapeHtml(settings.greenapi_api_token || '')}">
                                    </div>
                                </div>
                            </div>

                            <!-- Campi UltraMsg -->
                            <div id="cba-wa-fields-ultramsg" style="display:${settings.whatsapp_provider === 'ultramsg' ? 'block' : 'none'};margin-top:12px;">
                                <div class="cba-grid-2">
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-um-inst">Instance ID</label>
                                        <input id="rule-um-inst" name="ultramsg_instance_id" type="text" class="cba-input" placeholder="es. instance12345" value="${escapeHtml(settings.ultramsg_instance_id || '')}">
                                    </div>
                                    <div class="cba-field">
                                        <label class="cba-label" for="rule-um-tok">Token API</label>
                                        <input id="rule-um-tok" name="ultramsg_token" type="password" class="cba-input" placeholder="Token UltraMsg" value="${escapeHtml(settings.ultramsg_token || '')}">
                                    </div>
                                </div>
                            </div>

                            <div class="cba-field" style="margin-top:12px;">
                                <label class="cba-label" for="rule-wa-rec">ID Gruppo WhatsApp Salone (o Telefono Titolare)</label>
                                <input id="rule-wa-rec" name="whatsapp_team_recipient" type="text" class="cba-input" placeholder="es. 120363024888888888@g.us oppure 393511234567" value="${escapeHtml(settings.whatsapp_team_recipient || settings.ultramsg_team_recipient || '')}">
                                <p class="cba-card__desc" style="font-size:0.78rem;margin-top:4px;">
                                    Incolla l'ID del gruppo WhatsApp creato per il team (es. <code>120363xxxxxx@g.us</code>) o il numero di cellulare per ricevere gli avvisi delle nuove prenotazioni.
                                </p>
                            </div>

                            <div style="margin-top:12px;">
                                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-wa-test-btn">
                                    ⚡ Testa Connessione &amp; Invia Prova
                                </button>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--cba-border);">
                        <h4 class="cba-card__title" style="font-size:1.05rem;">📣 Marketing &amp; Social Ads (Meta Pixel / Pubblici Simili)</h4>
                        <p class="cba-card__desc" style="margin-top:4px;">
                            Raccogli le conversioni dal sito e dall'app per creare Pubblici Simili (Lookalike) su Instagram e Facebook e trovare nuove clienti nella tua zona.
                        </p>

                        <div class="cba-grid-2" style="margin-top:12px;">
                            <div class="cba-field">
                                <label class="cba-label" for="rule-meta-pixel">Meta Pixel ID (Facebook / Instagram)</label>
                                <input id="rule-meta-pixel" name="meta_pixel_id" type="text" inputmode="numeric" class="cba-input" placeholder="es. 123456789012345" value="${escapeHtml(settings.meta_pixel_id || '')}">
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="rule-marketing-city">Città di riferimento Ads</label>
                                <input id="rule-marketing-city" name="marketing_city" type="text" class="cba-input" placeholder="es. Corato" value="${escapeHtml(settings.marketing_city || 'Corato')}">
                            </div>
                        </div>
                        <div class="cba-field" style="margin-top:10px;">
                            <label class="cba-label" for="rule-meta-capi">Conversions API Token (opzionale, consigliato per iPhone/iOS)</label>
                            <input id="rule-meta-capi" name="meta_capi_token" type="password" class="cba-input" placeholder="Token EAA... da Gestione Eventi Meta" value="${escapeHtml(settings.meta_capi_token || '')}">
                        </div>
                    </div>

                    <button type="submit" class="cba-btn" id="cba-rules-submit" style="margin-top:16px;">Salva Regole &amp; Marketing</button>
                </form>
            </section>

            <section class="cba-card" style="margin-top:14px;">
                <div class="cba-row-between" style="flex-wrap:wrap;gap:10px;">
                    <div>
                        <h3 class="cba-card__title" style="margin:0;">📊 Dati per Sponsorizzate &amp; Pubblico Simile</h3>
                        <p class="cba-card__desc" style="margin-top:4px;">Scopri i trattamenti più richiesti ed esporta la lista clienti con consenso GDPR per Meta Ads.</p>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <select id="cba-mkt-period" class="cba-input" style="width:auto;padding:7px 10px;font-size:0.85rem;">
                            <option value="this_month">Questo mese</option>
                            <option value="last_month">Mese scorso</option>
                            <option value="all" selected>Tutto lo storico</option>
                        </select>
                        <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-mkt-refresh">Aggiorna Dati</button>
                        <button type="button" class="cba-btn cba-btn--sm" id="cba-mkt-export-csv">Esporta CSV Meta Ads</button>
                    </div>
                </div>
                <div id="cba-mkt-insights-box" style="margin-top:14px;">
                    <p class="cba-card__desc">Premi "Aggiorna Dati" per caricare le statistiche marketing.</p>
                </div>
            </section>
        `;
    }

    function render() {
        viewport.innerHTML = `
            <section class="cba-card" style="padding:12px;">
                <div class="cba-tabs cba-tabs--3" style="margin-bottom:0;" role="tablist">
                    <button type="button" class="cba-tab ${activeSubTab === 'services' ? 'is-active' : ''}" data-subtab="services">Servizi</button>
                    <button type="button" class="cba-tab ${activeSubTab === 'calendar' ? 'is-active' : ''}" data-subtab="calendar">Calendario</button>
                    <button type="button" class="cba-tab ${activeSubTab === 'rules' ? 'is-active' : ''}" data-subtab="rules">Regole</button>
                </div>
            </section>

            ${activeSubTab === 'services' ? renderServicesTab() : activeSubTab === 'calendar' ? renderCalendarTab() : renderRulesTab()}
        `;

        // Switch sottoschede
        viewport.querySelectorAll('[data-subtab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                activeSubTab = btn.getAttribute('data-subtab') || 'services';
                showServiceForm = false;
                editingService = null;
                resetServicePhotoState(null);
                render();
            });
        });

        // Toggle form servizio
        document.getElementById('cba-toggle-srv-form')?.addEventListener('click', () => {
            if (showServiceForm) {
                closeServiceForm();
            } else {
                openCreateService();
            }
        });

        // Selezione foto da allegare
        document.getElementById('srv-photo-input')?.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            if (!file.type.startsWith('image/')) {
                showToast('Seleziona un file immagine valido.');
                e.target.value = '';
                return;
            }
            if (photoPreviewUrl && photoPreviewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(photoPreviewUrl);
            }
            selectedPhotoFile = file;
            photoPreviewUrl = URL.createObjectURL(file);
            render();
        });

        // Rimozione foto
        document.getElementById('cba-remove-photo')?.addEventListener('click', () => {
            resetServicePhotoState(null);
            render();
        });

        // Submit crea / modifica servizio
        document.getElementById('cba-service-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('cba-srv-submit');
            const fd = new FormData(e.target);
            const wantsFeatured = fd.get('is_featured') === 'on';
            const otherFeaturedCount = getFeaturedCount(editingService ? editingService.id : null);

            if (wantsFeatured && otherFeaturedCount >= MAX_FEATURED_SERVICES) {
                showToast(`Puoi selezionare al massimo ${MAX_FEATURED_SERVICES} servizi in evidenza.`);
                return;
            }

            btn.disabled = true;
            btn.textContent = 'Salvataggio...';

            try {
                let finalImageUrl = existingImageUrl;

                if (selectedPhotoFile) {
                    btn.textContent = 'Caricamento foto...';
                    const uploadData = new FormData();
                    uploadData.append('file', selectedPhotoFile);

                    const uploadRes = await apiFetch('services/upload-image', {
                        method: 'POST',
                        body: uploadData
                    });
                    finalImageUrl = uploadRes?.data?.image_url || '';
                }

                btn.textContent = 'Salvataggio...';

                const priceVal = Number(fd.get('price') || 0);
                const rawPriceMax = String(fd.get('price_max') || '').trim();
                const priceMaxVal = rawPriceMax !== '' ? Number(rawPriceMax) : null;
                const rawPricePerGram = String(fd.get('price_per_gram') || '').trim();
                const pricePerGramVal = rawPricePerGram !== '' ? Number(rawPricePerGram) : null;

                if (priceMaxVal !== null && !Number.isNaN(priceMaxVal) && priceMaxVal <= priceVal) {
                    showToast('Il prezzo massimo deve essere superiore al prezzo base.');
                    btn.disabled = false;
                    btn.textContent = editingService ? 'Salva Modifiche' : 'Salva Servizio';
                    return;
                }

                const payload = {
                    name: fd.get('name'),
                    tier: '',
                    duration_min: Number(fd.get('duration_min') || 30),
                    buffer_min: Number(fd.get('buffer_min') || 0),
                    price: priceVal,
                    price_max: priceMaxVal,
                    price_per_gram: pricePerGramVal,
                    description: fd.get('description'),
                    image_url: finalImageUrl,
                    is_featured: wantsFeatured,
                    is_active: fd.get('is_active') === 'on'
                };

                const endpoint = editingService ? `services/${editingService.id}` : 'services';
                const res = await apiFetch(endpoint, {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                if (res.ok) {
                    showToast(editingService ? 'Servizio aggiornato!' : 'Servizio aggiunto!');
                    showServiceForm = false;
                    editingService = null;
                    resetServicePhotoState(null);
                    await loadAllData();
                }
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = editingService ? 'Salva Modifiche' : 'Salva Servizio';
            }
        });

        // Toggle rapido "In evidenza" sulle card della lista
        viewport.querySelectorAll('.cba-srv-featured').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-id'));
                const currentFeatured = btn.getAttribute('data-featured') === '1';
                const nextFeatured = !currentFeatured;

                if (nextFeatured && getFeaturedCount(id) >= MAX_FEATURED_SERVICES) {
                    showToast(`Puoi selezionare al massimo ${MAX_FEATURED_SERVICES} servizi in evidenza.`);
                    return;
                }

                btn.disabled = true;
                try {
                    const res = await apiFetch(`services/${id}`, {
                        method: 'POST',
                        body: JSON.stringify({ is_featured: nextFeatured })
                    });
                    if (res.ok) {
                        showToast(nextFeatured ? 'Servizio messo in evidenza' : 'Rimosso dai servizi in evidenza');
                        await loadAllData();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                }
            });
        });

        // Azioni lista servizi
        viewport.querySelectorAll('.cba-srv-edit').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-id'));
                const found = services.find((item) => item.id === id);
                if (found) openEditService(found);
            });
        });

        viewport.querySelectorAll('.cba-srv-toggle').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-id'));
                const currentActive = btn.getAttribute('data-active') === '1';
                btn.disabled = true;
                try {
                    const res = await apiFetch(`services/${id}`, {
                        method: 'POST',
                        body: JSON.stringify({ is_active: !currentActive })
                    });
                    if (res.ok) {
                        showToast(!currentActive ? 'Servizio attivato' : 'Servizio nascosto');
                        await loadAllData();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                }
            });
        });

        viewport.querySelectorAll('.cba-srv-del').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-id'));
                if (!window.confirm('Eliminare definitivamente questo servizio?')) return;
                btn.disabled = true;
                try {
                    const res = await apiFetch(`services/${id}`, { method: 'DELETE' });
                    if (res.ok) {
                        showToast('Servizio eliminato');
                        await loadAllData();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                }
            });
        });

        // Form chiusure / ferie
        document.getElementById('cba-closure-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('cba-clo-submit');
            const fd = new FormData(e.target);

            btn.disabled = true;
            btn.textContent = 'Salvataggio...';

            try {
                const res = await apiFetch('shop/closures', {
                    method: 'POST',
                    body: JSON.stringify({
                        date_from: fd.get('date_from'),
                        date_to: fd.get('date_to'),
                        note: fd.get('note')
                    })
                });
                if (res.ok) {
                    showToast('Chiusura aggiunta al calendario!');
                    await loadAllData();
                }
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = 'Aggiungi Chiusura';
            }
        });

        viewport.querySelectorAll('.cba-clo-del').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-id'));
                btn.disabled = true;
                try {
                    const res = await apiFetch(`shop/closures/${id}`, { method: 'DELETE' });
                    if (res.ok) {
                        showToast('Chiusura rimossa');
                        await loadAllData();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                }
            });
        });

        // Toggle visibilità opzioni WhatsApp
        document.getElementById('rule-wa-enabled')?.addEventListener('change', (e) => {
            const box = document.getElementById('cba-wa-details-box');
            if (box) box.style.display = e.target.checked ? 'block' : 'none';
        });

        // Switch campi provider WhatsApp
        document.getElementById('rule-wa-provider')?.addEventListener('change', (e) => {
            const val = e.target.value;
            const evo = document.getElementById('cba-wa-fields-evolution');
            const green = document.getElementById('cba-wa-fields-greenapi');
            const um = document.getElementById('cba-wa-fields-ultramsg');
            if (evo) evo.style.display = val === 'evolution' ? 'block' : 'none';
            if (green) green.style.display = val === 'greenapi' ? 'block' : 'none';
            if (um) um.style.display = val === 'ultramsg' ? 'block' : 'none';
        });

        // Test connessione WhatsApp
        document.getElementById('cba-wa-test-btn')?.addEventListener('click', async () => {
            const btn = document.getElementById('cba-wa-test-btn');
            btn.disabled = true;
            btn.textContent = 'Verifica in corso...';
            try {
                const res = await apiFetch('shop/whatsapp-test', {
                    method: 'POST',
                    body: JSON.stringify({ send_test: true })
                });
                if (res.ok && res.data) {
                    showToast(res.data.message || 'Connessione stabilita con successo!');
                }
            } catch (err) {
                showToast(err.message || 'Errore durante il test di connessione.');
            } finally {
                btn.disabled = false;
                btn.textContent = '⚡ Testa Connessione & Invia Prova';
            }
        });

        // Form regole
        document.getElementById('cba-rules-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('cba-rules-submit');
            const fd = new FormData(e.target);

            btn.disabled = true;
            btn.textContent = 'Salvataggio...';

            try {
                const waProvider = String(fd.get('whatsapp_provider') || 'evolution');
                const waEnabled = fd.get('whatsapp_enabled') === 'on';

                const res = await apiFetch('shop/settings', {
                    method: 'POST',
                    body: JSON.stringify({
                        require_approval: fd.get('require_approval') === 'on',
                        min_notice_hours: Number(fd.get('min_notice_hours') || 2),
                        cancel_limit_hours: Number(fd.get('cancel_limit_hours') || 24),
                        whatsapp_enabled: waEnabled,
                        whatsapp_provider: waProvider,
                        whatsapp_team_recipient: String(fd.get('whatsapp_team_recipient') || '').trim(),
                        evolution_server_url: String(fd.get('evolution_server_url') || '').trim(),
                        evolution_instance_name: String(fd.get('evolution_instance_name') || '').trim(),
                        evolution_api_key: String(fd.get('evolution_api_key') || '').trim(),
                        greenapi_instance_id: String(fd.get('greenapi_instance_id') || '').trim(),
                        greenapi_api_token: String(fd.get('greenapi_api_token') || '').trim(),
                        ultramsg_enabled: waEnabled && waProvider === 'ultramsg',
                        ultramsg_instance_id: String(fd.get('ultramsg_instance_id') || '').trim(),
                        ultramsg_token: String(fd.get('ultramsg_token') || '').trim(),
                        ultramsg_team_recipient: String(fd.get('whatsapp_team_recipient') || '').trim(),
                        meta_pixel_id: String(fd.get('meta_pixel_id') || '').trim(),
                        meta_capi_token: String(fd.get('meta_capi_token') || '').trim(),
                        marketing_city: String(fd.get('marketing_city') || 'Corato').trim()
                    })
                });
                if (res.ok) {
                    showToast('Regole, notifiche e marketing salvati!');
                    await loadAllData();
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Salva Regole & Marketing';
            }
        });

        async function loadMarketingInsights() {
            const box = document.getElementById('cba-mkt-insights-box');
            const periodSel = document.getElementById('cba-mkt-period');
            const period = periodSel ? periodSel.value : 'all';
            if (!box) return;
            box.innerHTML = '<p class="cba-card__desc">Caricamento statistiche...</p>';
            try {
                const res = await apiFetch(`shop/marketing/insights?period=${encodeURIComponent(period)}`);
                if (!res.ok || !res.data) return;
                const d = res.data;
                const topHtml = (d.top_services || []).map((s) => `
                    <div class="cba-subcard cba-row-between" style="padding:10px 12px;">
                        <span><strong>${escapeHtml(s.name)}</strong> (${s.bookings_count} pren.)</span>
                        <strong>${formatEuro(s.total_revenue)}</strong>
                    </div>
                `).join('');

                const staffHtml = (d.staff_breakdown || []).map((st) => `
                    <div class="cba-subcard cba-row-between" style="padding:10px 12px;">
                        <span><strong>${escapeHtml(st.staff_name)}</strong> (${st.bookings_count} app.)</span>
                        <strong>${formatEuro(st.total_revenue)}</strong>
                    </div>
                `).join('');

                box.innerHTML = `
                    <div class="cba-grid-2" style="margin-bottom:12px;">
                        <div class="cba-subcard">
                            <span class="cba-card__desc">Incasso totale / Appuntamenti</span>
                            <div style="font-size:1.15rem;font-weight:700;margin-top:4px;">${formatEuro(d.total_revenue)} / ${d.total_bookings || 0}</div>
                        </div>
                        <div class="cba-subcard">
                            <span class="cba-card__desc">Spesa media / Clienti abituali</span>
                            <div style="font-size:1.15rem;font-weight:700;margin-top:4px;">${formatEuro(d.avg_ticket)} / ${d.repeat_clients}</div>
                        </div>
                    </div>
                    <div class="cba-subcard" style="margin-bottom:12px;">
                        <span class="cba-card__desc">Clienti totali / Consenso Ads:</span>
                        <strong style="margin-left:6px;">${d.total_clients} / ${d.consented_clients}</strong>
                    </div>
                    <h4 style="margin:12px 0 6px;font-size:0.92rem;">Trattamenti più richiesti</h4>
                    ${topHtml ? `<div class="cba-list">${topHtml}</div>` : '<p class="cba-card__desc">Nessun dato trattamenti nel periodo selezionato.</p>'}
                    <h4 style="margin:14px 0 6px;font-size:0.92rem;">Incassi per Operatrice</h4>
                    ${staffHtml ? `<div class="cba-list">${staffHtml}</div>` : '<p class="cba-card__desc">Nessun dato operatrice nel periodo selezionato.</p>'}
                `;
            } catch (err) {
                box.innerHTML = `<p class="cba-card__desc" style="color:#9E2A2B;">${escapeHtml(err.message)}</p>`;
            }
        }

        document.getElementById('cba-mkt-period')?.addEventListener('change', loadMarketingInsights);
        document.getElementById('cba-mkt-refresh')?.addEventListener('click', loadMarketingInsights);
        document.getElementById('cba-mkt-export-csv')?.addEventListener('click', async () => {
            const btn = document.getElementById('cba-mkt-export-csv');
            btn.disabled = true;
            btn.textContent = 'Esportazione...';
            try {
                const res = await apiFetch('shop/marketing/export-csv');
                if (res.ok && res.data) {
                    const csv = res.data.csv || '';
                    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = res.data.filename || 'meta-lookalike.csv';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    showToast('CSV per Pubblico Simile Meta scaricato!');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Esporta CSV Meta Ads';
            }
        });

        if (activeSubTab === 'rules') {
            loadMarketingInsights();
        }
    }

    loadAllData();
}
