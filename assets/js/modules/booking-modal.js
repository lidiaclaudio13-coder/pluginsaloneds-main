6. assets/js/modules/booking-modal.js

'use strict';

import { apiFetch, showToast } from '../app.js?ver=3.5.0';
import { escapeHtml } from '../utils.js?ver=3.5.0';

export async function openManageBookingOverlay(code, onCompleted) {
    document.getElementById('cba-booking-overlay')?.remove();

    const overlay = document.createElement('div');
    overlay.id = 'cba-booking-overlay';
    overlay.className = 'cba-modal-overlay';
    overlay.innerHTML = `
        <div class="cba-modal-card">
            <div class="cba-skeleton cba-skeleton--title"></div>
            <div class="cba-skeleton cba-skeleton--text"></div>
        </div>
    `;
    document.body.appendChild(overlay);

    const closeOverlay = () => {
        overlay.remove();
        const url = new URL(window.location.href);
        if (url.searchParams.has('manage_booking')) {
            url.searchParams.delete('manage_booking');
            window.history.replaceState({}, '', url.pathname + url.search);
        }
        onCompleted?.(false);
    };

    try {
        const res = await apiFetch(`bookings/by-code/${encodeURIComponent(code)}`);
        const b = res?.data;
        if (!b) throw new Error('Appuntamento non trovato.');

        const canAct = b.status === 'pending' || b.status === 'confirmed';
        const isRejected = b.reschedule_status === 'rejected';
        const isPendingReschedule = b.reschedule_status === 'pending';

        overlay.innerHTML = `
            <div class="cba-modal-card">
                <div class="cba-row-between" style="margin-bottom:12px;">
                    <span class="cba-pill">${escapeHtml(b.booking_code)}</span>
                    <button type="button" id="cba-bm-close" class="cba-icon-btn" aria-label="Chiudi">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <h2 class="cba-card__title">${escapeHtml(b.service_name)}</h2>
                <p class="cba-card__desc" style="margin-top:6px;">
                    📅 <strong>${escapeHtml(b.booking_date)}</strong> alle ore <strong>${escapeHtml(b.start_time)}</strong>${b.end_time ? ` – ${escapeHtml(b.end_time)}` : ''}
                </p>
                <p class="cba-card__desc" style="margin-top:2px;">
                    ✂️ Operatrice: <strong>${escapeHtml(b.staff_name)}</strong>
                </p>

                ${isRejected ? `
                    <div class="cba-alert-banner" style="margin-top:14px;flex-direction:column;align-items:flex-start;gap:10px;">
                        <span><strong>Non possiamo modificare perché non siamo disponibili nella fascia richiesta.</strong><br>Vuoi annullare o rimane confermato come inizialmente prenotato?</span>
                        <div style="display:flex;gap:8px;width:100%;">
                            <button type="button" id="cba-bm-keep" class="cba-btn cba-btn--sm" style="flex:1;">Mantieni confermato</button>
                            <button type="button" id="cba-bm-cancel-rejected" class="cba-btn cba-btn--danger cba-btn--sm" style="flex:1;">Annulla appuntamento</button>
                        </div>
                    </div>
                ` : isPendingReschedule ? `
                    <div class="cba-invite-box" style="margin-top:14px;">
                        <strong>Richiesta di modifica inviata</strong>
                        <p class="cba-card__desc" style="margin-top:4px;">
                            In attesa di conferma dal salone per il <strong>${escapeHtml(b.requested_date)}</strong> alle <strong>${escapeHtml(b.requested_time)}</strong>.
                        </p>
                    </div>
                ` : !canAct ? `
                    <div class="cba-empty-box" style="margin-top:14px;">
                        <strong>Stato attuale: ${escapeHtml(b.status)}</strong>
                        <p class="cba-card__desc" style="margin-top:4px;">Questo appuntamento non può più essere modificato.</p>
                    </div>
                ` : `
                    <form id="cba-bm-reschedule-form" class="cba-form" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--cba-border);" novalidate>
                        <h3 class="cba-section-heading" style="font-size:1rem;">Richiedi Modifica</h3>
                        <div class="cba-grid-2">
                            <div class="cba-field">
                                <label class="cba-label" for="bm-date">Nuova Data</label>
                                <input id="bm-date" name="requested_date" type="date" class="cba-input" value="${escapeHtml(b.booking_date)}" required>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="bm-time">Nuovo Orario</label>
                                <input id="bm-time" name="requested_time" type="time" class="cba-input" value="${escapeHtml(b.start_time)}" required>
                            </div>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="bm-note">Nota (opzionale)</label>
                            <input id="bm-note" name="requested_note" type="text" class="cba-input" placeholder="Es. preferenza orario...">
                        </div>
                        <button type="submit" id="cba-bm-req-btn" class="cba-btn">Invia Richiesta di Modifica</button>
                    </form>

                    <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--cba-border);">
                        <button type="button" id="cba-bm-cancel-btn" class="cba-btn cba-btn--danger">Annulla Appuntamento</button>
                    </div>
                `}
            </div>
        `;

        document.getElementById('cba-bm-close')?.addEventListener('click', closeOverlay);
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeOverlay();
        });

        const sendRescheduleReply = async (btn, choice, toastMsg) => {
            btn.disabled = true;
            try {
                await apiFetch(`bookings/${b.id}/reschedule-reply`, {
                    method: 'POST',
                    body: JSON.stringify({ choice })
                });
                showToast(toastMsg);
                closeOverlay();
                onCompleted?.(true);
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
            }
        };

        document.getElementById('cba-bm-keep')?.addEventListener('click', (e) => {
            sendRescheduleReply(e.currentTarget, 'keep', 'Appuntamento confermato come prenotato!');
        });
        document.getElementById('cba-bm-cancel-rejected')?.addEventListener('click', (e) => {
            sendRescheduleReply(e.currentTarget, 'cancel', 'Appuntamento annullato.');
        });

        document.getElementById('cba-bm-reschedule-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('cba-bm-req-btn');
            const fd = new FormData(e.currentTarget);
            btn.disabled = true;
            btn.textContent = 'Invio richiesta...';
            try {
                const r = await apiFetch(`bookings/${b.id}/request-reschedule`, {
                    method: 'POST',
                    body: JSON.stringify({
                        requested_date: fd.get('requested_date'),
                        requested_time: fd.get('requested_time'),
                        requested_note: fd.get('requested_note')
                    })
                });
                showToast(r.data?.message || 'Richiesta di modifica inviata al salone!');
                closeOverlay();
                onCompleted?.(true);
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = 'Invia Richiesta di Modifica';
            }
        });

        document.getElementById('cba-bm-cancel-btn')?.addEventListener('click', async (e) => {
            if (!window.confirm('Sei sicura di voler annullare questo appuntamento?')) return;
            const btn = e.currentTarget;
            btn.disabled = true;
            btn.textContent = 'Annullamento...';
            try {
                await apiFetch(`bookings/${b.id}/status`, {
                    method: 'POST',
                    body: JSON.stringify({ status: 'cancelled' })
                });
                showToast('Appuntamento annullato.');
                closeOverlay();
                onCompleted?.(true);
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
                btn.textContent = 'Annulla Appuntamento';
            }
        });
    } catch (err) {
        showToast(err.message);
        closeOverlay();
    }
}
