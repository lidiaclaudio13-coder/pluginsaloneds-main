3. assets/js/app.js

'use strict';

import { renderActivateScreen, renderAuthScreen, renderProfileView } from './modules/auth.js?ver=3.5.0';
import { openManageBookingOverlay } from './modules/booking-modal.js?ver=3.5.0';
import { renderClientsView } from './modules/clients.js?ver=3.5.0';
import { renderClientBookView, renderClientBookingsView, renderClientDashboard } from './modules/dashboard-client.js?ver=3.5.0';
import { renderStaffDashboard } from './modules/dashboard-staff.js?ver=3.5.0';
import { renderOwnerHomeView } from './modules/owner-home.js?ver=3.5.0';
import { renderShopManageView } from './modules/shop-manage.js?ver=3.5.0';
import { renderStaffView } from './modules/staff.js?ver=3.5.0';

const config = window.CBA_CONFIG || {};

const state = {
    nonce: config.nonce || '',
    authenticated: Boolean(config.authenticated),
    user: null,
    brand: config.brand || {},
    nav: [],
    currentPath: window.location.pathname,
    manageBookingCode: new URLSearchParams(window.location.search).get('manage_booking') || ''
};

const ICONS = {
    home: '<span class="material-symbols-outlined">spa</span>',
    calendar: '<span class="material-symbols-outlined">calendar_month</span>',
    'plus-circle': '<span class="material-symbols-outlined">add_circle</span>',
    users: '<span class="material-symbols-outlined">group</span>',
    scissors: '<span class="material-symbols-outlined">content_cut</span>',
    badge: '<span class="material-symbols-outlined">workspace_premium</span>',
    store: '<span class="material-symbols-outlined">storefront</span>',
    user: '<span class="material-symbols-outlined">account_circle</span>'
};

const ROLE_LABELS = {
    administrator: 'Super Admin',
    business_owner: 'Titolare',
    business_staff: 'Staff',
    business_client: 'Area Cliente',
    guest: 'Area Riservata'
};

export function showToast(message, durationMs = 3200) {
    const container = document.getElementById('cba-toast-container');
    if (!container) return;

    const el = document.createElement('div');
    el.className = 'cba-toast';
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => el.remove(), durationMs);
}

export async function apiFetch(endpoint, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('X-WP-Nonce', state.nonce);
    if (options.body && !(options.body instanceof FormData)) {
        headers.set('Content-Type', 'application/json');
    }

    const baseRestUrl = config.restUrl || '/wp-json/core-app/v1/';
    const normalizedBase = baseRestUrl.endsWith('/') ? baseRestUrl : `${baseRestUrl}/`;
    const cleanEndpoint = endpoint.replace(/^\/+/, '');

    const response = await fetch(`${normalizedBase}${cleanEndpoint}`, {
        ...options,
        headers,
        credentials: 'same-origin'
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const err = new Error(data.message || `Errore di comunicazione con il server (HTTP ${response.status}).`);
        err.code = data.code || '';
        err.data = data.data || {};
        err.status = response.status;
        throw err;
    }

    return data;
}

function setupConnectivityAndInstallBanners() {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
        });
    }

    const offlineBanner = document.getElementById('cba-offline-banner');
    const syncNetwork = () => {
        if (offlineBanner) offlineBanner.hidden = navigator.onLine;
    };
    window.addEventListener('online', syncNetwork);
    window.addEventListener('offline', syncNetwork);
    syncNetwork();

    const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const iosBanner = document.getElementById('cba-ios-install-banner');

    if (isIos && !isStandalone && localStorage.getItem('cba_ios_install_dismissed') !== '1' && iosBanner) {
        iosBanner.hidden = false;
        document.getElementById('cba-dismiss-ios')?.addEventListener('click', () => {
            iosBanner.hidden = true;
            localStorage.setItem('cba_ios_install_dismissed', '1');
        });
    }
}

function normalizePath(path) {
    return String(path || '/app').replace(/\/+$/, '') || '/app';
}

function applySessionPayload(payload) {
    state.authenticated = Boolean(payload.authenticated);
    state.nonce = payload.nonce || state.nonce;
    state.brand = payload.brand || state.brand;
    state.user = payload.user || null;
    state.nav = payload.nav || [];

    if (!state.authenticated) {
        navigateTo('/app');
        return;
    }

    const currentNormalized = normalizePath(state.currentPath);
    const defaultHome = state.nav[0]?.path || '/app';
    if (currentNormalized === '/app/activate' || currentNormalized === '/app') {
        navigateTo(defaultHome);
    } else {
        renderBottomNav();
        renderCurrentView();
    }
}

function renderBottomNav() {
    const navEl = document.getElementById('cba-bottom-nav');
    if (!navEl) return;

    if (!state.authenticated || !state.nav.length) {
        navEl.hidden = true;
        navEl.innerHTML = '';
        return;
    }

    const currentNormalized = normalizePath(state.currentPath);

    navEl.hidden = false;
    navEl.innerHTML = `
        <div class="cba-bottom-nav__inner">
            ${state.nav.map((item) => {
                const activeClass = currentNormalized === normalizePath(item.path) ? 'is-active' : '';
                return `
                    <button type="button" class="cba-nav-item ${activeClass}" data-path="${item.path}">
                        ${ICONS[item.icon] || ICONS.home}
                        <span>${item.label}</span>
                    </button>
                `;
            }).join('')}
        </div>
    `;

    navEl.querySelectorAll('.cba-nav-item').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetPath = btn.getAttribute('data-path');
            if (targetPath) navigateTo(targetPath);
        });
    });
}

export function navigateTo(path) {
    if (state.currentPath !== path) {
        window.history.pushState({}, '', path);
        state.currentPath = path;
    }
    renderBottomNav();
    renderCurrentView();
}

function renderCurrentView() {
    const viewport = document.getElementById('cba-viewport');
    const roleBadge = document.getElementById('cba-role-badge');
    if (!viewport) return;

    const currentRole = state.user?.role || 'guest';
    if (roleBadge) {
        roleBadge.textContent = ROLE_LABELS[currentRole] || 'Area Riservata';
    }

    const routePath = normalizePath(state.currentPath);

    if (routePath === '/app/activate') {
        const token = new URLSearchParams(window.location.search).get('token') || '';
        renderActivateScreen(viewport, token, applySessionPayload);
        return;
    }

    if (!state.authenticated) {
        renderAuthScreen(viewport, state, applySessionPayload);
        return;
    }

    switch (routePath) {
        case '/app':
        case '/app/home':
            if (currentRole === 'business_client') {
                renderClientDashboard(viewport, state);
            } else if (currentRole === 'business_staff') {
                renderStaffDashboard(viewport, state);
            } else {
                renderOwnerHomeView(viewport, state);
            }
            break;

        case '/app/agenda':
            renderStaffDashboard(viewport, state);
            break;

        case '/app/book':
            renderClientBookView(viewport, state);
            break;

        case '/app/bookings':
            renderClientBookingsView(viewport, state);
            break;

        case '/app/staff':
            renderStaffView(viewport, state);
            break;

        case '/app/manage':
        case '/app/services':
            renderShopManageView(viewport, state);
            break;

        case '/app/profile':
            renderProfileView(viewport, state, applySessionPayload);
            break;

        case '/app/clients':
            renderClientsView(viewport, state);
            break;

        default: {
            const activeNav = state.nav.find((item) => normalizePath(item.path) === routePath) || state.nav[0];
            viewport.innerHTML = `
                <section class="cba-card">
                    <span class="cba-pill">${ROLE_LABELS[currentRole] || currentRole}</span>
                    <h2 class="cba-card__title" style="margin-top:12px;">${activeNav ? activeNav.label : 'Panoramica'}</h2>
                    <p class="cba-card__desc" style="margin-top:6px;">Sezione predisposta e collegata alla nuova navigazione.</p>
                </section>
            `;
            break;
        }
    }
}

async function init() {
    setupConnectivityAndInstallBanners();

    window.addEventListener('popstate', () => {
        state.currentPath = window.location.pathname;
        renderBottomNav();
        renderCurrentView();
    });

    try {
        const res = await apiFetch('bootstrap');
        if (res.ok && res.data) {
            state.authenticated = Boolean(res.data.authenticated);
            state.nonce = res.data.nonce || state.nonce;
            state.brand = res.data.brand || state.brand;
            state.user = res.data.user || null;
            state.nav = res.data.nav || [];
        }
    } catch (err) {
        showToast(err.message);
    }

    if (state.authenticated && normalizePath(state.currentPath) === '/app' && state.nav[0]?.path && state.nav[0].path !== '/app') {
        navigateTo(state.nav[0].path);
    } else {
        renderBottomNav();
        renderCurrentView();
    }

    if (state.authenticated && state.manageBookingCode) {
        openManageBookingOverlay(state.manageBookingCode, (refresh) => {
            state.manageBookingCode = '';
            if (refresh) renderCurrentView();
        });
    }
}

init();
