5. assets/js/modules/auth.js

'use strict';

import { apiFetch, showToast } from '../app.js?ver=3.5.0';
import { escapeHtml } from '../utils.js?ver=3.5.0';

export function renderAuthScreen(viewport, state, onSessionUpdated) {
    let activeTab = 'login';
    let otpPending = null;
    let firstAccessSetup = null;
    let selectedAuthMode = 'password';

    function render() {
        viewport.innerHTML = `
            <section class="cba-card">
                ${activeTab !== 'otp' && activeTab !== 'first_access' ? `
                    <div class="cba-tabs" role="tablist">
                        <button type="button" class="cba-tab ${activeTab === 'login' ? 'is-active' : ''}" data-tab="login">Accedi</button>
                        <button type="button" class="cba-tab ${activeTab === 'register' ? 'is-active' : ''}" data-tab="register">Registrati</button>
                    </div>
                ` : ''}

                ${activeTab === 'first_access' ? `
                    <div style="margin-bottom:16px;">
                        <span class="cba-pill">Primo Accesso</span>
                        <h3 class="cba-card__title" style="margin-top:10px;">Ciao ${escapeHtml(firstAccessSetup?.firstName || '')}!</h3>
                        <p class="cba-card__desc" style="margin-top:4px;">
                            Scegli come preferisci accedere all'app d'ora in poi:
                        </p>
                    </div>

                    <form id="cba-first-access-form" class="cba-form" novalidate>
                        <label class="cba-checkbox-row" style="padding:12px;border:1px solid var(--cba-border);border-radius:10px;background:var(--cba-bg);">
                            <input type="radio" name="auth_mode" value="password" ${selectedAuthMode === 'password' ? 'checked' : ''}>
                            <span><strong>Imposta una Password</strong> (accesso classico con cellulare e password)</span>
                        </label>

                        <label class="cba-checkbox-row" style="padding:12px;border:1px solid var(--cba-border);border-radius:10px;background:var(--cba-bg);">
                            <input type="radio" name="auth_mode" value="otp" ${selectedAuthMode === 'otp' ? 'checked' : ''}>
                            <span><strong>Codice OTP su WhatsApp</strong> (ricevi un codice a 4 cifre ad ogni accesso)</span>
                        </label>

                        ${selectedAuthMode === 'password' ? `
                            <div class="cba-field" style="margin-top:6px;">
                                <label class="cba-label" for="fa-pass">Nuova Password (min. 8 caratteri) *</label>
                                <input id="fa-pass" name="password" type="password" class="cba-input" autocomplete="new-password" minlength="8" placeholder="Almeno 8 caratteri" required>
                            </div>
                        ` : ''}

                        <button type="submit" class="cba-btn" id="cba-fa-submit">Completa e Entra nell'App</button>
                    </form>
                ` : activeTab === 'otp' ? `
                    <div style="text-align:center;margin-bottom:18px;">
                        <div style="width:60px;height:60px;border-radius:50%;background:rgba(37,211,102,0.12);color:#25D366;display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px;">
                            <span class="material-symbols-outlined" style="font-size:32px;">mark_chat_unread</span>
                        </div>
                        <h3 class="cba-card__title" style="margin-bottom:6px;">Verifica il tuo WhatsApp</h3>
                        <p class="cba-card__desc" style="font-size:0.92rem;line-height:1.45;">
                            Abbiamo inviato un codice di sicurezza a 6 cifre al numero:<br>
                            <strong style="color:var(--cba-text);font-size:1rem;">${escapeHtml(otpPending?.phone || '')}</strong>
                        </p>
                    </div>

                    <form id="cba-otp-form" class="cba-form" novalidate>
                        <div class="cba-field">
                            <label class="cba-label" for="reg-otp" style="text-align:center;">Inserisci il codice ricevuto</label>
                            <input id="reg-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" class="cba-input" placeholder="••••••" style="text-align:center;font-size:1.8rem;letter-spacing:10px;font-weight:700;font-family:monospace;padding:12px;" required autofocus autocomplete="one-time-code">
                        </div>
                        <button type="submit" class="cba-btn" id="cba-otp-submit">Verifica e Accedi</button>

                        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;padding-top:12px;border-top:1px solid var(--cba-border);">
                            <button type="button" class="cba-link-btn" id="cba-otp-resend">Invia di nuovo codice</button>
                            <button type="button" class="cba-link-btn" id="cba-otp-back">← Modifica dati</button>
                        </div>
                    </form>
                ` : activeTab === 'login' ? `
                    <form id="cba-login-form" class="cba-form" novalidate>
                        <div class="cba-field">
                            <label class="cba-label" for="login-id">Cellulare (senza 39) o Email</label>
                            <input id="login-id" name="identifier" type="text" class="cba-input" autocomplete="username" placeholder="es. 333 1234567" required>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="login-pass">Password o Codice OTP (4 cifre)</label>
                            <input id="login-pass" name="password" type="password" class="cba-input" autocomplete="current-password" placeholder="Password oppure OTP" required>
                        </div>
                        <button type="submit" class="cba-btn" id="cba-login-submit">Entra nell'App</button>

                        <div style="text-align:center;margin-top:14px;padding-top:12px;border-top:1px solid var(--cba-border);">
                            <button type="button" class="cba-link-btn" id="cba-request-login-otp">
                                Accedi con codice OTP su WhatsApp
                            </button>
                        </div>
                    </form>
                ` : `
                    <form id="cba-register-form" class="cba-form" novalidate>
                        <div class="cba-grid-2">
                            <div class="cba-field">
                                <label class="cba-label" for="reg-first">Nome *</label>
                                <input id="reg-first" name="first_name" type="text" class="cba-input" autocomplete="given-name" placeholder="Il tuo nome" required>
                            </div>
                            <div class="cba-field">
                                <label class="cba-label" for="reg-last">Cognome *</label>
                                <input id="reg-last" name="last_name" type="text" class="cba-input" autocomplete="family-name" placeholder="Il tuo cognome" required>
                            </div>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="reg-phone">Cellulare (WhatsApp) *</label>
                            <input id="reg-phone" name="phone" type="tel" class="cba-input" autocomplete="tel" placeholder="es. 333 1234567" required>
                            <p class="cba-card__desc" style="font-size:0.78rem;margin-top:3px;">
                                Riceverai su WhatsApp un codice di verifica gratuito per confermare l'account.
                            </p>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="reg-pass">Crea Password (min. 8 caratteri) *</label>
                            <input id="reg-pass" name="password" type="password" class="cba-input" autocomplete="new-password" minlength="8" placeholder="Almeno 8 caratteri" required>
                        </div>
                        <div class="cba-field">
                            <label class="cba-label" for="reg-email">Email personale (opzionale)</label>
                            <input id="reg-email" name="email" type="email" class="cba-input" autocomplete="email" placeholder="nome@esempio.it (facoltativa)">
                        </div>
                        <div class="cba-field">
                            <label class="cba-checkbox">
                                <input type="checkbox" name="marketing_consent" value="1">
                                <span>Acconsento a ricevere offerte personalizzate e promozioni (opzionale)</span>
                            </label>
                        </div>
                        <button type="submit" class="cba-btn" id="cba-reg-submit">Continua e Ricevi Codice WhatsApp →</button>
                    </form>
                `}
            </section>
        `;

        viewport.querySelectorAll('.cba-tab').forEach((btn) => {
            btn.addEventListener('click', () => {
                activeTab = btn.getAttribute('data-tab') || 'login';
                render();
            });
        });

        const loginForm = document.getElementById('cba-login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const submitBtn = document.getElementById('cba-login-submit');
                const formData = new FormData(loginForm);

                submitBtn.disabled = true;
                submitBtn.textContent = 'Accesso in corso...';

                try {
                    const res = await apiFetch('auth/login', {
                        method: 'POST',
                        body: JSON.stringify({
                            identifier: formData.get('identifier'),
                            password: formData.get('password'),
                            remember: true
                        })
                    });
                    if (res.ok && res.data) {
                        if (res.data.status === 'first_access_setup') {
                            firstAccessSetup = {
                                userId: res.data.user_id,
                                firstName: res.data.first_name,
                                phone: res.data.phone,
                                setupToken: res.data.setup_token
                            };
                            selectedAuthMode = 'password';
                            activeTab = 'first_access';
                            render();
                            showToast('Primo accesso verificato! Scegli la modalità di accesso.');
                            return;
                        }
                        showToast('Bentornata!');
                        onSessionUpdated(res.data);
                    }
                } catch (err) {
                    if (err.code === 'cba_pending_whatsapp_verification' && err.data?.user_id) {
                        otpPending = {
                            userId: err.data.user_id,
                            phone: err.data.phone,
                            firstName: err.data.first_name
                        };
                        activeTab = 'otp';
                        render();
                        showToast(err.message || 'Inserisci il codice inviato su WhatsApp.');
                        return;
                    }
                    showToast(err.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = "Entra nell'App";
                }
            });
        }

        document.getElementById('cba-request-login-otp')?.addEventListener('click', async () => {
            const idInput = document.getElementById('login-id');
            const identifier = String(idInput?.value || '').trim();
            if (!identifier) {
                showToast('Inserisci prima il tuo numero di cellulare.');
                idInput?.focus();
                return;
            }
            const btn = document.getElementById('cba-request-login-otp');
            btn.disabled = true;
            btn.textContent = 'Invio OTP su WhatsApp...';
            try {
                const res = await apiFetch('auth/request-login-otp', {
                    method: 'POST',
                    body: JSON.stringify({ identifier })
                });
                showToast(res.data?.message || 'Codice OTP a 4 cifre inviato su WhatsApp!');
            } catch (err) {
                showToast(err.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Accedi con codice OTP su WhatsApp';
            }
        });

        const firstAccessForm = document.getElementById('cba-first-access-form');
        if (firstAccessForm) {
            firstAccessForm.querySelectorAll('input[name="auth_mode"]').forEach((radio) => {
                radio.addEventListener('change', (e) => {
                    selectedAuthMode = e.target.value;
                    render();
                });
            });

            firstAccessForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = document.getElementById('cba-fa-submit');
                const fd = new FormData(firstAccessForm);
                const authMode = String(fd.get('auth_mode') || selectedAuthMode);
                const password = String(fd.get('password') || '');

                if (authMode === 'password' && password.length < 8) {
                    showToast('La password deve avere almeno 8 caratteri.');
                    return;
                }

                btn.disabled = true;
                btn.textContent = 'Completamento...';

                try {
                    const res = await apiFetch('auth/complete-first-access', {
                        method: 'POST',
                        body: JSON.stringify({
                            user_id: firstAccessSetup?.userId,
                            setup_token: firstAccessSetup?.setupToken,
                            auth_mode: authMode,
                            password
                        })
                    });
                    if (res.ok && res.data) {
                        showToast('Registrazione completata! Benvenuta!');
                        onSessionUpdated(res.data);
                    }
                } catch (err) {
                    showToast(err.message);
                    btn.disabled = false;
                    btn.textContent = "Completa e Entra nell'App";
                }
            });
        }

        const regForm = document.getElementById('cba-register-form');
        if (regForm) {
            regForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const submitBtn = document.getElementById('cba-reg-submit');
                const formData = new FormData(regForm);

                submitBtn.disabled = true;
                submitBtn.textContent = 'Invio codice WhatsApp...';

                try {
                    const res = await apiFetch('auth/register', {
                        method: 'POST',
                        body: JSON.stringify({
                            first_name: formData.get('first_name'),
                            last_name: formData.get('last_name'),
                            phone: formData.get('phone'),
                            email: formData.get('email'),
                            password: formData.get('password'),
                            marketing_consent: Boolean(formData.get('marketing_consent'))
                        })
                    });
                    if (res.ok && res.data) {
                        otpPending = {
                            userId: res.data.user_id,
                            phone: res.data.phone,
                            firstName: res.data.first_name
                        };
                        activeTab = 'otp';
                        render();
                        showToast('Codice inviato su WhatsApp!');
                    }
                } catch (err) {
                    showToast(err.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Continua e Ricevi Codice WhatsApp →';
                }
            });
        }

        const otpForm = document.getElementById('cba-otp-form');
        if (otpForm) {
            otpForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const submitBtn = document.getElementById('cba-otp-submit');
                const formData = new FormData(otpForm);
                const otp = String(formData.get('otp') || '').trim();

                if (!otp || otp.length < 6) {
                    showToast('Inserisci il codice di 6 cifre.');
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Verifica in corso...';

                try {
                    const res = await apiFetch('auth/verify-whatsapp-otp', {
                        method: 'POST',
                        body: JSON.stringify({
                            user_id: otpPending?.userId,
                            phone: otpPending?.phone,
                            otp
                        })
                    });
                    if (res.ok && res.data) {
                        showToast('Benvenuta in Duble Style!');
                        onSessionUpdated(res.data);
                    }
                } catch (err) {
                    showToast(err.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Verifica e Accedi';
                }
            });

            document.getElementById('cba-otp-resend')?.addEventListener('click', async () => {
                const btn = document.getElementById('cba-otp-resend');
                btn.disabled = true;
                btn.textContent = 'Invio in corso...';
                try {
                    const res = await apiFetch('auth/resend-whatsapp-otp', {
                        method: 'POST',
                        body: JSON.stringify({
                            user_id: otpPending?.userId,
                            phone: otpPending?.phone
                        })
                    });
                    showToast(res.data?.message || 'Nuovo codice inviato su WhatsApp!');
                } catch (err) {
                    showToast(err.message);
                } finally {
                    setTimeout(() => {
                        btn.disabled = false;
                        btn.textContent = 'Invia di nuovo codice';
                    }, 5000);
                }
            });

            document.getElementById('cba-otp-back')?.addEventListener('click', () => {
                activeTab = 'register';
                render();
            });
        }
    }

    render();
}

export function renderActivateScreen(viewport, token, onSessionUpdated) {
    viewport.innerHTML = `
        <section class="cba-card">
            <span class="cba-pill">Attivazione Profilo</span>
            <h2 class="cba-card__title" style="margin-top:10px;">Imposta la tua Password</h2>
            <p class="cba-card__desc">Completa l'attivazione del profilo creato dal salone scegliendo una password personale.</p>

            <form id="cba-activate-form" class="cba-form" style="margin-top:16px;" novalidate>
                <div class="cba-field">
                    <label class="cba-label" for="act-email">Email personale (opzionale)</label>
                    <input id="act-email" name="email" type="email" class="cba-input" autocomplete="email" placeholder="Per ricevere notifiche o recuperare password">
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="act-pass">Nuova Password (min. 8 caratteri) *</label>
                    <input id="act-pass" name="password" type="password" class="cba-input" autocomplete="new-password" minlength="8" required>
                </div>
                <button type="submit" class="cba-btn" id="cba-activate-submit">Attiva ed Entra</button>
            </form>
        </section>
    `;

    const form = document.getElementById('cba-activate-form');
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('cba-activate-submit');
        const formData = new FormData(form);

        btn.disabled = true;
        btn.textContent = 'Attivazione...';

        try {
            const res = await apiFetch('auth/activate', {
                method: 'POST',
                body: JSON.stringify({
                    token,
                    email: formData.get('email'),
                    password: formData.get('password')
                })
            });
            if (res.ok && res.data) {
                showToast('Profilo attivato con successo!');
                onSessionUpdated(res.data);
            }
        } catch (err) {
            showToast(err.message);
            btn.disabled = false;
            btn.textContent = 'Attiva ed Entra';
        }
    });
}

export function renderProfileView(viewport, state, onSessionUpdated) {
    const user = state.user;
    if (!user) return;

    viewport.innerHTML = `
        <section class="cba-card">
            <h2 class="cba-card__title">I tuoi dati</h2>
            <form id="cba-profile-form" class="cba-form" style="margin-top:12px;" novalidate>
                <div class="cba-grid-2">
                    <div class="cba-field">
                        <label class="cba-label" for="prof-first">Nome *</label>
                        <input id="prof-first" name="first_name" type="text" class="cba-input" value="${escapeHtml(user.first_name)}" required>
                    </div>
                    <div class="cba-field">
                        <label class="cba-label" for="prof-last">Cognome *</label>
                        <input id="prof-last" name="last_name" type="text" class="cba-input" value="${escapeHtml(user.last_name)}" required>
                    </div>
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="prof-phone">Cellulare *</label>
                    <input id="prof-phone" name="phone" type="tel" class="cba-input" value="${escapeHtml(user.phone)}" required>
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="prof-email">Email</label>
                    <input id="prof-email" name="email" type="email" class="cba-input" value="${escapeHtml(user.email)}">
                </div>
                <div class="cba-field">
                    <label class="cba-checkbox">
                        <input type="checkbox" name="marketing_consent" value="1" ${user.marketing_consent ? 'checked' : ''}>
                        <span>Acconsento a ricevere offerte personalizzate e promozioni</span>
                    </label>
                </div>
                <button type="submit" class="cba-btn" id="cba-prof-save">Salva Modifiche</button>
            </form>
        </section>

        <section class="cba-card">
            <h2 class="cba-card__title">Sicurezza</h2>
            <form id="cba-pass-form" class="cba-form" style="margin-top:12px;" novalidate>
                <div class="cba-field">
                    <label class="cba-label" for="curr-pass">Password attuale *</label>
                    <input id="curr-pass" name="current_password" type="password" class="cba-input" autocomplete="current-password" required>
                </div>
                <div class="cba-field">
                    <label class="cba-label" for="new-pass">Nuova password (min. 8 caratteri) *</label>
                    <input id="new-pass" name="new_password" type="password" class="cba-input" autocomplete="new-password" minlength="8" required>
                </div>
                <button type="submit" class="cba-btn cba-btn--secondary" id="cba-pass-save">Aggiorna Password</button>
            </form>
        </section>

        <section class="cba-card">
            <h2 class="cba-card__title">Notifiche Web App (Push)</h2>
            <p class="cba-card__desc" id="cba-push-status" style="margin-top:4px;">Verifica supporto notifiche...</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                <button type="button" id="cba-push-toggle" class="cba-btn cba-btn--secondary cba-btn--sm" disabled>Caricamento...</button>
                <button type="button" id="cba-push-test" class="cba-btn cba-btn--sm" hidden>Invia Notifica di Test</button>
            </div>
        </section>

        <section class="cba-card">
            <button type="button" id="cba-logout-btn" class="cba-btn cba-btn--danger">Esci dall'account</button>
        </section>
    `;

    document.getElementById('cba-profile-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('cba-prof-save');
        const fd = new FormData(e.target);

        btn.disabled = true;
        btn.textContent = 'Salvataggio...';

        try {
            const res = await apiFetch('auth/profile', {
                method: 'POST',
                body: JSON.stringify({
                    first_name: fd.get('first_name'),
                    last_name: fd.get('last_name'),
                    phone: fd.get('phone'),
                    email: fd.get('email'),
                    marketing_consent: Boolean(fd.get('marketing_consent'))
                })
            });
            if (res.ok && res.data) {
                showToast('Profilo aggiornato');
                onSessionUpdated(res.data);
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Salva Modifiche';
        }
    });

    document.getElementById('cba-pass-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.target;
        const btn = document.getElementById('cba-pass-save');
        const fd = new FormData(form);

        btn.disabled = true;
        btn.textContent = 'Aggiornamento...';

        try {
            const res = await apiFetch('auth/password', {
                method: 'POST',
                body: JSON.stringify({
                    current_password: fd.get('current_password'),
                    new_password: fd.get('new_password')
                })
            });
            if (res.ok && res.data) {
                state.nonce = res.data.nonce || state.nonce;
                form.reset();
                showToast('Password aggiornata!');
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Aggiorna Password';
        }
    });

    document.getElementById('cba-logout-btn')?.addEventListener('click', async (e) => {
        const btn = e.target;
        btn.disabled = true;
        btn.textContent = 'Disconnessione...';

        try {
            const res = await apiFetch('auth/logout', { method: 'POST' });
            if (res.ok && res.data) {
                showToast('Disconnessa');
                window.location.href = '/';
            }
        } catch (err) {
            showToast(err.message);
            btn.disabled = false;
            btn.textContent = "Esci dall'account";
        }
    });

    initWebPushProfileControls();
}

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

async function initWebPushProfileControls() {
    const statusEl = document.getElementById('cba-push-status');
    const toggleBtn = document.getElementById('cba-push-toggle');
    const testBtn = document.getElementById('cba-push-test');
    if (!statusEl || !toggleBtn || !testBtn) return;

    const supported = ('serviceWorker' in navigator) && ('PushManager' in window) && ('Notification' in window);
    if (!supported) {
        const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
        statusEl.textContent = isIos
            ? 'Su iPhone, aggiungi prima la Web App alla schermata Home (Condividi → Aggiungi alla schermata Home) per attivare le notifiche Push.'
            : 'Le notifiche Push non sono supportate da questo browser.';
        toggleBtn.hidden = true;
        return;
    }

    let currentSub = null;
    try {
        const reg = await navigator.serviceWorker.ready;
        currentSub = await reg.pushManager.getSubscription();
    } catch (_) {
        // Ignora
    }

    const syncUi = (subscribed) => {
        toggleBtn.disabled = false;
        if (subscribed) {
            statusEl.textContent = 'Notifiche Push attive su questo dispositivo.';
            toggleBtn.textContent = 'Disattiva Notifiche';
            testBtn.hidden = false;
        } else {
            statusEl.textContent = Notification.permission === 'denied'
                ? 'Permesso notifiche bloccato nelle impostazioni del browser/dispositivo.'
                : 'Attiva le notifiche per ricevere avvisi istantanei direttamente nella Web App.';
            toggleBtn.textContent = 'Attiva Notifiche';
            testBtn.hidden = true;
        }
    };

    syncUi(Boolean(currentSub));

    toggleBtn.addEventListener('click', async () => {
        toggleBtn.disabled = true;
        try {
            const reg = await navigator.serviceWorker.ready;
            if (currentSub) {
                const endpoint = currentSub.endpoint;
                await currentSub.unsubscribe();
                await apiFetch('push/unsubscribe', {
                    method: 'POST',
                    body: JSON.stringify({ endpoint })
                });
                currentSub = null;
                showToast('Notifiche Push disattivate.');
                syncUi(false);
            } else {
                const perm = await Notification.requestPermission();
                if (perm !== 'granted') {
                    showToast('Permesso notifiche non concesso.');
                    syncUi(false);
                    return;
                }
                const keyRes = await apiFetch('push/vapid-key');
                const publicKey = keyRes?.data?.public_key;
                if (!publicKey) {
                    throw new Error('Chiave VAPID non disponibile.');
                }
                const sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(publicKey)
                });
                await apiFetch('push/subscribe', {
                    method: 'POST',
                    body: JSON.stringify(sub.toJSON())
                });
                currentSub = sub;
                showToast('Notifiche Push attivate!');
                syncUi(true);
            }
        } catch (err) {
            showToast(err.message || 'Errore configurazione notifiche.');
            syncUi(Boolean(currentSub));
        }
    });

    testBtn.addEventListener('click', async () => {
        testBtn.disabled = true;
        testBtn.textContent = 'Invio...';
        try {
            const res = await apiFetch('push/test', { method: 'POST' });
            showToast(res.data?.message || 'Notifica Push inviata!');
        } catch (err) {
            showToast(err.message);
        } finally {
            testBtn.disabled = false;
            testBtn.textContent = 'Invia Notifica di Test';
        }
    });
}
