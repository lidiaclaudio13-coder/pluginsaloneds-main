12. assets/js/modules/staff.js

'use strict';

import { apiFetch, showToast } from '../app.js?ver=3.5.0';
import { ITALIAN_MONTHS, STATUS_LABELS, escapeHtml as esc, formatDateIt, formatPrice } from '../utils.js?ver=3.5.0';

const ROLE_NAMES = {
    administrator: 'Super Admin (Dev)',
    business_owner: 'Titolare',
    business_staff: 'Operatrice'
};

const WEEK_DAYS = [
    { key: '2', label: 'Martedì' },
    { key: '3', label: 'Mercoledì' },
    { key: '4', label: 'Giovedì' },
    { key: '5', label: 'Venerdì' },
    { key: '6', label: 'Sabato' }
];

function getSalonWeekDates(refDate = new Date(), weekOffset = 0) {
    const d = new Date(refDate);
    if (weekOffset !== 0) d.setDate(d.getDate() + (weekOffset * 7));
    const day = d.getDay();
    const diffToTuesday = day === 0 ? 2 : (day === 1 ? 1 : -(day - 2));
    const tuesday = new Date(d);
    tuesday.setDate(d.getDate() + diffToTuesday);

    const now = new Date();
    const todayIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    const dates = {};

    WEEK_DAYS.forEach((wd, index) => {
        const cur = new Date(tuesday);
        cur.setDate(tuesday.getDate() + index);
        const dayNumber = cur.getDate();
        const monthName = ITALIAN_MONTHS[cur.getMonth()];
        const y = cur.getFullYear();
        const dateIso = `${y}-${String(cur.getMonth() + 1).padStart(2, '0')}-${String(dayNumber).padStart(2, '0')}`;
        dates[wd.key] = {
            formatted: `${dayNumber} ${monthName}`,
            year: y,
            isToday: dateIso === todayIso
        };
    });

    return dates;
}

const getDayFlags = (val) => ({
    morning: val === 'morning' || val === 'full',
    afternoon: val === 'afternoon' || val === 'full'
});

const flagsToShift = (morning, afternoon) =>
    morning && afternoon ? 'full' : morning ? 'morning' : afternoon ? 'afternoon' : '';

const getShiftStatusLabel = (val) =>
    val === 'full' ? 'Tutta giornata' : val === 'morning' ? 'Solo Mattina' : val === 'afternoon' ? 'Solo Pomeriggio' : 'Riposo';

const countActiveDays = (shifts = {}) => WEEK_DAYS.filter((d) => Boolean(shifts[d.key])).length;

const getFullName = (m) => [m.first_name, m.last_name].filter(Boolean).join(' ') || m.display_name || 'Operatrice';

function renderAppointmentCards(items, loading, emptyTitle, emptyDesc) {
    if (loading) return `<p class="cba-card__desc">Caricamento appuntamenti...</p>`;
    if (!items.length) {
        return `
            <div class="cba-empty-box">
                <strong>${esc(emptyTitle)}</strong>
                <p class="cba-card__desc" style="margin-top:4px;">${esc(emptyDesc)}</p>
            </div>
        `;
    }

    return `
        <div class="cba-appt-list">
            ${items.map((item) => `
                <div class="cba-appt-row">
                    <div class="cba-appt-row__time">
                        <strong>${esc(item.start_time || '--:--')}</strong>
                        <span>${esc(formatDateIt(item.date))}</span>
                    </div>
                    <div class="cba-appt-row__info">
                        <strong>${esc(item.client_name)}</strong>
                        <span>${esc(item.service_name)}${item.price ? ` · €${esc(item.price)}` : ''}</span>
                    </div>
                    <span class="cba-appt-badge is-${esc(item.status)}">${esc(STATUS_LABELS[item.status] || item.status)}</span>
                </div>
            `).join('')}
        </div>
    `;
}

function renderShiftsTab(member, ctx) {
    const weekDates = getSalonWeekDates(new Date(), ctx.shiftWeekOffset);
    const weekStartLabel = weekDates['2']?.formatted || '';
    const weekEndLabel = weekDates['6'] ? `${weekDates['6'].formatted} ${weekDates['6'].year}` : '';

    return `
        <section class="cba-card">
            <div class="cba-shifts-panel__top" style="margin-bottom:14px;">
                <div>
                    <h3 class="cba-card__title" style="font-size:1.1rem;">Turni Settimanali (Martedì – Sabato)</h3>
                    <p class="cba-card__desc">Seleziona <strong>Mattina</strong>, <strong>Pomeriggio</strong> o entrambi i turni per ciascun giorno di lavoro.</p>
                </div>
            </div>

            <div class="cba-shift-week-nav">
                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-shift-prev-week" title="Settimana precedente">
                    <span class="material-symbols-outlined" style="font-size:16px;">chevron_left</span> Prec.
                </button>
                <div class="cba-shift-week-info">
                    <div class="cba-shift-week-title">Settimana dal <strong>${esc(weekStartLabel)}</strong> al <strong>${esc(weekEndLabel)}</strong></div>
                    <div class="cba-shift-week-sub">
                        ${ctx.shiftWeekOffset === 0
                            ? `<span class="cba-pill cba-pill--sm cba-pill--success" style="font-size:10px;padding:2px 8px;">Settimana in corso</span>`
                            : `<button type="button" class="cba-link-btn" id="cba-shift-current-week" style="font-size:0.75rem;">← Torna a questa settimana</button>`}
                    </div>
                </div>
                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-shift-next-week" title="Settimana successiva">
                    Succ. <span class="material-symbols-outlined" style="font-size:16px;">chevron_right</span>
                </button>
            </div>

            <div class="cba-shifts-presets" style="margin-bottom:14px;">
                <button type="button" class="cba-preset-btn" data-preset="full-week">Tutta settimana</button>
                <button type="button" class="cba-preset-btn" data-preset="mornings">Solo Mattine</button>
                <button type="button" class="cba-preset-btn" data-preset="afternoons">Solo Pomeriggi</button>
                <button type="button" class="cba-preset-btn" data-preset="clear">Azzera (Riposo)</button>
            </div>

            <div class="cba-shifts-grid" style="margin-bottom:16px;">
                ${WEEK_DAYS.map((day) => {
                    const currentVal = ctx.draftShifts[day.key] || '';
                    const flags = getDayFlags(currentVal);
                    const dateInfo = weekDates[day.key];
                    const dateFormatted = dateInfo?.formatted || '';
                    const isToday = Boolean(dateInfo?.isToday);

                    return `
                        <div class="cba-shift-day ${isToday ? 'cba-shift-day--today' : ''}">
                            <div class="cba-shift-day__head">
                                <span class="cba-shift-day__name">
                                    <strong>${esc(day.label)} ${esc(dateFormatted)}</strong>
                                    ${isToday ? `<span class="cba-shift-today-badge">Oggi</span>` : ''}
                                </span>
                                <span class="cba-shift-day__state ${currentVal ? 'is-active' : ''}">${esc(getShiftStatusLabel(currentVal))}</span>
                            </div>
                            <div class="cba-shift-toggles" role="group" aria-label="Turni ${esc(day.label)} ${esc(dateFormatted)}">
                                <button type="button" class="cba-shift-toggle ${flags.morning ? 'is-selected' : ''}" data-day="${day.key}" data-part="morning">☀️ Mattina (09:00 – 13:00)</button>
                                <button type="button" class="cba-shift-toggle ${flags.afternoon ? 'is-selected' : ''}" data-day="${day.key}" data-part="afternoon">🌙 Pomeriggio (14:30 – 19:30)</button>
                            </div>
                        </div>
                    `;
                }).join('')}
            </div>

            <button type="button" class="cba-btn cba-btn--primary" id="cba-save-shifts-btn" ${ctx.isSavingShifts ? 'disabled' : ''}>
                ${ctx.isSavingShifts ? 'Salvataggio turni...' : `Salva Turni di ${esc(member.first_name || 'Operatrice')}`}
            </button>
        </section>
    `;
}

function renderServicesTab(member, fullName, ctx) {
    return `
        <section class="cba-card">
            <h3 class="cba-card__title" style="font-size:1.1rem;">Servizi Eseguiti</h3>
            <p class="cba-card__desc" style="margin-bottom:14px;">
                Seleziona i trattamenti che <strong>${esc(member.first_name || fullName)}</strong> può eseguire. Se non selezioni nulla, è abilitata a tutti i servizi del salone.
            </p>
            ${ctx.catalogServices.length === 0 ? `
                <div class="cba-empty-box">
                    <strong>Nessun servizio in listino</strong>
                    <p class="cba-card__desc" style="margin-top:4px;">Aggiungi prima i trattamenti nella sezione <strong>Gestione Negozio → Servizi</strong>.</p>
                </div>
            ` : `
                <div class="cba-list" style="margin-bottom:14px;">
                    ${ctx.catalogServices.map((srv) => `
                        <label class="cba-checkbox-row" style="padding:10px 12px;border:1px solid var(--cba-border);border-radius:10px;background:var(--cba-bg);">
                            <input type="checkbox" class="cba-srv-check" value="${srv.id}" ${ctx.draftServices.includes(Number(srv.id)) ? 'checked' : ''}>
                            <span>
                                <strong>${esc(srv.name)}</strong>
                                <span class="cba-card__desc" style="display:block;">${srv.duration_min} min · ${esc(formatPrice(srv.price || 0, srv.price_max, srv.price_per_gram))}</span>
                            </span>
                        </label>
                    `).join('')}
                </div>
                <button type="button" class="cba-btn cba-btn--primary" id="cba-save-services-btn" ${ctx.isSavingServices ? 'disabled' : ''}>
                    ${ctx.isSavingServices ? 'Salvataggio...' : 'Salva Servizi Abilitati'}
                </button>
            `}
        </section>
    `;
}

function renderEditProfileTab(member, fullName, ctx) {
    return `
        <section class="cba-card">
            <h3 class="cba-card__title" style="font-size:1.1rem; margin-bottom:12px;">Modifica Profilo Operatrice</h3>
            <form id="cba-edit-staff-form" class="cba-staff-form">
                <div class="cba-field" style="margin-bottom:14px;">
                    <label class="cba-label">Foto Profilo (Sito Vetrina &amp; Dashboard)</label>
                    <div style="display:flex;align-items:center;gap:14px;margin-top:6px;">
                        <div id="cba-edit-avatar-preview" style="width:72px;height:72px;border-radius:50%;overflow:hidden;background:var(--cba-surface);border:2px solid var(--cba-border);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            ${member.avatar_url
                                ? `<img src="${esc(member.avatar_url)}" alt="${esc(fullName)}" style="width:100%;height:100%;object-fit:cover;" />`
                                : `<span class="material-symbols-outlined" style="font-size:36px;color:var(--cba-muted);">account_circle</span>`}
                        </div>
                        <div style="flex:1;">
                            <input type="file" id="cba-edit-avatar-file" accept="image/*" style="display:none;">
                            <input type="hidden" id="cba-edit-avatar-url" name="avatar_url" value="${esc(member.avatar_url || '')}">
                            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                <button type="button" class="cba-btn cba-btn--secondary cba-btn--sm" id="cba-edit-avatar-btn">
                                    <span class="material-symbols-outlined" style="font-size:16px;">upload</span> Scegli Foto
                                </button>
                                ${member.avatar_url ? `<button type="button" class="cba-btn cba-btn--ghost cba-btn--sm" id="cba-remove-avatar-btn" style="color:var(--cba-danger,#DC2626);">Rimuovi Foto</button>` : ''}
                            </div>
                            <span class="cba-form-hint" id="cba-avatar-file-name" style="margin-top:5px;display:block;font-size:0.8rem;color:var(--cba-muted);">
                                ${member.avatar_url ? 'Immagine caricata. Clicca su "Scegli Foto" per sostituirla.' : 'Seleziona un\'immagine da allegare (JPG, PNG o WebP).'}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="cba-staff-form__row">
                    <div class="cba-field">
                        <label class="cba-label" for="cba-edit-first">Nome *</label>
                        <input class="cba-input" id="cba-edit-first" name="first_name" type="text" required value="${esc(member.first_name)}">
                    </div>
                    <div class="cba-field">
                        <label class="cba-label" for="cba-edit-last">Cognome</label>
                        <input class="cba-input" id="cba-edit-last" name="last_name" type="text" value="${esc(member.last_name)}">
                    </div>
                </div>

                <div class="cba-field">
                    <label class="cba-label" for="cba-edit-description">Breve Descrizione (Sito Vetrina)</label>
                    <textarea class="cba-input" id="cba-edit-description" name="description" rows="3" placeholder="Es. Specialista nelle schiariture baciate dal sole e armocromia personalizzata del capello.">${esc(member.description || '')}</textarea>
                    <span class="cba-form-hint" style="margin-top:4px;display:block;font-size:0.8rem;color:var(--cba-muted);">
                        Questa descrizione viene mostrata nella sezione &quot;I Nostri Maestri Artigiani&quot; della home page del sito vetrina.
                    </span>
                </div>

                ${member.role !== 'administrator' ? `
                    <div class="cba-field">
                        <label class="cba-label" for="cba-edit-role">Ruolo nell'App *</label>
                        <select class="cba-input" id="cba-edit-role" name="role">
                            <option value="business_staff" ${member.role === 'business_staff' ? 'selected' : ''}>Operatrice (Agenda e Clienti)</option>
                            <option value="business_owner" ${member.role === 'business_owner' ? 'selected' : ''}>Titolare (Controllo totale salone)</option>
                        </select>
                    </div>
                ` : ''}

                <div class="cba-staff-form__row">
                    <div class="cba-field">
                        <label class="cba-label" for="cba-edit-phone">Telefono</label>
                        <input class="cba-input" id="cba-edit-phone" name="phone" type="tel" value="${esc(member.phone)}">
                    </div>
                    <div class="cba-field">
                        <label class="cba-label" for="cba-edit-email">Email</label>
                        <input class="cba-input" id="cba-edit-email" name="email" type="email" value="${esc(member.email)}">
                    </div>
                </div>

                <div class="cba-field">
                    <label class="cba-label" for="cba-edit-pass">Nuova Password (opzionale)</label>
                    <input class="cba-input" id="cba-edit-pass" name="password" type="password" minlength="6" placeholder="Lascia vuoto per non modificarla">
                </div>

                <button type="submit" class="cba-btn cba-btn--primary" ${ctx.isUpdatingProfile ? 'disabled' : ''}>
                    ${ctx.isUpdatingProfile ? 'Salvataggio...' : 'Salva Modifiche'}
                </button>
            </form>
        </section>

        ${member.role !== 'administrator' ? `
            <section class="cba-card cba-danger-card">
                <h3 class="cba-card__title" style="font-size:1.05rem; color:#9E2A2B;">Elimina Profilo</h3>
                <p class="cba-card__desc" style="margin-bottom:12px;">
                    Rimuove definitivamente l'accesso di <strong>${esc(fullName)}</strong> dall'app del salone.
                </p>
                ${!ctx.confirmDelete ? `
                    <button type="button" class="cba-btn cba-btn--danger-outline" id="cba-ask-delete-btn">Elimina Operatrice</button>
                ` : `
                    <div class="cba-danger-confirm">
                        <p class="cba-card__desc" style="color:#9E2A2B; font-weight:600; margin-bottom:10px;">
                            Confermi l'eliminazione definitiva di ${esc(fullName)}?
                        </p>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="cba-btn cba-btn--danger" id="cba-confirm-delete-btn" ${ctx.isDeleting ? 'disabled' : ''}>
                                ${ctx.isDeleting ? 'Eliminazione...' : 'Sì, Elimina'}
                            </button>
                            <button type="button" class="cba-btn cba-btn--ghost" id="cba-cancel-delete-btn" ${ctx.isDeleting ? 'disabled' : ''}>Annulla</button>
                        </div>
                    </div>
                `}
            </section>
        ` : ''}
    `;
}

export async function renderStaffView(viewport) {
    const ctx = {
        members: [],
        catalogServices: [],
        isLoading: true,
        isFormOpen: false,
        isSubmitting: false,
        selectedMemberId: null,
        activeTab: 'upcoming',
        draftShifts: {},
        draftServices: [],
        shiftWeekOffset: 0,
        isSavingShifts: false,
        isSavingServices: false,
        isUpdatingProfile: false,
        confirmDelete: false,
        isDeleting: false,
        appointments: { loading: false, upcoming: [], history: [] }
    };

    const loadAppointments = async (memberId) => {
        ctx.appointments = { loading: true, upcoming: [], history: [] };
        render();
        try {
            const res = await apiFetch(`staff/${memberId}/appointments`);
            if (res.ok && res.data) {
                ctx.appointments = {
                    loading: false,
                    upcoming: Array.isArray(res.data.upcoming) ? res.data.upcoming : [],
                    history: Array.isArray(res.data.history) ? res.data.history : []
                };
            } else {
                ctx.appointments.loading = false;
            }
        } catch {
            ctx.appointments.loading = false;
        }
        render();
    };

    const toggleBookable = async (id) => {
        try {
            const res = await apiFetch(`staff/${id}/toggle-bookable`, { method: 'POST' });
            if (res.ok && res.data?.items) {
                ctx.members = res.data.items;
                showToast('Stato agenda aggiornato.');
                render();
            }
        } catch (err) {
            showToast(err.message);
        }
    };

    const bindOperatorDetail = (member) => {
        document.getElementById('cba-back-to-team')?.addEventListener('click', () => {
            ctx.selectedMemberId = null;
            ctx.confirmDelete = false;
            render();
        });
        document.getElementById('cba-detail-toggle-bookable')?.addEventListener('click', () => toggleBookable(member.id));

        viewport.querySelectorAll('[data-op-tab]').forEach((tabBtn) => {
            tabBtn.addEventListener('click', () => {
                ctx.activeTab = tabBtn.getAttribute('data-op-tab') || 'upcoming';
                ctx.confirmDelete = false;
                render();
            });
        });

        viewport.querySelectorAll('.cba-shift-toggle').forEach((btn) => {
            btn.addEventListener('click', () => {
                const day = btn.getAttribute('data-day');
                const part = btn.getAttribute('data-part');
                if (!day || !part) return;
                const flags = getDayFlags(ctx.draftShifts[day] || '');
                if (part === 'morning') flags.morning = !flags.morning;
                if (part === 'afternoon') flags.afternoon = !flags.afternoon;
                ctx.draftShifts[day] = flagsToShift(flags.morning, flags.afternoon);
                render();
            });
        });

        document.getElementById('cba-shift-prev-week')?.addEventListener('click', () => { ctx.shiftWeekOffset--; render(); });
        document.getElementById('cba-shift-next-week')?.addEventListener('click', () => { ctx.shiftWeekOffset++; render(); });
        document.getElementById('cba-shift-current-week')?.addEventListener('click', () => { ctx.shiftWeekOffset = 0; render(); });

        viewport.querySelectorAll('[data-preset]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const presetMap = { 'full-week': 'full', mornings: 'morning', afternoons: 'afternoon', clear: '' };
                const val = presetMap[btn.getAttribute('data-preset')] ?? '';
                ctx.draftShifts = Object.fromEntries(WEEK_DAYS.map((d) => [d.key, val]));
                render();
            });
        });

        document.getElementById('cba-save-shifts-btn')?.addEventListener('click', async () => {
            if (ctx.isSavingShifts) return;
            ctx.isSavingShifts = true;
            render();
            try {
                const res = await apiFetch(`staff/${member.id}/shifts`, {
                    method: 'POST',
                    body: JSON.stringify({ shifts: ctx.draftShifts })
                });
                if (res.ok && res.data?.items) {
                    ctx.members = res.data.items;
                    const updated = ctx.members.find((m) => m.id === member.id);
                    if (updated) ctx.draftShifts = { ...(updated.shifts || {}) };
                    showToast('Turni salvati con successo.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                ctx.isSavingShifts = false;
                render();
            }
        });

        viewport.querySelectorAll('.cba-srv-check').forEach((chk) => {
            chk.addEventListener('change', () => {
                const srvId = Number(chk.value);
                ctx.draftServices = chk.checked
                    ? (ctx.draftServices.includes(srvId) ? ctx.draftServices : [...ctx.draftServices, srvId])
                    : ctx.draftServices.filter((id) => id !== srvId);
            });
        });

        document.getElementById('cba-save-services-btn')?.addEventListener('click', async () => {
            if (ctx.isSavingServices) return;
            ctx.isSavingServices = true;
            render();
            try {
                const res = await apiFetch(`staff/${member.id}/update`, {
                    method: 'POST',
                    body: JSON.stringify({
                        first_name: member.first_name || member.display_name,
                        last_name: member.last_name || '',
                        role: member.role,
                        phone: member.phone || '',
                        email: member.email || '',
                        services: ctx.draftServices
                    })
                });
                if (res.ok && res.data?.items) {
                    ctx.members = res.data.items;
                    const updated = ctx.members.find((m) => m.id === member.id);
                    if (updated) ctx.draftServices = Array.isArray(updated.services) ? [...updated.services] : [];
                    showToast('Servizi operatrice salvati.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                ctx.isSavingServices = false;
                render();
            }
        });

        const avatarFileInput = document.getElementById('cba-edit-avatar-file');
        const avatarPreview = document.getElementById('cba-edit-avatar-preview');
        const avatarUrlInput = document.getElementById('cba-edit-avatar-url');
        const avatarFileName = document.getElementById('cba-avatar-file-name');

        document.getElementById('cba-edit-avatar-btn')?.addEventListener('click', () => avatarFileInput?.click());
        avatarFileInput?.addEventListener('change', () => {
            const file = avatarFileInput.files?.[0];
            if (!file) return;
            if (avatarFileName) avatarFileName.textContent = `File selezionato: ${file.name}`;
            if (avatarPreview) {
                avatarPreview.innerHTML = `<img src="${URL.createObjectURL(file)}" alt="Anteprima" style="width:100%;height:100%;object-fit:cover;" />`;
            }
        });

        document.getElementById('cba-remove-avatar-btn')?.addEventListener('click', () => {
            if (avatarFileInput) avatarFileInput.value = '';
            if (avatarUrlInput) avatarUrlInput.value = '';
            if (avatarFileName) avatarFileName.textContent = 'Foto rimossa. Salva le modifiche per confermare.';
            if (avatarPreview) {
                avatarPreview.innerHTML = `<span class="material-symbols-outlined" style="font-size:36px;color:var(--cba-muted);">account_circle</span>`;
            }
        });

        document.getElementById('cba-edit-staff-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (ctx.isUpdatingProfile) return;
            const formEl = e.currentTarget;
            const submitBtn = formEl.querySelector('button[type="submit"]');
            const fd = new FormData(formEl);
            let uploadedAvatarUrl = String(fd.get('avatar_url') || '').trim();

            ctx.isUpdatingProfile = true;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Salvataggio...';
            }

            try {
                if (avatarFileInput?.files?.[0]) {
                    const uploadData = new FormData();
                    uploadData.append('file', avatarFileInput.files[0]);
                    const uploadRes = await apiFetch('staff/upload-avatar', { method: 'POST', body: uploadData });
                    if (uploadRes?.data?.image_url) uploadedAvatarUrl = uploadRes.data.image_url;
                }

                const res = await apiFetch(`staff/${member.id}/update`, {
                    method: 'POST',
                    body: JSON.stringify({
                        first_name: String(fd.get('first_name') || '').trim(),
                        last_name: String(fd.get('last_name') || '').trim(),
                        role: String(fd.get('role') || member.role),
                        phone: String(fd.get('phone') || '').trim(),
                        email: String(fd.get('email') || '').trim(),
                        password: String(fd.get('password') || ''),
                        description: String(fd.get('description') || '').trim(),
                        avatar_url: uploadedAvatarUrl
                    })
                });
                if (res.ok && res.data?.items) {
                    ctx.members = res.data.items;
                    showToast('Profilo e foto aggiornati con successo.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                ctx.isUpdatingProfile = false;
                render();
            }
        });

        document.getElementById('cba-ask-delete-btn')?.addEventListener('click', () => { ctx.confirmDelete = true; render(); });
        document.getElementById('cba-cancel-delete-btn')?.addEventListener('click', () => { ctx.confirmDelete = false; render(); });
        document.getElementById('cba-confirm-delete-btn')?.addEventListener('click', async () => {
            if (ctx.isDeleting) return;
            ctx.isDeleting = true;
            render();
            try {
                const res = await apiFetch(`staff/${member.id}/delete`, { method: 'POST' });
                if (res.ok && res.data?.items) {
                    ctx.members = res.data.items;
                    ctx.selectedMemberId = null;
                    ctx.confirmDelete = false;
                    showToast('Profilo eliminato.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                ctx.isDeleting = false;
                render();
            }
        });
    };

    const renderOperatorDetail = (member) => {
        const fullName = getFullName(member);
        const initial = fullName.charAt(0).toUpperCase();
        const roleLabel = ROLE_NAMES[member.role] || member.role;
        const activeDays = countActiveDays(member.shifts);
        const contactLine = [member.phone, member.email].filter(Boolean).join(' · ') || 'Nessun recapito inserito';
        const enabledSrvCount = Array.isArray(member.services) ? member.services.length : 0;

        let tabHtml = '';
        if (ctx.activeTab === 'upcoming') {
            tabHtml = `
                <section class="cba-card">
                    <h3 class="cba-card__title" style="font-size:1.1rem;">Appuntamenti in programma</h3>
                    <p class="cba-card__desc" style="margin-bottom:14px;">Prenotazioni future in cui la cliente ha scelto <strong>${esc(member.first_name || fullName)}</strong>.</p>
                    ${renderAppointmentCards(ctx.appointments.upcoming, ctx.appointments.loading, 'Nessun appuntamento in programma', 'Quando le clienti prenoteranno scegliendo questa operatrice, gli appuntamenti compariranno qui.')}
                </section>
            `;
        } else if (ctx.activeTab === 'shifts') {
            tabHtml = renderShiftsTab(member, ctx);
        } else if (ctx.activeTab === 'services') {
            tabHtml = renderServicesTab(member, fullName, ctx);
        } else if (ctx.activeTab === 'history') {
            tabHtml = `
                <section class="cba-card">
                    <h3 class="cba-card__title" style="font-size:1.1rem;">Storico appuntamenti</h3>
                    <p class="cba-card__desc" style="margin-bottom:14px;">Trattamenti già eseguiti o chiusi da <strong>${esc(member.first_name || fullName)}</strong>.</p>
                    ${renderAppointmentCards(ctx.appointments.history, ctx.appointments.loading, 'Nessuno storico disponibile', 'Gli appuntamenti completati da questa operatrice verranno archiviati in questa sezione.')}
                </section>
            `;
        } else {
            tabHtml = renderEditProfileTab(member, fullName, ctx);
        }

        viewport.innerHTML = `
            <div class="cba-dash">
                <div>
                    <button type="button" class="cba-back-btn" id="cba-back-to-team">
                        <span class="material-symbols-outlined">arrow_back</span>
                        Torna al Team
                    </button>
                </div>

                <section class="cba-card">
                    <div class="cba-op-header">
                        ${member.avatar_url
                            ? `<img src="${esc(member.avatar_url)}" alt="${esc(fullName)}" class="cba-op-header__avatar" style="object-fit:cover;border:2px solid var(--cba-accent,#A88243);" />`
                            : `<div class="cba-op-header__avatar">${esc(initial)}</div>`}
                        <div class="cba-op-header__meta">
                            <span class="cba-pill">${esc(roleLabel)}</span>
                            <h2 class="cba-card__title" style="margin-top:8px; margin-bottom:2px;">${esc(fullName)}</h2>
                            <p class="cba-card__desc">${esc(contactLine)}</p>
                            ${member.description ? `<p class="cba-card__desc" style="margin-top:6px;font-style:italic;color:var(--cba-text);font-size:0.83rem;">&ldquo;${esc(member.description)}&rdquo;</p>` : ''}
                        </div>
                        <button type="button" class="cba-status-toggle ${member.bookable ? 'is-online' : 'is-off'}" id="cba-detail-toggle-bookable">
                            ${member.bookable ? 'In agenda' : 'Solo gestione'}
                        </button>
                    </div>

                    <div class="cba-op-tabs" role="tablist">
                        <button type="button" class="cba-op-tab ${ctx.activeTab === 'upcoming' ? 'is-active' : ''}" data-op-tab="upcoming">In programma (${ctx.appointments.upcoming.length})</button>
                        <button type="button" class="cba-op-tab ${ctx.activeTab === 'shifts' ? 'is-active' : ''}" data-op-tab="shifts">Turni (${activeDays}g)</button>
                        <button type="button" class="cba-op-tab ${ctx.activeTab === 'services' ? 'is-active' : ''}" data-op-tab="services">Servizi (${enabledSrvCount === 0 ? 'Tutti' : enabledSrvCount})</button>
                        <button type="button" class="cba-op-tab ${ctx.activeTab === 'history' ? 'is-active' : ''}" data-op-tab="history">Storico (${ctx.appointments.history.length})</button>
                        <button type="button" class="cba-op-tab ${ctx.activeTab === 'edit' ? 'is-active' : ''}" data-op-tab="edit">Profilo</button>
                    </div>
                </section>

                ${tabHtml}
            </div>
        `;

        bindOperatorDetail(member);
    };

    const renderTeamList = () => {
        viewport.innerHTML = `
            <div class="cba-dash">
                <section class="cba-card">
                    <div class="cba-dash__section-head" style="margin-bottom:0;">
                        <div>
                            <span class="cba-pill">Area Titolare</span>
                            <h2 class="cba-card__title" style="margin-top:10px;">Team &amp; Operatrici</h2>
                            <p class="cba-card__desc">Seleziona una persona per aprire la sua scheda completa (turni, agenda e profilo).</p>
                        </div>
                        <button type="button" class="cba-btn cba-btn--primary" id="cba-toggle-staff-form">${ctx.isFormOpen ? 'Chiudi' : '+ Aggiungi'}</button>
                    </div>
                </section>

                ${ctx.isFormOpen ? `
                    <section class="cba-card cba-staff-form-card">
                        <h3 class="cba-card__title" style="font-size:1.15rem;">Nuovo Profilo Team</h3>
                        <form id="cba-create-staff-form" class="cba-staff-form">
                            <div class="cba-staff-form__row">
                                <div class="cba-field"><label class="cba-label" for="cba-staff-first">Nome *</label><input class="cba-input" id="cba-staff-first" name="first_name" type="text" required placeholder="es. Giulia"></div>
                                <div class="cba-field"><label class="cba-label" for="cba-staff-last">Cognome</label><input class="cba-input" id="cba-staff-last" name="last_name" type="text" placeholder="es. Rossi"></div>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="cba-staff-role">Ruolo nell'App *</label>
                                <select class="cba-input" id="cba-staff-role" name="role">
                                    <option value="business_staff">Operatrice (Agenda e Clienti)</option>
                                    <option value="business_owner">Titolare (Controllo totale salone)</option>
                                </select>
                            </div>
                            <div class="cba-staff-form__row">
                                <div class="cba-field"><label class="cba-label" for="cba-staff-phone">Telefono</label><input class="cba-input" id="cba-staff-phone" name="phone" type="tel" placeholder="es. 333 1234567"></div>
                                <div class="cba-field"><label class="cba-label" for="cba-staff-email">Email</label><input class="cba-input" id="cba-staff-email" name="email" type="email" placeholder="giulia@doublestyle.it"></div>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="cba-staff-description">Breve Descrizione (Sito Vetrina)</label>
                                <textarea class="cba-input" id="cba-staff-description" name="description" rows="2" placeholder="Es. Specialista nelle schiariture baciate dal sole e armocromia personalizzata del capello."></textarea>
                            </div>
                            <div class="cba-field"><label class="cba-label" for="cba-staff-pass">Password di accesso * (min. 6 caratteri)</label><input class="cba-input" id="cba-staff-pass" name="password" type="password" minlength="6" required placeholder="••••••••"></div>
                            <label class="cba-checkbox-row"><input type="checkbox" name="bookable" checked><span>Attiva come poltrona prenotabile in agenda</span></label>
                            <button type="submit" class="cba-btn cba-btn--primary" ${ctx.isSubmitting ? 'disabled' : ''}>${ctx.isSubmitting ? 'Creazione in corso...' : 'Crea Profilo Operatrice'}</button>
                        </form>
                    </section>
                ` : ''}

                <section class="cba-card">
                    <h3 class="cba-card__title" style="font-size:1.1rem; margin-bottom:12px;">Membri Attivi (${ctx.members.length})</h3>
                    <div class="cba-dash__team-list">
                        ${ctx.isLoading ? `<p class="cba-card__desc">Caricamento team in corso...</p>` : ctx.members.length === 0 ? `<p class="cba-card__desc">Nessun membro del team trovato.</p>` : ctx.members.map((m) => {
                            const fullName = getFullName(m);
                            const initial = fullName.charAt(0).toUpperCase();
                            const activeDays = countActiveDays(m.shifts);
                            const shiftsSummary = activeDays > 0 ? `${activeDays} ${activeDays === 1 ? 'giorno' : 'giorni'} in turno` : 'Nessun turno assegnato';
                            return `
                                <div class="cba-staff-item">
                                    <div class="cba-dash__team-row cba-staff-item__head" data-open-id="${m.id}" role="button" tabindex="0">
                                        ${m.avatar_url
                                            ? `<img src="${esc(m.avatar_url)}" alt="${esc(fullName)}" class="cba-dash__avatar" style="object-fit:cover;border-radius:50%;width:44px;height:44px;border:1px solid var(--cba-border);" />`
                                            : `<div class="cba-dash__avatar">${esc(initial)}</div>`}
                                        <div class="cba-dash__team-info">
                                            <strong>${esc(fullName)}</strong>
                                            <span>${esc(ROLE_NAMES[m.role] || m.role)} · <em class="cba-shift-summary ${activeDays === 0 ? 'is-empty' : ''}">${shiftsSummary}</em></span>
                                            ${m.description ? `<p style="margin:2px 0 0;font-size:0.78rem;color:var(--cba-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px;">${esc(m.description)}</p>` : ''}
                                        </div>
                                        <button type="button" class="cba-status-toggle ${m.bookable ? 'is-online' : 'is-off'}" data-toggle-id="${m.id}" title="Attiva/disattiva poltrona in agenda">${m.bookable ? 'In agenda' : 'Solo gestione'}</button>
                                        <span class="material-symbols-outlined cba-staff-item__chevron">chevron_right</span>
                                    </div>
                                </div>
                            `;
                        }).join('')}
                    </div>
                </section>
            </div>
        `;

        document.getElementById('cba-toggle-staff-form')?.addEventListener('click', () => {
            ctx.isFormOpen = !ctx.isFormOpen;
            render();
        });

        document.getElementById('cba-create-staff-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (ctx.isSubmitting) return;
            const formEl = e.currentTarget;
            const submitBtn = formEl.querySelector('button[type="submit"]');
            const fd = new FormData(formEl);

            ctx.isSubmitting = true;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Creazione in corso...';
            }
            try {
                const res = await apiFetch('staff', {
                    method: 'POST',
                    body: JSON.stringify({
                        first_name: String(fd.get('first_name') || '').trim(),
                        last_name: String(fd.get('last_name') || '').trim(),
                        role: String(fd.get('role') || 'business_staff'),
                        phone: String(fd.get('phone') || '').trim(),
                        email: String(fd.get('email') || '').trim(),
                        description: String(fd.get('description') || '').trim(),
                        password: String(fd.get('password') || ''),
                        bookable: fd.get('bookable') === 'on'
                    })
                });
                if (res.ok && res.data?.items) {
                    ctx.members = res.data.items;
                    ctx.isFormOpen = false;
                    showToast('Profilo creato con successo.');
                }
            } catch (err) {
                showToast(err.message);
            } finally {
                ctx.isSubmitting = false;
                render();
            }
        });

        viewport.querySelectorAll('[data-open-id]').forEach((row) => {
            row.addEventListener('click', (e) => {
                if (e.target.closest('[data-toggle-id]')) return;
                const member = ctx.members.find((item) => item.id === Number(row.getAttribute('data-open-id')));
                if (!member) return;
                ctx.selectedMemberId = member.id;
                ctx.activeTab = 'upcoming';
                ctx.draftShifts = { ...(member.shifts || {}) };
                ctx.draftServices = Array.isArray(member.services) ? [...member.services] : [];
                ctx.shiftWeekOffset = 0;
                ctx.confirmDelete = false;
                render();
                loadAppointments(member.id);
            });
        });

        viewport.querySelectorAll('[data-toggle-id]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const id = btn.getAttribute('data-toggle-id');
                if (id) toggleBookable(id);
            });
        });
    };

    const render = () => {
        if (ctx.selectedMemberId !== null) {
            const currentMember = ctx.members.find((m) => m.id === ctx.selectedMemberId);
            if (currentMember) return renderOperatorDetail(currentMember);
            ctx.selectedMemberId = null;
        }
        renderTeamList();
    };

    render();

    try {
        const [staffRes, servicesRes] = await Promise.allSettled([apiFetch('staff'), apiFetch('services')]);
        if (staffRes.status === 'fulfilled' && staffRes.value?.ok && staffRes.value.data?.items) {
            ctx.members = staffRes.value.data.items;
        } else if (staffRes.status === 'rejected') {
            showToast(staffRes.reason?.message || 'Errore caricamento team.');
        }
        if (servicesRes.status === 'fulfilled' && servicesRes.value?.ok && Array.isArray(servicesRes.value.data)) {
            ctx.catalogServices = servicesRes.value.data;
        }
    } finally {
        ctx.isLoading = false;
        render();
    }
}
