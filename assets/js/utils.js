4. assets/js/utils.js

'use strict';

export const STATUS_LABELS = {
    confirmed: 'Confermato',
    pending: 'In attesa',
    completed: 'Completato',
    cancelled: 'Annullato',
    no_show: 'Assente'
};

export const ITALIAN_MONTHS = [
    'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno',
    'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'
];

export const ITALIAN_WEEKDAYS = [
    'Domenica', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato'
];

export function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

export function getIsoDate(offsetDays = 0) {
    const d = new Date();
    d.setDate(d.getDate() + offsetDays);
    const offsetMs = d.getTimezoneOffset() * 60000;
    return new Date(d.getTime() - offsetMs).toISOString().slice(0, 10);
}

export function formatDateIt(isoDate) {
    if (!isoDate || !String(isoDate).includes('-')) return isoDate || '';
    const [y, m, d] = String(isoDate).split('-');
    return `${d}/${m}/${y}`;
}

/**
 * Accepts an ISO date ('YYYY-MM-DD') or a numeric day offset (e.g. 0 = today).
 */
export function formatItalianDate(dateOrOffset = 0, includeYear = false) {
    let date;
    if (typeof dateOrOffset === 'number') {
        date = new Date();
        date.setDate(date.getDate() + dateOrOffset);
    } else {
        if (!dateOrOffset || !String(dateOrOffset).includes('-')) return '';
        const [y, m, d] = String(dateOrOffset).split('-').map(Number);
        if (!y || !m || !d) return '';
        date = new Date(y, m - 1, d);
    }

    const dayName = ITALIAN_WEEKDAYS[date.getDay()];
    const monthName = ITALIAN_MONTHS[date.getMonth()];
    const base = `${dayName} ${date.getDate()} ${monthName}`;
    return includeYear ? `${base} ${date.getFullYear()}` : base;
}

export function formatEuro(val, { compactInts = false } = {}) {
    const num = Number(val || 0);
    if (Number.isNaN(num)) return compactInts ? '€0' : '€0,00';
    if (compactInts && Number.isInteger(num)) {
        return `€${num.toLocaleString('it-IT')}`;
    }
    return `€${num.toFixed(2).replace('.', ',')}`;
}

export function formatPrice(price, priceMax = null, pricePerGram = null, { compactInts = false, gramPrefix = 'al gr. ' } = {}) {
    if (pricePerGram !== null && pricePerGram !== undefined && pricePerGram !== '' && Number(pricePerGram) > 0) {
        return `${gramPrefix}${formatEuro(pricePerGram, { compactInts })}`;
    }
    if (price === null || price === undefined || price === '') {
        return compactInts ? '€0' : '';
    }
    const minVal = Number(price);
    if (Number.isNaN(minVal)) return '';
    const minStr = formatEuro(minVal, { compactInts });
    if (priceMax !== null && priceMax !== undefined && priceMax !== '' && Number(priceMax) > minVal) {
        return `${minStr} – ${formatEuro(priceMax, { compactInts })}`;
    }
    return minStr;
}

export function createModal(innerHtml) {
    const overlay = document.createElement('div');
    overlay.className = 'cba-modal-overlay';
    overlay.innerHTML = innerHtml;
    document.body.appendChild(overlay);

    const close = () => overlay.remove();
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay) close();
    });

    return { overlay, close };
}
