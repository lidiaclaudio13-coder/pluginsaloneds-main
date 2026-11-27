7. assets/js/modules/clients.js

'use strict';

import { apiFetch, showToast } from '../app.js?ver=3.5.0';
import { STATUS_LABELS, createModal, escapeHtml, formatDateIt, formatPrice, getIsoDate } from '../utils.js?ver=3.5.0';

function renderAppointmentCards(items, emptyTitle, emptyDesc, actionMode = false) {
    if (!items.length) {
        return `
            <div class="cba-empty-box">
                <strong>${escapeHtml(emptyTitle)}</strong>
                <p class="cba-card__desc" style="margin-top:4px;">${escapeHtml(emptyDesc)}</p>
            </div>
        `;
    }

    return `
        <div class="cba-list">
            ${items.map((app) => {
                const statusText = STATUS_LABELS[app.status] || app.status;
                const priceText = formatPrice(app.service_price, app.service_price_max, app.service_price_per_gram);

                return `
                    <div class="cba-subcard">
                        <div class="cba-row-between">
                            <div>
                                <strong>${escapeHtml(formatDateIt(app.booking_date))} · ${escapeHtml(app.start_time)}${app.end_time ? ` – ${escapeHtml(app.end_time)}` : ''}</strong>
                                ${app.booking_code ? `<span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(app.booking_code)}</span>` : ''}
                            </div>
                            <span class="cba-appt-badge is-${escapeHtml(app.status)}">${escapeHtml(statusText)}</span>
                        </div>
                        <div class="cba-card__desc" style="margin-top:6px;">
                            💇‍♀️ <strong>${escapeHtml(app.service_name)}</strong>${priceText ? ` · ${escapeHtml(priceText)}` : ''}
                        </div>
                        <div class="cba-card__desc" style="margin-top:2px;">
                            ✂️ Operatrice: <strong>${escapeHtml(app.staff_name)}</strong>
                        </div>
                        ${app.client_note ? `<div class="cba-note-tag" style="margin-top:8px;">Nota cliente: "${escapeHtml(app.client_note)}"</div>` : ''}
                        <form class="cba-form cba-staff-note-form" data-booking-id="${app.id}" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--cba-border);">
                            <label class="cba-label" for="cba-staff-note-${app.id}" style="font-size:0.78rem;">
                                Note interne (visibili solo a Titolare e Operatrici)
                            </label>
                            <textarea
                                id="cba-staff-note-${app.id}"
                                name="staff_note"
                                rows="2"
                                class="cba-input"
                                placeholder="Es. formula colore, miscela, preferenze, note tecniche..."
                                style="font-size:0.88rem;padding:8px 10px;"
                            >${escapeHtml(app.staff_note || '')}</textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:6px;">
                                ${actionMode === true ? `
                                    <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-delete-history-booking-btn" data-booking-id="${app.id}">Elimina</button>
                                ` : actionMode === 'upcoming' ? `
                                    <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm cba-move-booking-btn" data-booking-id="${app.id}">Sposta</button>
                                ` : '<span></span>'}
                                <button type="submit" class="cba-btn cba-btn--secondary cba-btn--sm">Salva nota</button>
                            </div>
                        </form>
                    </div>
                `;
            }).join('')}
        </div>
    `;
}

function renderBookingFormHtml(mode, catalogServices, staffMembers) {
    const isFuture = mode === 'future';
    const prefix = isFuture ? 'fb' : 'pb';
    const formId = isFuture ? 'cba-future-booking-form' : 'cba-past-booking-form';
    const staffOptions = staffMembers.map((m) => {
        const name = [m.first_name, m.last_name].filter(Boolean).join(' ') || m.display_name || m.name;
        return `<option value="${Number(m.id)}">${escapeHtml(name)}</option>`;
    }).join('');

    return `
        <form id="${formId}" class="cba-form" style="margin:14px 0 18px;padding:14px;border:1px solid var(--cba-border);border-radius:12px;background:#FAF8F4;" novalidate>
            <div class="cba-field">
                <label class="cba-label" for="${prefix}-service">Trattamento *</label>
                <select id="${prefix}-service" name="service_id" class="cba-input" required>
                    ${isFuture ? '<option value="">Seleziona trattamento...</option>' : ''}
                    ${catalogServices.length === 0 && !isFuture
                        ? '<option value="">Nessun servizio in listino</option>'
                        : catalogServices.map((s) => `<option value="${Number(s.id)}">${escapeHtml(s.name)}${isFuture ? '' : ` (${Number(s.duration_min || 30)} min)`}</option>`).join('')}
                </select>
            </div>
            <div class="cba-field">
                <label class="cba-label" for="${prefix}-staff">Operatrice</label>
                <select id="${prefix}-staff" name="staff_id" class="cba-input">
                    <option value="0">${isFuture ? 'Prima disponibile' : 'Non specificata'}</option>
                    ${staffOptions}
                </select>
            </div>
            <div class="cba-grid-2">
                <div class="cba-field">
                    <label class="cba-label" for="${prefix}-date">Data *</label>
                    <input id="${prefix}-date" name="booking_date" type="date" class="cba-input" ${isFuture ? `value="${getIsoDate(0)}"` : ''} required>
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="${prefix}-time">Orario *</label>
                    <input id="${prefix}-time" name="start_time" type="time" class="cba-input" value="10:00" required>
                </div>
            </div>
            <div class="cba-field">
                <label class="cba-label" for="${prefix}-note">Note interne (opzionale)</label>
                <textarea id="${prefix}-note" name="staff_note" rows="2" class="cba-input" placeholder="Es. formula colore, preferenze..."></textarea>
            </div>
            ${isFuture ? `
                <div class="cba-field">
                    <label class="cba-checkbox">
                        <input type="checkbox" name="notify_client" value="1" checked>
                        <span>Invia conferma su WhatsApp e Push</span>
                    </label>
                </div>
            ` : ''}
            <button type="submit" id="cba-${prefix}-submit" class="cba-btn cba-btn--sm">
                ${isFuture ? 'Fissa Appuntamento' : 'Salva nello Storico'}
            </button>
        </form>
    `;
}

function openRescheduleModal(app, staffMembers, onSaved) {
    const staffOptions = staffMembers.map((st) => `
        <option value="${st.id}" ${Number(app.staff_id) === Number(st.id) ? 'selected' : ''}>${escapeHtml(st.display_name || st.name)}</option>
    `).join('');

    const { close } = createModal(`
        <div class="cba-modal-card" style="max-width:440px;width:92%;">
            <h3 class="cba-card__title" style="margin:0 0 4px;">Sposta Appuntamento</h3>
            <p class="cba-card__desc" style="margin:0 0 14px;">
                <strong>${escapeHtml(app.service_name)}</strong> ${app.booking_code ? `(${escapeHtml(app.booking_code)})` : ''}
            </p>
            <form class="cba-form" id="cba-reschedule-modal-form">
                <div class="cba-grid-2">
                    <div class="cba-field">
                        <label class="cba-label" for="rs-date">Nuova data *</label>
                        <input id="rs-date" name="booking_date" type="date" class="cba-input" value="${escapeHtml(app.booking_date || '')}" required>
                    </div>
                    <div class="cba-field">
                        <label class="cba-label" for="rs-time">Nuovo orario *</label>
                        <input id="rs-time" name="start_time" type="time" class="cba-input" value="${escapeHtml(app.start_time || '10:00')}" required>
                    </div>
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="rs-staff">Operatrice</label>
                    <select id="rs-staff" name="staff_id" class="cba-input">
                        <option value="0">Mantieni attuale (${escapeHtml(app.staff_name || 'Staff')})</option>
                        ${staffOptions}
                    </select>
                </div>
                <div class="cba-field">
                    <label class="cba-checkbox">
                        <input type="checkbox" name="notify_client" value="1" checked>
                        <span>Avvisa la cliente su WhatsApp e Push</span>
                    </label>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
                    <button type="button" class="cba-btn cba-btn--ghost" id="cba-rs-cancel">Annulla</button>
                    <button type="submit" class="cba-btn" id="cba-rs-save">Conferma Spostamento</button>
                </div>
            </form>
        </div>
    `);

    document.getElementById('cba-rs-cancel')?.addEventListener('click', close);
    document.getElementById('cba-reschedule-modal-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        const saveBtn = document.getElementById('cba-rs-save');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Salvataggio...';
        try {
            const res = await apiFetch(`bookings/${app.id}/reschedule`, {
                method: 'POST',
                body: JSON.stringify({
                    booking_date: String(fd.get('booking_date') || '').trim(),
                    start_time: String(fd.get('start_time') || '').trim(),
                    staff_id: Number(fd.get('staff_id') || 0),
                    notify_client: Boolean(fd.get('notify_client'))
                })
            });
            if (res.ok) {
                showToast('Appuntamento spostato!');
                close();
                await onSaved();
            }
        } catch (err) {
            showToast(err.message);
            saveBtn.disabled = false;
            saveBtn.textContent = 'Conferma Spostamento';
        }
    });
}

function openWhatsAppOverlay(client, fullName) {
    const { close } = createModal(`
        <div class="cba-modal-card" style="max-width:460px;width:92%;">
            <h3 class="cba-card__title" style="margin:0 0 4px;">Invia messaggio WhatsApp</h3>
            <p class="cba-card__desc" style="margin:0 0 14px;">
                A: <strong>${escapeHtml(fullName)}</strong>${client.phone ? ` (${escapeHtml(client.phone)})` : ''}
            </p>
            <form class="cba-form" id="cba-wa-overlay-form">
                <div class="cba-field">
                    <label class="cba-label" for="cba-wa-msg-input">Messaggio</label>
                    <textarea id="cba-wa-msg-input" class="cba-input" rows="4" placeholder="Scrivi qui il messaggio per la cliente..." required></textarea>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
                    <button type="button" class="cba-btn cba-btn--ghost" id="cba-wa-cancel-btn">Annulla</button>
                    <button type="submit" class="cba-btn cba-btn--wa" id="cba-wa-send-btn">Invia</button>
                </div>
            </form>
        </div>
    `);

    const input = document.getElementById('cba-wa-msg-input');
    input?.focus();
    document.getElementById('cba-wa-cancel-btn')?.addEventListener('click', close);

    document.getElementById('cba-wa-overlay-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = String(input?.value || '').trim();
        if (!message) {
            showToast('Scrivi un messaggio da inviare.');
            return;
        }
        const sendBtn = document.getElementById('cba-wa-send-btn');
        sendBtn.disabled = true;
        sendBtn.textContent = 'Invio...';
        try {
            const res = await apiFetch(`clients/${client.id}/send-whatsapp`, {
                method: 'POST',
                body: JSON.stringify({ message })
            });
            if (res.ok) {
                showToast(res.data?.message || 'Messaggio WhatsApp inviato!');
                close();
            }
        } catch (err) {
            showToast(err.message);
            sendBtn.disabled = false;
            sendBtn.textContent = 'Invia';
        }
    });
}

async function sendClientAccess(btn, clientId) {
    if (!clientId) return;
    btn.disabled = true;
    btn.textContent = 'Invio in corso...';
    try {
        const res = await apiFetch('auth/send-access', {
            method: 'POST',
            body: JSON.stringify({ client_id: clientId })
        });
        if (res.ok) showToast(res.data?.message || 'Accesso inviato su WhatsApp!');
    } catch (err) {
        showToast(err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Invia accesso';
    }
}

export function renderClientsView(viewport, state) {
    const labelPlural = state.brand?.domain_labels?.client_plural || 'Clienti';
    const labelSingular = state.brand?.domain_labels?.client_singular || 'Cliente';

    let showCreateForm = false;
    let searchQuery = '';
    let clientsList = [];
    let clientFilter = 'all';
    let isLoading = true;

    let selectedClientId = null;
    let clientDetail = null;
    let isLoadingDetail = false;
    let detailTab = 'upcoming';
    let confirmDeleteClient = false;
    let isDeletingClient = false;
    let showPastBookingForm = false;
    let showFutureBookingForm = false;
    let catalogServices = [];
    let staffMembers = [];

    async function loadClients() {
        isLoading = true;
        render();
        try {
            const queryParam = searchQuery ? `?q=${encodeURIComponent(searchQuery)}` : '';
            const res = await apiFetch(`clients${queryParam}`);
            clientsList = res.ok && Array.isArray(res.data) ? res.data : [];
        } catch (err) {
            showToast(err.message);
        } finally {
            isLoading = false;
            render();
        }
    }

    async function openClientDetail(clientId, initialTab = 'upcoming') {
        selectedClientId = clientId;
        detailTab = initialTab;
        confirmDeleteClient = false;
        isDeletingClient = false;
        showPastBookingForm = false;
        showFutureBookingForm = false;
        isLoadingDetail = true;
        clientDetail = null;
        render();

        try {
            const requests = [apiFetch(`clients/${clientId}`)];
            if (!catalogServices.length) requests.push(apiFetch('services'));
            if (!staffMembers.length) requests.push(apiFetch('staff'));

            const results = await Promise.allSettled(requests);
            if (results[0]?.status === 'fulfilled' && results[0].value?.ok) {
                clientDetail = results[0].value.data;
            }
            let idx = 1;
            if (!catalogServices.length && results[idx]) {
                if (results[idx].status === 'fulfilled' && Array.isArray(results[idx].value?.data)) {
                    catalogServices = results[idx].value.data;
                }
                idx++;
            }
            if (!staffMembers.length && results[idx]) {
                if (results[idx].status === 'fulfilled' && Array.isArray(results[idx].value?.data?.items)) {
                    staffMembers = results[idx].value.data.items;
                }
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            isLoadingDetail = false;
            render();
        }
    }

    function bindBookingSubmit(formId, btnId, endpoint, submitLabel, successMsg, targetTab, includeNotify = false) {
        document.getElementById(formId)?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!selectedClientId) return;
            const btn = document.getElementById(btnId);
            const fd = new FormData(e.currentTarget);
            const serviceId = Number(fd.get('service_id') || 0);
            const bookingDate = String(fd.get('booking_date') || '').trim();
            const startTime = String(fd.get('start_time') || '').trim();

            if (!serviceId) return showToast('Seleziona un trattamento.');
            if (!bookingDate || !startTime) return showToast('Inserisci data e orario.');

            btn.disabled = true;
            btn.textContent = 'Salvataggio...';
            try {
                const body = {
                    service_id: serviceId,
                    staff_id: Number(fd.get('staff_id') || 0),
                    booking_date: bookingDate,
                    start_time: startTime,
                    staff_note: String(fd.get('staff_note') || '').trim()
                };
                if (includeNotify) body.notify_client = Boolean(fd.get('notify_client'));

                const res = await apiFetch(`clients/${selectedClientId}/${endpoint}`, {
                    method: 'POST',
                    body: JSON.stringify(body)
                });
                if (res.ok) {
                    showToast(successMsg);
                    await openClientDetail(selectedClientId, targetTab);
                }
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = submitLabel;
            }
        });
    }

    function renderDetailView() {
        const c = clientDetail?.client || clientsList.find((item) => item.id === selectedClientId) || {};
        const upcoming = clientDetail?.upcoming || [];
        const history = clientDetail?.history || [];
        const fullName = [c.first_name, c.last_name].filter(Boolean).join(' ') || c.display_name || labelSingular;
        const initial = fullName.charAt(0).toUpperCase();
        const contactLine = [c.phone, c.email].filter(Boolean).join(' · ') || 'Nessun recapito inserito';

        viewport.innerHTML = `
            <div class="cba-dash">
                <div>
                    <button type="button" class="cba-back-btn" id="cba-back-to-clients">
                        <span class="material-symbols-outlined">arrow_back</span>
                        Torna a ${escapeHtml(labelPlural)}
                    </button>
                </div>

                <section class="cba-card">
                    <div class="cba-op-header">
                        <div class="cba-op-header__avatar">${escapeHtml(initial)}</div>
                        <div class="cba-op-header__meta">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                <span class="cba-pill ${c.status === 'invited' ? 'cba-pill--warn' : ''}">
                                    ${c.status === 'invited' ? 'Da attivare' : 'Attiva'}
                                </span>
                                ${c.client_code ? `<span class="cba-pill cba-pill--muted">${escapeHtml(c.client_code)}</span>` : ''}
                            </div>
                            <h2 class="cba-card__title" style="margin-top:8px;margin-bottom:2px;">${escapeHtml(fullName)}</h2>
                            <p class="cba-card__desc">${escapeHtml(contactLine)}</p>
                        </div>
                    </div>

                    ${c.phone || c.whatsapp_url || c.status === 'invited' ? `
                        <div class="cba-row-actions" style="margin-top:12px;">
                            ${c.status === 'invited' ? `<button type="button" class="cba-btn cba-btn--wa cba-btn--sm" id="cba-detail-send-access" data-id="${c.id}">Invia accesso</button>` : ''}
                            ${c.phone || c.whatsapp_url ? `<button type="button" class="cba-btn cba-btn--wa cba-btn--sm" id="cba-detail-whatsapp-btn">WhatsApp</button>` : ''}
                            ${c.phone ? `<a href="tel:${escapeHtml(String(c.phone).replace(/[^\d+]/g, ''))}" class="cba-btn cba-btn--secondary cba-btn--sm">Chiama</a>` : ''}
                        </div>
                    ` : ''}

                    <div class="cba-op-tabs" role="tablist">
                        <button type="button" class="cba-op-tab ${detailTab === 'upcoming' ? 'is-active' : ''}" data-client-tab="upcoming">In programma (${upcoming.length})</button>
                        <button type="button" class="cba-op-tab ${detailTab === 'history' ? 'is-active' : ''}" data-client-tab="history">Storico (${history.length})</button>
                        <button type="button" class="cba-op-tab ${detailTab === 'info' ? 'is-active' : ''}" data-client-tab="info">Info ${escapeHtml(labelSingular)}</button>
                    </div>
                </section>

                ${isLoadingDetail ? `
                    <section class="cba-card"><div class="cba-skeleton cba-skeleton--title"></div><div class="cba-skeleton cba-skeleton--text"></div></section>
                ` : detailTab === 'upcoming' ? `
                    <section class="cba-card">
                        <div class="cba-row-between" style="margin-bottom:10px;">
                            <div>
                                <h3 class="cba-card__title" style="font-size:1.1rem;">Appuntamenti in programma</h3>
                                <p class="cba-card__desc">Appuntamenti confermati o in attesa di conferma.</p>
                            </div>
                            <button type="button" id="cba-toggle-future-booking" class="cba-btn cba-btn--sm">
                                ${showFutureBookingForm ? 'Chiudi' : '+ Nuovo Appuntamento'}
                            </button>
                        </div>
                        ${showFutureBookingForm ? renderBookingFormHtml('future', catalogServices, staffMembers) : ''}
                        ${renderAppointmentCards(upcoming, 'Nessun appuntamento in programma', 'Non ci sono appuntamenti futuri per questa cliente.', 'upcoming')}
                    </section>
                ` : detailTab === 'history' ? `
                    <section class="cba-card">
                        <div class="cba-row-between" style="margin-bottom:10px;">
                            <div>
                                <h3 class="cba-card__title" style="font-size:1.1rem;">Storico appuntamenti</h3>
                                <p class="cba-card__desc">Trattamenti passati o conclusi e relative note tecniche.</p>
                            </div>
                            <button type="button" id="cba-toggle-past-booking" class="cba-btn cba-btn--sm">
                                ${showPastBookingForm ? 'Chiudi' : '+ Vecchio appuntamento'}
                            </button>
                        </div>
                        ${showPastBookingForm ? renderBookingFormHtml('past', catalogServices, staffMembers) : ''}
                        ${renderAppointmentCards(history, 'Nessuno storico disponibile', 'Gli appuntamenti passati o completati compariranno qui.', true)}
                    </section>
                ` : `
                    <section class="cba-card">
                        <h3 class="cba-card__title" style="font-size:1.1rem;margin-bottom:12px;">Anagrafica ${escapeHtml(labelSingular)}</h3>
                        <div class="cba-list">
                            ${[
                                c.client_code ? ['ID Cliente', c.client_code] : null,
                                ['Nome completo', fullName],
                                ['Telefono', c.phone || 'Non inserito'],
                                ['Email', c.email || 'Non inserita'],
                                ['Stato profilo', c.status === 'invited' ? 'Invitata (da attivare)' : c.status === 'pending_whatsapp' ? 'In attesa verifica WhatsApp' : 'Attiva'],
                                c.registered_at ? ['Registrata il', formatDateIt(c.registered_at)] : null
                            ].filter(Boolean).map(([k, v]) => `
                                <div class="cba-subcard cba-row-between">
                                    <span class="cba-card__desc">${k}</span>
                                    <strong>${escapeHtml(v)}</strong>
                                </div>
                            `).join('')}
                        </div>
                    </section>

                    <section class="cba-card cba-danger-card">
                        <h3 class="cba-card__title" style="font-size:1.05rem;color:#9E2A2B;">Elimina Cliente</h3>
                        <p class="cba-card__desc" style="margin-bottom:12px;">
                            Rimuove definitivamente la scheda di <strong>${escapeHtml(fullName)}</strong> e i suoi appuntamenti associati.
                        </p>
                        ${!confirmDeleteClient ? `
                            <button type="button" class="cba-btn cba-btn--danger-outline" id="cba-ask-delete-client">Elimina Cliente</button>
                        ` : `
                            <div class="cba-danger-confirm">
                                <p class="cba-card__desc" style="color:#9E2A2B;font-weight:600;margin-bottom:10px;">
                                    Confermi l'eliminazione definitiva di ${escapeHtml(fullName)}?
                                </p>
                                <div style="display:flex;gap:8px;">
                                    <button type="button" class="cba-btn cba-btn--danger" id="cba-confirm-delete-client" ${isDeletingClient ? 'disabled' : ''}>
                                        ${isDeletingClient ? 'Eliminazione...' : 'Sì, Elimina'}
                                    </button>
                                    <button type="button" class="cba-btn cba-btn--ghost" id="cba-cancel-delete-client" ${isDeletingClient ? 'disabled' : ''}>Annulla</button>
                                </div>
                            </div>
                        `}
                    </section>
                `}
            </div>
        `;

        document.getElementById('cba-back-to-clients')?.addEventListener('click', () => {
            selectedClientId = null;
            clientDetail = null;
            confirmDeleteClient = false;
            isDeletingClient = false;
            render();
        });

        document.getElementById('cba-detail-whatsapp-btn')?.addEventListener('click', () => openWhatsAppOverlay(c, fullName));
        document.getElementById('cba-detail-send-access')?.addEventListener('click', (e) => {
            sendClientAccess(e.currentTarget, Number(e.currentTarget.getAttribute('data-id')));
        });

        viewport.querySelectorAll('[data-client-tab]').forEach((tabBtn) => {
            tabBtn.addEventListener('click', () => {
                detailTab = tabBtn.getAttribute('data-client-tab') || 'upcoming';
                confirmDeleteClient = false;
                showPastBookingForm = false;
                render();
            });
        });

        document.getElementById('cba-toggle-future-booking')?.addEventListener('click', () => {
            showFutureBookingForm = !showFutureBookingForm;
            render();
        });
        document.getElementById('cba-toggle-past-booking')?.addEventListener('click', () => {
            showPastBookingForm = !showPastBookingForm;
            render();
        });

        bindBookingSubmit('cba-future-booking-form', 'cba-fb-submit', 'booking', 'Fissa Appuntamento', 'Appuntamento fissato!', 'upcoming', true);
        bindBookingSubmit('cba-past-booking-form', 'cba-pb-submit', 'past-booking', 'Salva nello Storico', 'Appuntamento aggiunto allo storico!', 'history', false);

        viewport.querySelectorAll('.cba-move-booking-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const bookingId = Number(btn.getAttribute('data-booking-id'));
                const app = (clientDetail?.upcoming || []).find((item) => item.id === bookingId);
                if (app) openRescheduleModal(app, staffMembers, () => openClientDetail(selectedClientId, 'upcoming'));
            });
        });

        document.getElementById('cba-ask-delete-client')?.addEventListener('click', () => { confirmDeleteClient = true; render(); });
        document.getElementById('cba-cancel-delete-client')?.addEventListener('click', () => { confirmDeleteClient = false; render(); });

        document.getElementById('cba-confirm-delete-client')?.addEventListener('click', async () => {
            if (isDeletingClient || !selectedClientId) return;
            isDeletingClient = true;
            render();
            try {
                const res = await apiFetch(`clients/${selectedClientId}/delete`, { method: 'POST' });
                if (res.ok) {
                    const deletedId = selectedClientId;
                    selectedClientId = null;
                    clientDetail = null;
                    confirmDeleteClient = false;
                    clientsList = clientsList.filter((item) => item.id !== deletedId);
                    showToast('Cliente eliminata.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                isDeletingClient = false;
                render();
            }
        });

        viewport.querySelectorAll('.cba-staff-note-form').forEach((form) => {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const bookingId = Number(form.getAttribute('data-booking-id'));
                const btn = form.querySelector('button[type="submit"]');
                const staffNote = String(form.querySelector('textarea[name="staff_note"]')?.value || '').trim();
                if (!bookingId || !btn) return;

                btn.disabled = true;
                btn.textContent = 'Salvataggio...';
                try {
                    const res = await apiFetch(`bookings/${bookingId}/staff-note`, {
                        method: 'POST',
                        body: JSON.stringify({ staff_note: staffNote })
                    });
                    if (res.ok && clientDetail) {
                        const updateList = (arr) => arr.map((item) => (
                            item.id === bookingId ? { ...item, staff_note: res.data?.staff_note ?? staffNote } : item
                        ));
                        clientDetail.upcoming = updateList(clientDetail.upcoming || []);
                        clientDetail.history = updateList(clientDetail.history || []);
                        showToast('Nota salvata!');
                    }
                } catch (err) {
                    showToast(err.message);
                } finally {
                    btn.disabled = false;
                    btn.textContent = 'Salva nota';
                }
            });
        });

        viewport.querySelectorAll('.cba-delete-history-booking-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const bookingId = Number(btn.getAttribute('data-booking-id'));
                if (!bookingId || !window.confirm('Eliminare definitivamente questo appuntamento dallo storico?')) return;
                btn.disabled = true;
                btn.textContent = 'Eliminazione...';
                try {
                    const res = await apiFetch(`bookings/${bookingId}/delete`, { method: 'POST' });
                    if (res.ok && clientDetail) {
                        clientDetail.history = (clientDetail.history || []).filter((item) => item.id !== bookingId);
                        showToast('Appuntamento eliminato dallo storico.');
                        render();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                    btn.textContent = 'Elimina';
                }
            });
        });
    }

    function render() {
        if (selectedClientId !== null) {
            renderDetailView();
            return;
        }

        const prevSearch = document.getElementById('cba-client-search');
        const wasSearchFocused = prevSearch && document.activeElement === prevSearch;
        const selectionStart = wasSearchFocused ? prevSearch.selectionStart : null;
        const selectionEnd = wasSearchFocused ? prevSearch.selectionEnd : null;

        const inactiveClients = clientsList.filter((c) => c.days_since_last_visit !== null && c.days_since_last_visit >= 60);
        const visibleClients = clientFilter === 'inactive' ? inactiveClients : clientsList;

        viewport.innerHTML = `
            <section class="cba-card">
                <div class="cba-row-between">
                    <h2 class="cba-card__title" style="margin:0;">${escapeHtml(labelPlural)}</h2>
                    <button type="button" id="cba-toggle-new-client" class="cba-btn cba-btn--sm">
                        ${showCreateForm ? 'Chiudi' : `+ Nuova ${escapeHtml(labelSingular)}`}
                    </button>
                </div>

                ${showCreateForm ? `
                    <form id="cba-quick-client-form" class="cba-form" style="margin-top:16px;padding-top:16px;border-top:1px solid var(--cba-border);" novalidate>
                        <div class="cba-grid-2">
                            <div class="cba-field">
                                <label class="cba-label" for="qc-first">Nome *</label>
                                <input id="qc-first" name="first_name" type="text" class="cba-input" required>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="qc-last">Cognome (opzionale)</label>
                                <input id="qc-last" name="last_name" type="text" class="cba-input">
                            </div>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="qc-phone">Telefono Cellulare *</label>
                            <input id="qc-phone" name="phone" type="tel" class="cba-input" placeholder="es. 333 1234567" required>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="qc-email">Email (opzionale)</label>
                            <input id="qc-email" name="email" type="email" class="cba-input" placeholder="Facoltativa">
                        </div>
                        <button type="submit" class="cba-btn" id="cba-qc-submit">Salva Cliente</button>
                    </form>
                ` : ''}

                <div class="cba-field" style="margin-top:14px;">
                    <input type="search" id="cba-client-search" class="cba-input" placeholder="Cerca per nome, telefono o ID (es. CLI-0001)..." value="${escapeHtml(searchQuery)}">
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
                    <button type="button" class="cba-btn cba-btn--sm ${clientFilter === 'all' ? '' : 'cba-btn--secondary'}" data-client-filter="all">Tutte (${clientsList.length})</button>
                    <button type="button" class="cba-btn cba-btn--sm ${clientFilter === 'inactive' ? '' : 'cba-btn--secondary'}" data-client-filter="inactive">Inattive 60+ gg (${inactiveClients.length})</button>
                </div>
            </section>

            <div class="cba-list">
                ${isLoading ? `
                    <div class="cba-card"><div class="cba-skeleton cba-skeleton--title"></div><div class="cba-skeleton cba-skeleton--text"></div></div>
                ` : visibleClients.length === 0 ? `
                    <div class="cba-card"><p class="cba-card__desc">${clientFilter === 'inactive' ? 'Nessuna cliente assente da più di 60 giorni.' : `Nessuna ${escapeHtml(labelSingular.toLowerCase())} trovata.`}</p></div>
                ` : visibleClients.map((c) => `
                    <article class="cba-card cba-list-item cba-client-row" data-open-client="${c.id}" role="button" tabindex="0" style="cursor:pointer;">
                        <div class="cba-row-between">
                            <div>
                                <strong>${escapeHtml(c.display_name)}</strong>
                                ${c.client_code ? `<span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(c.client_code)}</span>` : ''}
                                ${c.days_since_last_visit !== null && c.days_since_last_visit >= 60 ? `<span class="cba-pill cba-pill--warn" style="margin-left:6px;font-size:11px;">Assente da ${c.days_since_last_visit} gg</span>` : ''}
                                <div class="cba-card__desc">${escapeHtml(c.phone || 'Nessun telefono')}${c.email ? ` • ${escapeHtml(c.email)}` : ''}</div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="cba-pill ${c.status === 'invited' ? 'cba-pill--warn' : ''}">${c.status === 'invited' ? 'Da attivare' : 'Attiva'}</span>
                                <span class="material-symbols-outlined" style="color:var(--cba-muted);font-size:20px;">chevron_right</span>
                            </div>
                        </div>
                        <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;justify-content:space-between;align-items:center;">
                            ${c.status === 'invited' ? `<button type="button" class="cba-btn cba-btn--wa cba-btn--sm cba-resend-btn" data-id="${c.id}" data-name="${escapeHtml(c.display_name)}">Invia accesso</button>` : '<span></span>'}
                            <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-client-del-btn" data-id="${c.id}" data-name="${escapeHtml(c.display_name)}">Elimina</button>
                        </div>
                    </article>
                `).join('')}
            </div>
        `;

        document.getElementById('cba-toggle-new-client')?.addEventListener('click', () => {
            showCreateForm = !showCreateForm;
            render();
        });

        viewport.querySelectorAll('[data-client-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                clientFilter = btn.getAttribute('data-client-filter') || 'all';
                render();
            });
        });

        const searchInput = document.getElementById('cba-client-search');
        if (wasSearchFocused && searchInput) {
            searchInput.focus();
            if (selectionStart !== null && selectionEnd !== null) {
                searchInput.setSelectionRange(selectionStart, selectionEnd);
            }
        }
        let debounceTimer = null;
        searchInput?.addEventListener('input', (e) => {
            searchQuery = e.target.value;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(loadClients, 320);
        });

        document.getElementById('cba-quick-client-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('cba-qc-submit');
            const fd = new FormData(e.target);
            btn.disabled = true;
            btn.textContent = 'Creazione...';
            try {
                const res = await apiFetch('auth/quick-client', {
                    method: 'POST',
                    body: JSON.stringify({
                        first_name: fd.get('first_name'),
                        last_name: fd.get('last_name'),
                        phone: fd.get('phone'),
                        email: fd.get('email')
                    })
                });
                if (res.ok && res.data) {
                    showCreateForm = false;
                    showToast('Cliente aggiunta! Premi "Invia accesso" quando vuoi inviargli il codice su WhatsApp.');
                    await loadClients();
                }
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = 'Salva Cliente';
            }
        });

        viewport.querySelectorAll('[data-open-client]').forEach((card) => {
            card.addEventListener('click', (e) => {
                if (e.target.closest('.cba-resend-btn') || e.target.closest('.cba-client-del-btn')) return;
                const clientId = Number(card.getAttribute('data-open-client'));
                if (clientId) openClientDetail(clientId);
            });
        });

        viewport.querySelectorAll('.cba-client-del-btn').forEach((btn) => {
            btn.addEventListener('click', async (e) => {
                e.stopPropagation();
                const clientId = Number(btn.getAttribute('data-id'));
                const clientName = btn.getAttribute('data-name') || labelSingular;
                if (!clientId || !window.confirm(`Eliminare definitivamente ${clientName} e i suoi appuntamenti?`)) return;
                btn.disabled = true;
                btn.textContent = 'Eliminazione...';
                try {
                    const res = await apiFetch(`clients/${clientId}/delete`, { method: 'POST' });
                    if (res.ok) {
                        clientsList = clientsList.filter((item) => item.id !== clientId);
                        showToast('Cliente eliminata.');
                        render();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                    btn.textContent = 'Elimina';
                }
            });
        });

        viewport.querySelectorAll('.cba-resend-btn').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                sendClientAccess(btn, Number(btn.getAttribute('data-id')));
            });
        });
    }

    loadClients();
}
