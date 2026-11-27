9. assets/js/modules/dashboard-staff.js

'use strict';

import { apiFetch, navigateTo, showToast } from '../app.js?ver=3.5.0';
import { STATUS_LABELS, escapeHtml, formatItalianDate, getIsoDate } from '../utils.js?ver=3.5.0';

const OWNER_ROLES = ['administrator', 'business_owner'];

function formatHeaderDate(offsetDays = 0) {
    const formatted = formatItalianDate(offsetDays);
    return formatted ? formatted.charAt(0).toUpperCase() + formatted.slice(1) : '';
}

export async function renderStaffDashboard(viewport, state) {
    const user = state.user || {};
    const isOwner = OWNER_ROLES.includes(user.role);
    const firstName = user.first_name || user.display_name || 'Team';

    let selectedDayOffset = 0;
    let selectedOperator = 'all';
    let appointments = [];
    let isLoadingAppointments = false;
    const stats = { clientsCount: '—', todayBookings: 0 };

    const loadDayBookings = async () => {
        isLoadingAppointments = true;
        render();
        try {
            const iso = getIsoDate(selectedDayOffset);
            let endpoint = `bookings?date=${encodeURIComponent(iso)}`;
            if (!isOwner || selectedOperator === 'me') {
                endpoint += `&staff_id=${user.id}`;
            }
            const res = await apiFetch(endpoint);
            appointments = res.ok && Array.isArray(res.data) ? res.data : [];
            stats.todayBookings = appointments.length;
        } catch (_) {
            appointments = [];
            stats.todayBookings = 0;
        } finally {
            isLoadingAppointments = false;
            render();
        }
    };

    const render = () => {
        const dayLabel = selectedDayOffset === 0
            ? 'Oggi'
            : selectedDayOffset === 1
                ? 'Domani'
                : selectedDayOffset === -1
                    ? 'Ieri'
                    : formatHeaderDate(selectedDayOffset);

        viewport.innerHTML = `
            <div class="cba-dash">
                <!-- Header Operativo -->
                <section class="cba-card cba-dash__hero">
                    <div class="cba-dash__hero-top">
                        <div>
                            <span class="cba-pill">${isOwner ? 'Console Titolare' : 'Postazione Operatrice'}</span>
                            <h1 class="cba-dash__greeting">Ciao, ${escapeHtml(firstName)}</h1>
                            <p class="cba-dash__date">${formatHeaderDate(selectedDayOffset)}</p>
                        </div>
                        ${isOwner ? `
                            <div class="cba-dash__filter">
                                <label for="cba-op-filter" class="cba-sr-only">Filtra operatrice</label>
                                <select id="cba-op-filter" class="cba-input cba-dash__select">
                                    <option value="all" ${selectedOperator === 'all' ? 'selected' : ''}>Tutto il salone</option>
                                    <option value="me" ${selectedOperator === 'me' ? 'selected' : ''}>Solo ${escapeHtml(firstName)}</option>
                                </select>
                            </div>
                        ` : ''}
                    </div>

                    <!-- KPI Rapidi -->
                    <div class="cba-dash__kpi-grid">
                        <div class="cba-dash__kpi">
                            <span class="cba-dash__kpi-label">${isOwner && selectedOperator === 'all' ? 'Appuntamenti Salone' : 'I tuoi Appuntamenti'}</span>
                            <strong class="cba-dash__kpi-value">${stats.todayBookings}</strong>
                            <span class="cba-dash__kpi-sub">${escapeHtml(dayLabel)}</span>
                        </div>
                        <div class="cba-dash__kpi cba-dash__kpi--interactive" data-nav="/app/clients">
                            <span class="cba-dash__kpi-label">Clienti in Rubrica</span>
                            <strong class="cba-dash__kpi-value">${stats.clientsCount}</strong>
                            <span class="cba-dash__kpi-sub">Apri anagrafica →</span>
                        </div>
                    </div>
                </section>

                <!-- Azioni Rapide -->
                <section class="cba-dash__actions">
                    <button type="button" class="cba-btn cba-btn--primary cba-dash__action-btn" data-nav="/app/clients">
                        <span class="material-symbols-outlined">person_add</span>
                        <span>Nuova Cliente</span>
                    </button>
                    <button type="button" class="cba-btn cba-btn--secondary cba-dash__action-btn" data-nav="/app/clients">
                        <span class="material-symbols-outlined">group</span>
                        <span>Rubrica Clienti</span>
                    </button>
                    ${isOwner ? `
                        <button type="button" class="cba-btn cba-btn--secondary cba-dash__action-btn" data-nav="/app/staff">
                            <span class="material-symbols-outlined">workspace_premium</span>
                            <span>Operatrici</span>
                        </button>
                        <button type="button" class="cba-btn cba-btn--secondary cba-dash__action-btn" data-nav="/app/services">
                            <span class="material-symbols-outlined">content_cut</span>
                            <span>Listino Servizi</span>
                        </button>
                    ` : ''}
                </section>

                <!-- Agenda Giornaliera -->
                <section class="cba-card">
                    <div class="cba-dash__section-head">
                        <div>
                            <h2 class="cba-card__title">Agenda ${escapeHtml(dayLabel)}</h2>
                            <p class="cba-card__desc">${isOwner && selectedOperator === 'all' ? 'Panoramica completa delle poltrone' : 'I tuoi appuntamenti in programma'}</p>
                        </div>
                        <div class="cba-dash__day-nav">
                            <button type="button" class="cba-icon-btn" id="cba-day-prev" aria-label="Giorno precedente">
                                <span class="material-symbols-outlined">chevron_left</span>
                            </button>
                            <button type="button" class="cba-btn cba-btn--ghost cba-dash__today-btn" id="cba-day-today">Oggi</button>
                            <button type="button" class="cba-icon-btn" id="cba-day-next" aria-label="Giorno successivo">
                                <span class="material-symbols-outlined">chevron_right</span>
                            </button>
                        </div>
                    </div>

                    ${isLoadingAppointments ? `
                        <div style="margin-top:16px;">
                            <div class="cba-skeleton cba-skeleton--title"></div>
                            <div class="cba-skeleton cba-skeleton--text"></div>
                        </div>
                    ` : appointments.length === 0 ? `
                        <div class="cba-dash__empty-agenda">
                            <span class="material-symbols-outlined cba-dash__empty-icon">event_available</span>
                            <p class="cba-dash__empty-title">Nessun appuntamento in questa giornata</p>
                            <p class="cba-card__desc">Gli appuntamenti prenotati appariranno qui in ordine cronologico.</p>
                        </div>
                    ` : `
                        <div class="cba-list" style="margin-top:16px;">
                            ${appointments.map((app) => {
                                const statusClass = app.status === 'confirmed' ? 'cba-pill--success' : (app.status === 'pending' ? 'cba-pill--warn' : '');
                                const statusName = STATUS_LABELS[app.status] || 'Annullato';

                                return `
                                    <div class="cba-subcard cba-timeline-row">
                                        <div class="cba-row-between">
                                            <div>
                                                <strong>${escapeHtml(app.start_time)}${app.end_time ? ` – ${escapeHtml(app.end_time)}` : ''}</strong>
                                                ${app.booking_code ? `<span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(app.booking_code)}</span>` : ''}
                                                <span class="cba-card__desc" style="margin-left:8px;font-weight:600;color:var(--cba-text);">${escapeHtml(app.client_name)}</span>
                                            </div>
                                            <span class="cba-pill ${statusClass}">${escapeHtml(statusName)}</span>
                                        </div>
                                        <div class="cba-card__desc" style="margin-top:6px;">
                                            💇‍♀️ <strong>${escapeHtml(app.service_name)}</strong> · con <strong>${escapeHtml(app.staff_name)}</strong>
                                        </div>
                                        ${app.client_note ? `<div class="cba-note-tag" style="margin-top:6px;">Nota: "${escapeHtml(app.client_note)}"</div>` : ''}
                                        ${app.status === 'confirmed' ? `
                                            <div style="margin-top:8px;display:flex;gap:8px;">
                                                <button type="button" class="cba-btn cba-btn--sm cba-btn--secondary cba-agenda-status-btn" data-id="${app.id}" data-status="completed" style="font-size:12px;padding:4px 10px;">
                                                    <span class="material-symbols-outlined" style="font-size:14px;vertical-align:middle;margin-right:4px;">check_circle</span>Segna svolto
                                                </button>
                                                <button type="button" class="cba-btn cba-btn--sm cba-btn--ghost cba-agenda-status-btn" data-id="${app.id}" data-status="cancelled" style="font-size:12px;padding:4px 8px;color:var(--cba-danger);">
                                                    Annulla
                                                </button>
                                            </div>
                                        ` : ''}
                                        ${app.status === 'pending' ? `
                                            <div style="margin-top:8px;display:flex;gap:8px;">
                                                <button type="button" class="cba-btn cba-btn--sm cba-agenda-status-btn" data-id="${app.id}" data-status="confirmed" style="font-size:12px;padding:4px 10px;">
                                                    Accetta
                                                </button>
                                                <button type="button" class="cba-btn cba-btn--sm cba-btn--secondary cba-agenda-status-btn" data-id="${app.id}" data-status="cancelled" style="font-size:12px;padding:4px 8px;color:var(--cba-danger);">
                                                    Rifiuta
                                                </button>
                                            </div>
                                        ` : ''}
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    `}
                </section>

                <!-- Sezione Esclusiva Titolare: Controllo Team -->
                ${isOwner ? `
                    <section class="cba-card cba-dash__owner-panel">
                        <div class="cba-dash__section-head">
                            <div>
                                <span class="cba-pill">Gestione Titolare</span>
                                <h2 class="cba-card__title" style="margin-top:8px;">Team & Operatrici</h2>
                            </div>
                            <button type="button" class="cba-btn cba-btn--secondary" data-nav="/app/staff">Gestisci</button>
                        </div>
                        <div class="cba-dash__team-list">
                            <div class="cba-dash__team-row">
                                <div class="cba-dash__avatar">${escapeHtml(firstName.charAt(0).toUpperCase())}</div>
                                <div class="cba-dash__team-info">
                                    <strong>${escapeHtml(user.display_name || firstName)}</strong>
                                    <span>Titolare · Attiva in agenda</span>
                                </div>
                                <span class="cba-status-dot is-online">Operativa</span>
                            </div>
                        </div>
                    </section>
                ` : ''}
            </div>
        `;

        // Event Listeners navigazione interna
        viewport.querySelectorAll('[data-nav]').forEach((el) => {
            el.addEventListener('click', () => {
                const target = el.getAttribute('data-nav');
                if (target) navigateTo(target);
            });
        });

        // Selettore giorno
        document.getElementById('cba-day-prev')?.addEventListener('click', () => {
            selectedDayOffset -= 1;
            loadDayBookings();
        });
        document.getElementById('cba-day-today')?.addEventListener('click', () => {
            selectedDayOffset = 0;
            loadDayBookings();
        });
        document.getElementById('cba-day-next')?.addEventListener('click', () => {
            selectedDayOffset += 1;
            loadDayBookings();
        });

        // Filtro operatrice (solo Titolare)
        document.getElementById('cba-op-filter')?.addEventListener('change', (e) => {
            selectedOperator = e.target.value;
            loadDayBookings();
        });

        // Azioni stato appuntamenti in agenda
        viewport.querySelectorAll('.cba-agenda-status-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-id'));
                const status = btn.getAttribute('data-status');
                if (id && status) {
                    btn.disabled = true;
                    try {
                        const res = await apiFetch(`bookings/${id}/status`, {
                            method: 'POST',
                            body: JSON.stringify({ status })
                        });
                        if (res.ok) {
                            showToast(status === 'completed' ? 'Appuntamento completato!' : (status === 'confirmed' ? 'Appuntamento confermato!' : 'Appuntamento annullato.'));
                            await loadDayBookings();
                        }
                    } catch (err) {
                        showToast(err.message);
                        btn.disabled = false;
                    }
                }
            });
        });
    };

    // Avvio caricamento dati
    loadDayBookings();

    // Popola il contatore reale dei clienti dal backend
    try {
        const res = await apiFetch('clients');
        if (res.ok && res.data) {
            const list = Array.isArray(res.data)
                ? res.data
                : (res.data.items || res.data.clients || []);
            stats.clientsCount = typeof res.data.total === 'number' ? res.data.total : list.length;
            render();
        }
    } catch (_) {
        stats.clientsCount = 0;
        render();
    }
}
