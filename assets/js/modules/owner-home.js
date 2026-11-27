10. assets/js/modules/owner-home.js

'use strict';

import { apiFetch, navigateTo, showToast } from '../app.js?ver=3.5.0';
import { escapeHtml, formatItalianDate } from '../utils.js?ver=3.5.0';

export function renderOwnerHomeView(viewport, state) {
    let data = null;
    let isLoading = true;

    async function loadDashboard() {
        isLoading = true;
        render();
        try {
            const res = await apiFetch('dashboard/today');
            data = res.ok ? res.data : null;
        } catch (err) {
            showToast(err.message);
        } finally {
            isLoading = false;
            render();
        }
    }

    async function handleRequestDecision(bookingId, newStatus) {
        try {
            const res = await apiFetch(`bookings/${bookingId}/status`, {
                method: 'POST',
                body: JSON.stringify({ status: newStatus })
            });
            if (res.ok) {
                showToast(newStatus === 'confirmed' ? 'Appuntamento confermato!' : 'Richiesta rifiutata.');
                await loadDashboard();
            }
        } catch (err) {
            showToast(err.message);
        }
    }

    async function handleRequestModify(bookingId, formData) {
        try {
            const res = await apiFetch(`bookings/${bookingId}/status`, {
                method: 'POST',
                body: JSON.stringify({
                    booking_date: formData.booking_date,
                    start_time: formData.start_time,
                    status: 'confirmed'
                })
            });
            if (res.ok) {
                showToast('Appuntamento modificato e confermato!');
                await loadDashboard();
            }
        } catch (err) {
            showToast(err.message);
        }
    }

    async function handleRescheduleDecision(bookingId, decision) {
        try {
            const res = await apiFetch(`bookings/${bookingId}/reschedule-decision`, {
                method: 'POST',
                body: JSON.stringify({ decision })
            });
            if (res.ok) {
                showToast(decision === 'approve' ? 'Modifica confermata e cliente avvisata!' : 'Modifica rifiutata, cliente avvisata su WhatsApp.');
                await loadDashboard();
            }
        } catch (err) {
            showToast(err.message);
        }
    }

    function render() {
        const firstName = state.user?.first_name || state.user?.display_name || 'Titolare';
        const todayFormatted = data?.today ? formatItalianDate(data.today) : 'Oggi';
        const pending = data?.pending_requests || [];
        const reschedules = data?.reschedule_requests || [];
        const bookings = data?.today_bookings || [];
        const staff = data?.staff_on_duty || [];

        viewport.innerHTML = `
            <section class="cba-card">
                <div class="cba-row-between">
                    <div>
                        <span class="cba-pill">${escapeHtml(todayFormatted)}</span>
                        <h2 class="cba-card__title" style="margin-top:10px;">Ciao, ${escapeHtml(firstName)}</h2>
                    </div>
                    <button type="button" id="cba-home-refresh" class="cba-icon-btn" title="Aggiorna panoramica" aria-label="Aggiorna">
                        <span class="material-symbols-outlined" style="font-size:20px;">refresh</span>
                    </button>
                </div>

                ${data?.shop_closure ? `
                    <div class="cba-alert-banner" style="margin-top:12px;">
                        <span class="material-symbols-outlined" style="font-size:18px;">event_busy</span>
                        <span>Salone chiuso oggi: <strong>${escapeHtml(data.shop_closure)}</strong></span>
                    </div>
                ` : ''}

                <div class="cba-kpi-grid" style="margin-top:14px;">
                    <div class="cba-kpi-box">
                        <span class="cba-kpi-num">${bookings.length}</span>
                        <span class="cba-kpi-label">Oggi</span>
                    </div>
                    <div class="cba-kpi-box ${pending.length > 0 ? 'is-highlight' : ''}">
                        <span class="cba-kpi-num">${pending.length}</span>
                        <span class="cba-kpi-label">Da rispondere</span>
                    </div>
                    <div class="cba-kpi-box">
                        <span class="cba-kpi-num">${staff.filter((s) => s.is_working).length}/${staff.length}</span>
                        <span class="cba-kpi-label">In turno</span>
                    </div>
                </div>
            </section>

            <!-- 1. RICHIESTE DI APPUNTAMENTO DA RISPONDERE -->
            <section class="cba-card">
                <div class="cba-row-between" style="margin-bottom:10px;">
                    <h3 class="cba-section-heading">Richieste da rispondere</h3>
                    ${pending.length > 0 ? `<span class="cba-pill cba-pill--warn">${pending.length} in attesa</span>` : ''}
                </div>

                ${isLoading ? `
                    <div class="cba-skeleton cba-skeleton--text"></div>
                ` : pending.length === 0 ? `
                    <p class="cba-card__desc">Nessuna nuova richiesta in sospeso.</p>
                ` : `
                    <div class="cba-list">
                        ${pending.map((req) => `
                            <div class="cba-subcard">
                                <div class="cba-row-between">
                                    <div>
                                        <strong>${escapeHtml(req.client_name)}</strong>
                                        ${req.booking_code ? `<span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(req.booking_code)}</span>` : ''}
                                    </div>
                                    <span class="cba-pill">${escapeHtml(req.booking_date)} • ${escapeHtml(req.start_time)}</span>
                                </div>
                                <div class="cba-card__desc" style="margin-top:4px;">
                                    ${escapeHtml(req.service_name)} • con ${escapeHtml(req.staff_name)}
                                </div>
                                ${req.client_note ? `<div class="cba-note-tag">Nota: "${escapeHtml(req.client_note)}"</div>` : ''}
                                <div style="display:flex;gap:8px;margin-top:10px;">
                                    <button type="button" class="cba-btn cba-btn--sm cba-req-action" data-id="${req.id}" data-status="confirmed" style="flex:1;">
                                        Conferma
                                    </button>
                                    <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm cba-req-modify-toggle" data-id="${req.id}">
                                        Modifica
                                    </button>
                                    <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-req-action" data-id="${req.id}" data-status="cancelled">
                                        Rifiuta
                                    </button>
                                </div>
                                <form class="cba-form cba-inline-edit-form" id="cba-edit-req-${req.id}" style="display:none;margin-top:10px;padding:12px;background:var(--cba-bg);border-radius:var(--cba-radius-card);">
                                    <div class="cba-grid-2">
                                        <div class="cba-field">
                                            <label class="cba-label">Nuova Data</label>
                                            <input type="date" name="booking_date" class="cba-input" value="${escapeHtml(req.booking_date)}" required>
                                        </div>
                                        <div class="cba-field">
                                            <label class="cba-label">Nuovo Orario</label>
                                            <input type="time" name="start_time" class="cba-input" value="${escapeHtml(req.start_time)}" required>
                                        </div>
                                    </div>
                                    <div style="display:flex;gap:8px;margin-top:10px;">
                                        <button type="submit" class="cba-btn cba-btn--sm" style="flex:1;">Salva &amp; Conferma</button>
                                        <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm cba-req-modify-cancel" data-id="${req.id}">Annulla</button>
                                    </div>
                                </form>
                            </div>
                        `).join('')}
                    </div>
                `}
            </section>

            ${reschedules.length > 0 ? `
                <section class="cba-card">
                    <div class="cba-row-between" style="margin-bottom:10px;">
                        <h3 class="cba-section-heading">Richieste di modifica</h3>
                        <span class="cba-pill cba-pill--warn">${reschedules.length} da gestire</span>
                    </div>
                    <div class="cba-list">
                        ${reschedules.map((r) => `
                            <div class="cba-subcard">
                                <div class="cba-row-between">
                                    <div>
                                        <strong>${escapeHtml(r.client_name)}</strong>
                                        <span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(r.booking_code)}</span>
                                    </div>
                                </div>
                                <div class="cba-card__desc" style="margin-top:4px;">
                                    ${escapeHtml(r.service_name)} • ${escapeHtml(r.staff_name)}
                                </div>
                                <div class="cba-card__desc" style="margin-top:4px;">
                                    Attuale: <strong>${escapeHtml(r.booking_date)} ${escapeHtml(r.start_time)}</strong> → Richiesto: <strong>${escapeHtml(r.requested_date)} ${escapeHtml(r.requested_time)}</strong>
                                </div>
                                ${r.requested_note ? `<div class="cba-note-tag">Nota: "${escapeHtml(r.requested_note)}"</div>` : ''}
                                <div style="display:flex;gap:8px;margin-top:10px;">
                                    <button type="button" class="cba-btn cba-btn--sm cba-resched-btn" data-id="${r.id}" data-decision="approve" style="flex:1;">
                                        Conferma Modifica
                                    </button>
                                    <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-resched-btn" data-id="${r.id}" data-decision="reject" style="flex:1;">
                                        Non disponibile
                                    </button>
                                </div>
                            </div>
                        `).join('')}
                    </div>
                </section>
            ` : ''}

            <!-- 2. APPUNTAMENTI IN PROGRAMMA OGGI -->
            <section class="cba-card">
                <div class="cba-row-between" style="margin-bottom:10px;">
                    <h3 class="cba-section-heading">Appuntamenti di oggi</h3>
                    <button type="button" class="cba-link-btn" data-nav="/app/agenda">Apri Agenda</button>
                </div>

                ${isLoading ? `
                    <div class="cba-skeleton cba-skeleton--text"></div>
                ` : bookings.length === 0 ? `
                    <p class="cba-card__desc">Nessun appuntamento in programma per oggi.</p>
                ` : `
                    <div class="cba-list">
                        ${bookings.map((b) => `
                            <div class="cba-subcard cba-timeline-row">
                                <div class="cba-time-badge">${escapeHtml(b.start_time)}</div>
                                <div style="flex:1;min-width:0;">
                                    <strong>${escapeHtml(b.client_name)}</strong>
                                    <div class="cba-card__desc">${escapeHtml(b.service_name)} • ${escapeHtml(b.staff_name)}</div>
                                </div>
                                <span class="cba-pill ${b.status === 'pending' ? 'cba-pill--warn' : ''}">
                                    ${b.status === 'pending' ? 'In attesa' : b.status === 'completed' ? 'Svolto' : 'Confermato'}
                                </span>
                            </div>
                        `).join('')}
                    </div>
                `}
            </section>

            <!-- 3. OPERATRICI IN TURNO -->
            <section class="cba-card">
                <div class="cba-row-between" style="margin-bottom:10px;">
                    <h3 class="cba-section-heading">Operatrici in turno</h3>
                    <button type="button" class="cba-link-btn" data-nav="/app/staff">Gestisci</button>
                </div>

                ${isLoading ? `
                    <div class="cba-skeleton cba-skeleton--text"></div>
                ` : staff.length === 0 ? `
                    <p class="cba-card__desc">Nessuna operatrice configurata.</p>
                ` : `
                    <div class="cba-list">
                        ${staff.map((member) => `
                            <div class="cba-row-between cba-staff-row">
                                <div>
                                    <strong>${escapeHtml(member.display_name)}</strong>
                                    <div class="cba-card__desc">${escapeHtml(member.role)}</div>
                                </div>
                                <span class="cba-pill ${member.is_working ? '' : 'cba-pill--muted'}">
                                    ${escapeHtml(member.shift_label)}
                                </span>
                            </div>
                        `).join('')}
                    </div>
                `}
            </section>
        `;

        document.getElementById('cba-home-refresh')?.addEventListener('click', loadDashboard);

        viewport.querySelectorAll('[data-nav]').forEach((el) => {
            el.addEventListener('click', () => {
                const path = el.getAttribute('data-nav');
                if (path) navigateTo(path);
            });
        });

        viewport.querySelectorAll('.cba-req-action').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-id'));
                const status = btn.getAttribute('data-status');
                if (id && status) {
                    btn.disabled = true;
                    handleRequestDecision(id, status);
                }
            });
        });

        viewport.querySelectorAll('.cba-resched-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-id'));
                const decision = btn.getAttribute('data-decision');
                if (id && decision) {
                    btn.disabled = true;
                    handleRescheduleDecision(id, decision);
                }
            });
        });

        viewport.querySelectorAll('.cba-req-modify-toggle').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id');
                const form = document.getElementById(`cba-edit-req-${id}`);
                if (form) {
                    form.style.display = form.style.display === 'none' ? 'block' : 'none';
                }
            });
        });

        viewport.querySelectorAll('.cba-req-modify-cancel').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id');
                const form = document.getElementById(`cba-edit-req-${id}`);
                if (form) {
                    form.style.display = 'none';
                }
            });
        });

        viewport.querySelectorAll('.cba-inline-edit-form').forEach((form) => {
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                const idStr = form.id.replace('cba-edit-req-', '');
                const id = Number(idStr);
                const formData = new FormData(form);
                const booking_date = formData.get('booking_date');
                const start_time = formData.get('start_time');
                if (id && booking_date && start_time) {
                    const submitBtn = form.querySelector('button[type="submit"]');
                    if (submitBtn) submitBtn.disabled = true;
                    handleRequestModify(id, { booking_date, start_time });
                }
            });
        });
    }

    loadDashboard();
}
