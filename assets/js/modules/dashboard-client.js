8. assets/js/modules/dashboard-client.js

'use strict';

import { apiFetch, navigateTo, showToast } from '../app.js?ver=3.5.0';
import { STATUS_LABELS, escapeHtml, formatItalianDate, formatPrice as formatSharedPrice, getIsoDate } from '../utils.js?ver=3.5.0';

const formatPrice = (val, maxVal = null, perGramVal = null) =>
    formatSharedPrice(val, maxVal, perGramVal, { compactInts: true });

function parseBookingDateInfo(dateStr) {
    if (!dateStr || !dateStr.includes('-')) return { dayOfWeek: -1, isClosed: false, dayKey: '' };
    const [y, m, d] = dateStr.split('-').map(Number);
    if (!y || !m || !d) return { dayOfWeek: -1, isClosed: false, dayKey: '' };
    const date = new Date(y, m - 1, d);
    const dayOfWeek = date.getDay();
    return { dayOfWeek, isClosed: dayOfWeek === 0 || dayOfWeek === 1, dayKey: String(dayOfWeek) };
}

function getDefaultBookingDate() {
    const day = new Date().getDay();
    const addDays = day === 0 ? 2 : (day === 1 ? 1 : 0);
    return getIsoDate(addDays);
}

const SIGNATURE_TIERS = [
    {
        id: 'express',
        badge: 'Express · 30–45 min',
        title: 'Piega & Styling Veloce',
        desc: 'Rituale rapido per un look impeccabile in pausa pranzo o prima di un impegno.'
    },
    {
        id: 'trendy',
        badge: 'Trendy · 60–90 min',
        title: 'Taglio, Colore & Schiariture',
        desc: 'Consulenza morfologica, tecniche contemporanee e tonalizzazioni su misura.'
    },
    {
        id: 'spa',
        badge: 'Spa · 60–120 min',
        title: 'Rituali Rigeneranti & Cute',
        desc: 'Trattamenti profondi alla cheratina, massaggio relax e ricostruzione della fibra.'
    }
];

const MORNING_SLOTS = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00'];
const AFTERNOON_SLOTS = ['14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30'];

function getTimeSlotPeriod(timeStr) {
    if (!timeStr) return 'morning';
    const parts = String(timeStr).trim().split(':').map(Number);
    const hours = Number.isFinite(parts[0]) ? parts[0] : 10;
    const minutes = Number.isFinite(parts[1]) ? parts[1] : 0;
    const totalMinutes = hours * 60 + minutes;
    // 13:30 (810 min): gli orari prima delle 13:30 appartengono al turno Mattina, dalle 13:30 in poi al Pomeriggio
    return totalMinutes < 810 ? 'morning' : 'afternoon';
}

function normalizeTimeHHMM(timeStr) {
    if (!timeStr) return '10:00';
    const parts = String(timeStr).trim().split(':');
    const h = String(parts[0] || '10').padStart(2, '0');
    const m = String(parts[1] || '00').padStart(2, '0');
    return `${h}:${m}`;
}

export async function renderClientDashboard(viewport, state) {
    const user = state.user || {};
    const brand = state.brand || {};
    const firstName = user.first_name || user.display_name || 'Ospite';
    const salonName = brand.name || brand.app_name || 'Duble Style';
    const rawPhone = (brand.phone || brand.whatsapp || '').replace(/\D+/g, '');

    let nextBooking = null;
    try {
        const res = await apiFetch('bookings?scope=upcoming&limit=1');
        if (res.ok && Array.isArray(res.data) && res.data.length > 0) {
            nextBooking = res.data[0];
        }
    } catch (_) {
        // Fallback silenzioso
    }

    viewport.innerHTML = `
        <div class="cba-dash">
            <section class="cba-card cba-dash__hero">
                <span class="cba-pill">Area Cliente</span>
                <h1 class="cba-dash__greeting">Benvenuta, ${escapeHtml(firstName)}</h1>
                <p class="cba-dash__date">Il tuo spazio riservato ${escapeHtml(salonName)}</p>

                <div class="cba-client-next">
                    <div class="cba-client-next__header">
                        <span class="material-symbols-outlined">event_upcoming</span>
                        <span>Prossimo Appuntamento</span>
                    </div>
                    ${nextBooking ? `
                        <div class="cba-subcard" style="margin-top:10px;text-align:left;">
                            <div class="cba-row-between">
                                <strong style="font-size:1.05rem;">${escapeHtml(nextBooking.service_name)}</strong>
                                <span class="cba-pill ${nextBooking.status === 'confirmed' ? 'cba-pill--success' : 'cba-pill--warn'}">
                                    ${nextBooking.status === 'confirmed' ? 'Confermato' : 'In attesa'}
                                </span>
                            </div>
                            <div class="cba-card__desc" style="margin-top:6px;">
                                📅 <strong>${escapeHtml(nextBooking.booking_date)}</strong> alle ore <strong>${escapeHtml(nextBooking.start_time)}</strong>
                            </div>
                            <div class="cba-card__desc" style="margin-top:2px;">
                                💇‍♀️ Operatrice: <strong>${escapeHtml(nextBooking.staff_name)}</strong>
                            </div>
                        </div>
                    ` : `
                        <p class="cba-client-next__empty">Nessun appuntamento in programma al momento.</p>
                        <button type="button" class="cba-btn cba-btn--primary" data-nav="/app/book">
                            Prenota un Trattamento
                        </button>
                    `}
                </div>
            </section>

            <section class="cba-card">
                <div class="cba-dash__section-head">
                    <div>
                        <h2 class="cba-card__title">I Nostri Percorsi</h2>
                        <p class="cba-card__desc">Scegli l'esperienza più adatta al tuo tempo</p>
                    </div>
                </div>

                <div class="cba-tier-list">
                    ${SIGNATURE_TIERS.map((tier) => `
                        <article class="cba-tier-card" data-nav="/app/book">
                            <div class="cba-tier-card__top">
                                <span class="cba-pill">${escapeHtml(tier.badge)}</span>
                                <span class="material-symbols-outlined cba-tier-card__arrow">arrow_forward</span>
                            </div>
                            <h3 class="cba-tier-card__title">${escapeHtml(tier.title)}</h3>
                            <p class="cba-card__desc">${escapeHtml(tier.desc)}</p>
                        </article>
                    `).join('')}
                </div>
            </section>

            <section class="cba-dash__actions">
                <button type="button" class="cba-btn cba-btn--secondary cba-dash__action-btn" data-nav="/app/bookings">
                    <span class="material-symbols-outlined">calendar_month</span>
                    <span>I miei Appuntamenti</span>
                </button>
                <button type="button" class="cba-btn cba-btn--secondary cba-dash__action-btn" data-nav="/app/profile">
                    <span class="material-symbols-outlined">account_circle</span>
                    <span>Il mio Profilo</span>
                </button>
                ${rawPhone ? `
                    <a href="https://wa.me/${escapeHtml(rawPhone)}" target="_blank" rel="noopener noreferrer" class="cba-btn cba-btn--secondary cba-dash__action-btn cba-dash__action-btn--full">
                        <span class="material-symbols-outlined">chat</span>
                        <span>Scrivici su WhatsApp</span>
                    </a>
                ` : ''}
            </section>
        </div>
    `;

    viewport.querySelectorAll('[data-nav]').forEach((el) => {
        el.addEventListener('click', () => {
            const target = el.getAttribute('data-nav');
            if (target) navigateTo(target);
        });
    });
}

export async function renderClientBookingsView(viewport) {
    viewport.innerHTML = `
        <div class="cba-dash">
            <section class="cba-card">
                <span class="cba-pill">Storico &amp; Prenotazioni</span>
                <h2 class="cba-card__title" style="margin-top:12px;">I tuoi Appuntamenti</h2>
                <p class="cba-card__desc">Qui trovi i tuoi appuntamenti in programma e lo storico dei trattamenti.</p>
                <div style="margin-top:16px;">
                    <div class="cba-skeleton cba-skeleton--title"></div>
                    <div class="cba-skeleton cba-skeleton--text"></div>
                </div>
            </section>
        </div>
    `;

    let bookings = [];
    try {
        const res = await apiFetch('bookings?limit=50');
        if (res.ok && Array.isArray(res.data)) {
            bookings = res.data;
        }
    } catch (err) {
        showToast(err.message);
    }

    const render = () => {
        viewport.innerHTML = `
            <div class="cba-dash">
                <section class="cba-card">
                    <div class="cba-row-between">
                        <div>
                            <span class="cba-pill">Storico &amp; Prenotazioni</span>
                            <h2 class="cba-card__title" style="margin-top:10px;">I tuoi Appuntamenti</h2>
                            <p class="cba-card__desc">Qui trovi i tuoi appuntamenti confermati e lo storico dei trattamenti.</p>
                        </div>
                        <button type="button" class="cba-btn cba-btn--primary cba-btn--sm" id="cba-go-book-header">
                            + Prenota
                        </button>
                    </div>

                    ${bookings.length === 0 ? `
                        <div class="cba-dash__empty-agenda" style="margin-top:16px;">
                            <span class="material-symbols-outlined cba-dash__empty-icon">calendar_today</span>
                            <p class="cba-dash__empty-title">Nessun appuntamento registrato</p>
                            <p class="cba-card__desc">Prenota la tua prossima seduta in pochi secondi.</p>
                            <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin-top:14px;">
                                <button type="button" class="cba-btn cba-btn--primary" id="cba-go-book">
                                    Nuova Prenotazione
                                </button>
                                <button type="button" class="cba-btn cba-btn--secondary" id="cba-go-home">
                                    Torna alla Home
                                </button>
                            </div>
                        </div>
                    ` : `
                        <div class="cba-list" style="margin-top:16px;">
                            ${bookings.map((b) => {
                                const canCancel = b.status === 'pending' || b.status === 'confirmed';
                                const statusClass = b.status === 'confirmed' ? 'cba-pill--success' : (b.status === 'pending' ? 'cba-pill--warn' : '');
                                const statusName = STATUS_LABELS[b.status] || 'Annullato';

                                return `
                                    <div class="cba-subcard">
                                        <div class="cba-row-between">
                                            <div>
                                                <strong>${escapeHtml(b.service_name)}</strong>
                                                ${b.booking_code ? `<span class="cba-pill cba-pill--muted" style="margin-left:6px;font-size:11px;">${escapeHtml(b.booking_code)}</span>` : ''}
                                            </div>
                                            <span class="cba-pill ${statusClass}">${escapeHtml(statusName)}</span>
                                        </div>
                                        <div class="cba-card__desc" style="margin-top:6px;">
                                            📅 <strong>${escapeHtml(b.booking_date)}</strong> · Ore <strong>${escapeHtml(b.start_time)}</strong>${b.end_time ? ` – ${escapeHtml(b.end_time)}` : ''}
                                        </div>
                                        <div class="cba-card__desc" style="margin-top:2px;">
                                            💇‍♀️ Operatrice: <strong>${escapeHtml(b.staff_name)}</strong>
                                        </div>
                                        ${b.client_note ? `<div class="cba-note-tag" style="margin-top:6px;">Nota: "${escapeHtml(b.client_note)}"</div>` : ''}
                                        ${canCancel ? `
                                            <div style="margin-top:10px;text-align:right;">
                                                <button type="button" class="cba-btn cba-btn--danger cba-btn--sm cba-cancel-booking-btn" data-id="${b.id}">
                                                    Annulla Appuntamento
                                                </button>
                                            </div>
                                        ` : ''}
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    `}
                </section>
            </div>
        `;

        document.getElementById('cba-go-book-header')?.addEventListener('click', () => navigateTo('/app/book'));
        document.getElementById('cba-go-book')?.addEventListener('click', () => navigateTo('/app/book'));
        document.getElementById('cba-go-home')?.addEventListener('click', () => navigateTo('/app'));

        viewport.querySelectorAll('.cba-cancel-booking-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const bookingId = btn.getAttribute('data-id');
                if (!confirm('Sei sicura di voler annullare questo appuntamento?')) {
                    return;
                }
                btn.disabled = true;
                btn.textContent = 'Annullamento...';
                try {
                    const res = await apiFetch(`bookings/${bookingId}/status`, {
                        method: 'POST',
                        body: JSON.stringify({ status: 'cancelled' })
                    });
                    if (res.ok) {
                        showToast('Appuntamento annullato.');
                        bookings = bookings.map((item) => (item.id === Number(bookingId) ? { ...item, status: 'cancelled' } : item));
                        render();
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                    btn.textContent = 'Annulla Appuntamento';
                }
            });
        });
    };

    render();
}

export function renderClientBookView(viewport) {
    const params = new URLSearchParams(window.location.search);
    const preselectedServiceId = Number(params.get('service_id') || 0);

    let services = [];
    let staffMembers = [];
    let isLoading = true;
    let isSubmitting = false;
    let createdBooking = null;

    let selectedServiceId = preselectedServiceId || 0;
    let selectedStaffId = 0;
    let bookingDate = getDefaultBookingDate();
    let startTime = '10:00';
    let clientNote = '';
    const minBookingDate = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

    function getSelectedService() {
        return services.find((s) => Number(s.id) === Number(selectedServiceId)) || null;
    }

    function getAvailableStaff() {
        const srv = getSelectedService();
        const srvId = srv ? Number(srv.id) : 0;
        const dateInfo = parseBookingDateInfo(bookingDate);

        // Salone chiuso la domenica (0) e il lunedì (1)
        if (dateInfo.isClosed || dateInfo.dayOfWeek < 2 || dateInfo.dayOfWeek > 6) {
            return [];
        }

        const dayKey = dateInfo.dayKey;
        const targetPeriod = getTimeSlotPeriod(startTime);

        return staffMembers.filter((m) => {
            if (m.bookable === false) return false;

            // Se l'operatrice ha servizi specificati, deve includere quello selezionato
            if (Array.isArray(m.services) && m.services.length > 0 && srvId > 0) {
                if (!m.services.map(Number).includes(srvId)) {
                    return false;
                }
            }

            // Controllo turno per il giorno selezionato (morning, afternoon, full, '' = riposo)
            const shifts = m.shifts || {};
            const shiftForDay = shifts[dayKey] || '';

            if (shiftForDay === 'full') {
                return true;
            }
            if (shiftForDay === targetPeriod) {
                return true;
            }

            return false;
        });
    }

    function updateStaffSelect() {
        const staffSelect = document.getElementById('cba-book-staff');
        const dateDisplay = document.getElementById('cba-book-date-display');
        const periodBadge = document.getElementById('cba-book-period-badge');
        const staffHint = document.getElementById('cba-book-staff-hint');
        const submitBtn = document.getElementById('cba-book-submit');
        if (!staffSelect) return;

        const dateInfo = parseBookingDateInfo(bookingDate);
        const formattedDate = formatItalianDate(bookingDate, true);
        const targetPeriod = getTimeSlotPeriod(startTime);
        const isMorning = targetPeriod === 'morning';
        const periodName = isMorning ? 'Mattino (09:00 – 13:00)' : 'Pomeriggio (14:30 – 19:30)';
        const dayKey = dateInfo.dayKey;

        if (periodBadge) {
            periodBadge.textContent = isMorning ? '☀️ Mattina (09:00 – 13:00)' : '🌙 Pomeriggio (14:30 – 19:30)';
        }

        if (dateDisplay) {
            if (dateInfo.isClosed) {
                dateDisplay.innerHTML = `<span style="color:#DC2626;font-weight:600;display:inline-flex;align-items:center;gap:4px;">⚠️ ${formattedDate} · Salone Chiuso (Aperto Mar–Sab)</span>`;
            } else {
                dateDisplay.innerHTML = `<span style="color:var(--cba-accent,#A88243);font-weight:600;display:inline-flex;align-items:center;gap:4px;">📅 ${formattedDate}</span>`;
            }
        }

        if (dateInfo.isClosed) {
            staffSelect.disabled = true;
            staffSelect.innerHTML = `<option value="0">Salone chiuso in questa data</option>`;
            if (staffHint) {
                staffHint.innerHTML = `<span style="color:#DC2626;">Il salone è aperto dal martedì al sabato. Seleziona una data valida.</span>`;
            }
            if (submitBtn) submitBtn.disabled = true;
            return;
        }

        staffSelect.disabled = false;
        const availableStaff = getAvailableStaff();

        // Se l'operatrice precedentemente selezionata non è in turno per questa data/fascia, reimposta su "Prima disponibile"
        if (selectedStaffId > 0 && !availableStaff.some((st) => Number(st.id) === Number(selectedStaffId))) {
            selectedStaffId = 0;
        }

        if (availableStaff.length === 0) {
            staffSelect.innerHTML = `<option value="0">Nessuna operatrice disponibile per questo orario</option>`;
            staffSelect.disabled = true;
            if (staffHint) {
                staffHint.innerHTML = `
                    <div style="background:rgba(217,119,6,0.1);border:1px solid rgba(217,119,6,0.25);color:#B45309;padding:8px 12px;border-radius:8px;font-size:0.83rem;margin-top:4px;">
                        ⚠️ Nessuna operatrice è disponibile nella fascia del <strong>${periodName}</strong> per ${formattedDate}. Prova a selezionare un orario ${isMorning ? 'pomeridiano' : 'mattutino'} o un altro giorno.
                    </div>
                `;
            }
            if (submitBtn) submitBtn.disabled = true;
        } else {
            let optionsHtml = `<option value="0" ${selectedStaffId === 0 ? 'selected' : ''}>Prima disponibile (consigliata · ${availableStaff.length} in turno)</option>`;
            optionsHtml += availableStaff.map((st) => {
                const fullName = [st.first_name, st.last_name].filter(Boolean).join(' ') || st.display_name || 'Operatrice';
                const shiftVal = (st.shifts && st.shifts[dayKey]) || '';
                const shiftBadge = shiftVal === 'full' ? 'Tutto il giorno' : (isMorning ? 'Turno Mattina' : 'Turno Pomeriggio');
                return `<option value="${Number(st.id)}" ${Number(st.id) === Number(selectedStaffId) ? 'selected' : ''}>${escapeHtml(fullName)} (${shiftBadge})</option>`;
            }).join('');
            staffSelect.innerHTML = optionsHtml;

            if (staffHint) {
                staffHint.innerHTML = `
                    <span style="color:var(--cba-muted);font-size:0.83rem;display:inline-flex;align-items:center;gap:4px;">
                        <span class="material-symbols-outlined" style="font-size:15px;color:var(--cba-accent,#A88243);">check_circle</span>
                        Fascia oraria: <strong>${periodName}</strong> · <strong>${availableStaff.length}</strong> ${availableStaff.length === 1 ? 'operatrice disponibile' : 'operatrici disponibili'}
                    </span>
                `;
            }
            if (submitBtn) submitBtn.disabled = isSubmitting;
        }
    }

    function render() {
        const activeService = getSelectedService();

        viewport.innerHTML = `
            <div class="cba-dash">
                <section class="cba-card">
                    <div class="cba-row-between">
                        <div>
                            <span class="cba-pill">Prenotazione Online</span>
                            <h2 class="cba-card__title" style="margin-top:10px;">Prenota il tuo Trattamento</h2>
                            <p class="cba-card__desc">Scegli servizio, operatrice, giorno e orario preferiti.</p>
                        </div>
                        <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-back-client-home">
                            Home
                        </button>
                    </div>

                    ${isLoading ? `
                        <div style="margin-top:18px;">
                            <div class="cba-skeleton cba-skeleton--title"></div>
                            <div class="cba-skeleton cba-skeleton--text"></div>
                        </div>
                    ` : createdBooking ? `
                        <div class="cba-invite-box" style="margin-top:18px;">
                            <span class="cba-pill">Richiesta Inviata</span>
                            <h3 class="cba-card__title" style="margin-top:10px;font-size:1.15rem;">
                                ${escapeHtml(createdBooking.service_name || activeService?.name || 'Trattamento')}
                            </h3>
                            <p class="cba-card__desc" style="margin-top:6px;">
                                Data: <strong>${escapeHtml(createdBooking.booking_date)}</strong> alle <strong>${escapeHtml(createdBooking.start_time)}</strong>
                                ${createdBooking.end_time ? ` (${escapeHtml(createdBooking.start_time)} – ${escapeHtml(createdBooking.end_time)})` : ''}
                            </p>
                            <p class="cba-card__desc" style="margin-top:4px;">
                                Stato: <strong>${createdBooking.status === 'confirmed' ? 'Confermato' : 'In attesa di conferma'}</strong>
                            </p>
                            <div class="cba-grid-2" style="margin-top:16px;">
                                <button type="button" class="cba-btn cba-btn--primary" id="cba-book-another">
                                    Prenota un altro servizio
                                </button>
                                <button type="button" class="cba-btn cba-btn--secondary" id="cba-book-done">
                                    Torna alla Home
                                </button>
                            </div>
                        </div>
                    ` : services.length === 0 ? `
                        <div class="cba-empty-box" style="margin-top:16px;">
                            <strong>Nessun servizio disponibile al momento</strong>
                            <p class="cba-card__desc" style="margin-top:4px;">Torna alla Home o contatta il salone per prenotare.</p>
                        </div>
                    ` : `
                        <form id="cba-client-booking-form" class="cba-form" style="margin-top:18px;" novalidate>
                            <!-- Passo 1: Servizio -->
                            <div class="cba-field">
                                <label class="cba-label" for="cba-book-service">1. Scegli il Servizio *</label>
                                <select id="cba-book-service" name="service_id" class="cba-input" required>
                                    ${services.map((srv) => `
                                        <option value="${Number(srv.id)}" ${Number(srv.id) === Number(selectedServiceId) ? 'selected' : ''}>
                                             ${escapeHtml(srv.name)} (${Number(srv.duration_min || 30)} min · ${escapeHtml(formatPrice(srv.price, srv.price_max, srv.price_per_gram))})
                                        </option>
                                    `).join('')}
                                </select>
                                ${activeService ? `
                                    <p class="cba-card__desc" style="margin-top:6px;">
                                        ${escapeHtml(activeService.category || 'Trattamento')} · Durata ${Number(activeService.duration_min || 30)} min · ${escapeHtml(formatPrice(activeService.price, activeService.price_max, activeService.price_per_gram))}
                                        ${activeService.description ? `<br>${escapeHtml(activeService.description)}` : ''}
                                    </p>
                                ` : ''}
                            </div>

                            <!-- Passo 2: Giorno -->
                            <div class="cba-field">
                                <label class="cba-label" for="cba-book-date">2. Scegli il Giorno *</label>
                                <input id="cba-book-date" name="booking_date" type="date" class="cba-input" min="${escapeHtml(minBookingDate)}" value="${escapeHtml(bookingDate)}" required>
                                <div id="cba-book-date-display" style="margin-top:6px;font-size:0.88rem;"></div>
                            </div>

                            <!-- Passo 3: Orario con fasce Mattina e Pomeriggio -->
                            <div class="cba-field">
                                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
                                    <label class="cba-label" for="cba-book-time" style="margin-bottom:0;">3. Scegli l'Orario *</label>
                                    <span id="cba-book-period-badge" class="cba-pill cba-pill--muted" style="font-size:0.75rem;"></span>
                                </div>
                                <input id="cba-book-time" name="start_time" type="time" class="cba-input" min="09:00" max="19:00" step="900" value="${escapeHtml(startTime)}" style="max-width:160px;margin-bottom:10px;" required>

                                <div class="cba-slot-groups">
                                    <div class="cba-slot-group">
                                        <span class="cba-slot-group__title">☀️ Mattina (09:00 – 13:00)</span>
                                        <div class="cba-slot-group__btns">
                                            ${MORNING_SLOTS.map((slot) => `
                                                <button type="button" class="cba-btn cba-btn--sm ${startTime === slot ? 'cba-btn--primary' : 'cba-btn--secondary'} cba-quick-slot" data-slot="${slot}">
                                                    ${slot}
                                                </button>
                                            `).join('')}
                                        </div>
                                    </div>
                                    <div class="cba-slot-group">
                                        <span class="cba-slot-group__title">🌙 Pomeriggio (14:30 – 19:30)</span>
                                        <div class="cba-slot-group__btns">
                                            ${AFTERNOON_SLOTS.map((slot) => `
                                                <button type="button" class="cba-btn cba-btn--sm ${startTime === slot ? 'cba-btn--primary' : 'cba-btn--secondary'} cba-quick-slot" data-slot="${slot}">
                                                    ${slot}
                                                </button>
                                            `).join('')}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Passo 4: Operatrice (filtrata per turno e servizio) -->
                            <div class="cba-field">
                                <label class="cba-label" for="cba-book-staff">4. Scegli l'Operatrice</label>
                                <select id="cba-book-staff" name="staff_id" class="cba-input">
                                    <option value="0">Caricamento operatrici in turno...</option>
                                </select>
                                <div id="cba-book-staff-hint" class="cba-form-hint" style="margin-top:6px;"></div>
                            </div>

                            <!-- Note Salone -->
                            <div class="cba-field">
                                <label class="cba-label" for="cba-book-note">Note per il salone (opzionale)</label>
                                <textarea id="cba-book-note" name="client_note" rows="2" class="cba-input" placeholder="Es. preferenze sul colore, esigenze particolari...">${escapeHtml(clientNote)}</textarea>
                            </div>

                            <button type="submit" class="cba-btn cba-btn--primary" id="cba-book-submit" ${isSubmitting ? 'disabled' : ''}>
                                ${isSubmitting ? 'Invio prenotazione...' : 'Conferma Richiesta di Prenotazione'}
                            </button>
                        </form>
                    `}
                </section>
            </div>
        `;

        if (!isLoading && !createdBooking && services.length > 0) {
            updateStaffSelect();
        }

        document.getElementById('cba-back-client-home')?.addEventListener('click', () => navigateTo('/app'));
        document.getElementById('cba-book-done')?.addEventListener('click', () => navigateTo('/app'));
        document.getElementById('cba-book-another')?.addEventListener('click', () => {
            createdBooking = null;
            render();
        });

        const serviceSelect = document.getElementById('cba-book-service');
        serviceSelect?.addEventListener('change', (e) => {
            selectedServiceId = Number(e.target.value || 0);
            render();
        });

        const staffSelect = document.getElementById('cba-book-staff');
        staffSelect?.addEventListener('change', (e) => {
            selectedStaffId = Number(e.target.value || 0);
        });

        const dateInput = document.getElementById('cba-book-date');
        const onDateChange = (e) => {
            bookingDate = String(e.target.value || '').trim();
            updateStaffSelect();
        };
        dateInput?.addEventListener('input', onDateChange);
        dateInput?.addEventListener('change', onDateChange);

        const syncSlotButtons = (activeSlot) => {
            viewport.querySelectorAll('.cba-quick-slot').forEach((b) => {
                const isSelected = b.getAttribute('data-slot') === activeSlot;
                b.classList.toggle('cba-btn--primary', isSelected);
                b.classList.toggle('cba-btn--secondary', !isSelected);
            });
        };

        const timeInput = document.getElementById('cba-book-time');
        const onTimeChange = (e) => {
            startTime = normalizeTimeHHMM(e.target.value);
            syncSlotButtons(startTime);
            updateStaffSelect();
        };
        timeInput?.addEventListener('input', onTimeChange);
        timeInput?.addEventListener('change', onTimeChange);

        viewport.querySelectorAll('.cba-quick-slot').forEach((btn) => {
            btn.addEventListener('click', () => {
                const slot = btn.getAttribute('data-slot');
                if (!slot) return;
                startTime = slot;
                if (timeInput) timeInput.value = slot;
                syncSlotButtons(slot);
                updateStaffSelect();
            });
        });

        document.getElementById('cba-book-note')?.addEventListener('input', (e) => {
            clientNote = String(e.target.value || '');
        });

        document.getElementById('cba-client-booking-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (isSubmitting) return;

            const currentService = getSelectedService();
            const serviceIdToSend = Number(serviceSelect?.value || selectedServiceId || currentService?.id || 0);
            const staffIdToSend = Number(staffSelect?.value || selectedStaffId || 0);
            const dateToSend = String(document.getElementById('cba-book-date')?.value || bookingDate || '').trim();
            const rawTime = String(document.getElementById('cba-book-time')?.value || startTime || '').trim();
            const timeToSend = normalizeTimeHHMM(rawTime);
            const noteToSend = String(document.getElementById('cba-book-note')?.value || clientNote || '').trim();

            if (!serviceIdToSend) {
                showToast('Seleziona un servizio.');
                return;
            }
            if (!dateToSend || !timeToSend) {
                showToast('Seleziona giorno e orario.');
                return;
            }

            const dateInfo = parseBookingDateInfo(dateToSend);
            if (dateInfo.isClosed) {
                showToast('Il salone è chiuso la domenica e il lunedì. Scegli un giorno da martedì a sabato.');
                return;
            }

            const available = getAvailableStaff();
            if (available.length === 0) {
                showToast('Nessuna operatrice è in turno per l\'orario selezionato. Scegli un altro orario.');
                return;
            }

            isSubmitting = true;
            render();

            try {
                const res = await apiFetch('bookings', {
                    method: 'POST',
                    body: JSON.stringify({
                        service_id: serviceIdToSend,
                        staff_id: staffIdToSend,
                        booking_date: dateToSend,
                        start_time: timeToSend,
                        client_note: noteToSend
                    })
                });

                if (res.ok && res.data) {
                    createdBooking = {
                        ...res.data,
                        service_name: currentService?.name || 'Trattamento'
                    };
                    showToast('Prenotazione inviata con successo!');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                isSubmitting = false;
                render();
            }
        });
    }

    render();

    (async () => {
        try {
            const [servicesRes, staffRes] = await Promise.allSettled([
                apiFetch('services'),
                apiFetch('staff')
            ]);

            if (servicesRes.status === 'fulfilled' && servicesRes.value?.ok && Array.isArray(servicesRes.value.data)) {
                services = servicesRes.value.data.filter((s) => Number(s.is_active ?? 1) === 1);
                if (selectedServiceId > 0 && !services.some((s) => Number(s.id) === selectedServiceId)) {
                    selectedServiceId = services[0] ? Number(services[0].id) : 0;
                } else if (!selectedServiceId && services[0]) {
                    selectedServiceId = Number(services[0].id);
                }
            }

            if (staffRes.status === 'fulfilled' && staffRes.value?.ok && Array.isArray(staffRes.value.data?.items)) {
                staffMembers = staffRes.value.data.items;
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            isLoading = false;
            render();
        }
    })();
}
