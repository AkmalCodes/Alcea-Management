/*
 * Shared UI for every page: pop-up sheets, toast, confirm dialog, login / register,
 * the add / edit item form and the stock +/- dialog, plus small render helpers.
 * Page scripts (dashboard.js, inventory.js, item.js) build on Alcea.ui.
 */
window.Alcea = window.Alcea || {};

(function (Alcea) {
    'use strict';

    const config = window.ALCEA_CONFIG || { demo: false, links: {} };
    const api = config.demo ? Alcea.LocalApi : Alcea.HttpApi;
    Alcea.api = api;
    Alcea.config = config;

    // =====================================================================
    // Helpers
    // =====================================================================

    /** Escape text before putting it in HTML. Item names come from users. */
    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[char]);
    }

    /** 12 -> "12", 0.8 -> "0.8", 2.5 -> "2.5", 1.333 -> "1.33" */
    function qty(value) {
        const number = Number(value) || 0;
        return Number.isInteger(number) ? String(number) : String(Math.round(number * 100) / 100);
    }

    function parseDate(value) {
        if (!value) return null;
        // "2026-12-22" is a calendar date: read it as local midnight, not UTC.
        return /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00`) : new Date(value);
    }

    /** dd/mm/yyyy, the format the original screens used. */
    function date(value) {
        const parsed = parseDate(value);
        if (!parsed || Number.isNaN(parsed.getTime())) return '';
        return parsed.toLocaleDateString('en-GB');
    }

    function daysUntil(value) {
        const parsed = parseDate(value);
        if (!parsed) return null;
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        return Math.round((parsed - today) / 86400000);
    }

    function expiryText(value) {
        const days = daysUntil(value);
        if (days === null) return '';
        if (days < 0) return `Expired ${-days} day${days === -1 ? '' : 's'} ago`;
        if (days === 0) return 'Expires today';
        if (days === 1) return 'Expires tomorrow';
        return `Expires in ${days} days`;
    }

    function timeAgo(value) {
        const seconds = Math.max(0, (Date.now() - new Date(value).getTime()) / 1000);
        if (seconds < 60) return 'just now';
        if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`;
        if (seconds < 86400) return `${Math.floor(seconds / 3600)} h ago`;
        const days = Math.floor(seconds / 86400);
        return days === 1 ? 'yesterday' : `${days} days ago`;
    }

    /** "Due in 2 days", "Due today" or "Overdue 3 days" for an open task's due time. */
    function dueText(value) {
        if (!value) return '';
        const ms = new Date(value).getTime() - Date.now();
        const days = Math.max(1, Math.ceil(Math.abs(ms) / 86400000));
        if (ms < 0) return `Overdue ${days} day${days === 1 ? '' : 's'}`;
        if (ms < 86400000) return 'Due today';
        return `Due in ${days} days`;
    }

    /** Extra chips on a request: my task is overdue, or nobody can receive the step. Written out, never colour alone. */
    function taskChips(request) {
        return (request.my_task?.overdue ? '<span class="tag danger">Overdue</span>' : '')
            + (request.no_receiver ? '<span class="tag danger">No receiver</span>' : '');
    }

    function initials(name) {
        return String(name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    }

    function itemLink(id) {
        return (config.links.item || '/inventory/{id}').replace('{id}', encodeURIComponent(id));
    }

    /** Link to a detail page: link('request', 5) -> /requests/5 (app) or /requests/view/?id=5 (demo). */
    function link(name, id) {
        return (config.links[name] || '').replace('{id}', encodeURIComponent(id));
    }

    function money(value) {
        return `RM ${(Number(value) || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    const STATUS_TAGS = {
        pending: ['amber', 'Pending'],
        returned: ['amber', 'Returned'],
        approved: ['', 'Approved'],
        rejected: ['danger', 'Rejected'],
        cancelled: ['muted', 'Cancelled'],
        active: ['', 'Active'],
        damaged: ['danger', 'Damaged'],
        disposal_pending: ['amber', 'Disposal pending'],
        disposed: ['muted', 'Disposed'],
    };

    /** Status chip for a request or an asset (label always written out, never colour alone). */
    function statusChip(status, labelOverride) {
        const [tone, label] = STATUS_TAGS[status] || ['', status];
        return `<span class="tag ${tone}">${esc(labelOverride || label)}</span>`;
    }

    function stationLabel(code) {
        return ({ bar: 'Bar', kitchen: 'Kitchen', store: 'Store' })[code] || (code ? String(code) : 'All stations');
    }

    /**
     * Monthly usage (actual, last 12 full months) and the ARIMA forecast (next months) as one bar chart.
     * One measure, one axis. Forecast bars are lighter, hatched and labelled, and a table view follows,
     * so the two kinds never rely on colour alone. Colours checked with the dataviz palette validator.
     */
    function usageChart(usage, forecast, unit) {
        const bars = [
            ...usage.map((row) => ({ ...row, kind: 'actual' })),
            ...forecast.map((row) => ({ ...row, kind: 'forecast' })),
        ];
        if (!bars.length) return emptyState('No usage recorded yet.');
        const max = Math.max(...bars.map((bar) => Number(bar.quantity) || 0), 1);
        const monthName = (period) => new Date(`${period}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short' });
        const longName = (period) => new Date(`${period}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
        const columns = bars.map((bar) => {
            const height = Math.max(2, Math.round(((Number(bar.quantity) || 0) / max) * 100));
            const tip = `${longName(bar.period)}: ${qty(bar.quantity)} ${unit} ${bar.kind === 'forecast' ? '(forecast)' : 'used'}`;
            return `<div class="usage-col ${bar.kind}" tabindex="0" data-tip="${esc(tip)}" aria-label="${esc(tip)}">
                <div class="usage-track">${bar.kind === 'forecast' ? `<span class="usage-value">${esc(qty(bar.quantity))}</span>` : ''}<span class="usage-bar" style="height:${height}%"></span></div>
                <span class="usage-label">${esc(monthName(bar.period))}</span>
            </div>`;
        }).join('');
        const tableRows = bars.map((bar) => `<tr><td>${esc(longName(bar.period))}</td><td>${bar.kind === 'forecast' ? 'Forecast' : 'Used'}</td><td class="text-end">${esc(qty(bar.quantity))} ${esc(unit)}</td></tr>`).join('');
        return `<div class="usage-legend small"><span><i class="legend-swatch actual"></i>Used per month</span>${forecast.length ? '<span><i class="legend-swatch forecast"></i>ARIMA forecast</span>' : ''}</div>
            <div class="usage-chart" role="img" aria-label="Monthly usage in ${esc(unit)}, with the forecast for the next months">${columns}</div>
            <div class="usage-tip" hidden></div>
            <details class="mt-2 small"><summary>Show as a table</summary>
                <table class="table table-sm mb-0 mt-2"><thead><tr><th>Month</th><th>Kind</th><th class="text-end">Quantity</th></tr></thead><tbody>${tableRows}</tbody></table>
            </details>`;
    }

    // Hover / focus tooltip for the usage chart (one listener for every chart on the page).
    function initChartTips() {
        const show = (event) => {
            const column = event.target.closest('.usage-col');
            const chart = event.target.closest('.usage-chart');
            if (!column || !chart) return;
            const tip = chart.nextElementSibling;
            tip.textContent = column.dataset.tip;
            tip.hidden = false;
            const box = chart.getBoundingClientRect();
            const col = column.getBoundingClientRect();
            tip.style.left = `${Math.min(Math.max(col.left - box.left + col.width / 2, 60), box.width - 60)}px`;
        };
        const hide = (event) => {
            const chart = event.target.closest('.usage-chart');
            if (chart) chart.nextElementSibling.hidden = true;
        };
        document.addEventListener('mouseover', show);
        document.addEventListener('focusin', show);
        document.addEventListener('mouseout', hide);
        document.addEventListener('focusout', hide);
    }

    const icons = {
        plus: '<svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 3.5a.6.6 0 0 1 .6.6v3.3h3.3a.6.6 0 0 1 0 1.2H8.6v3.3a.6.6 0 0 1-1.2 0V8.6H4.1a.6.6 0 0 1 0-1.2h3.3V4.1A.6.6 0 0 1 8 3.5"/></svg>',
        minus: '<svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M3.5 8a.6.6 0 0 1 .6-.6h7.8a.6.6 0 0 1 0 1.2H4.1A.6.6 0 0 1 3.5 8"/></svg>',
        edit: '<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M15.5 1.94a.5.5 0 0 1 0 .7L14.46 3.7l-2-2L13.5.65a.5.5 0 0 1 .7 0zM13.75 4.4l-2-2L4.94 9.2a.5.5 0 0 0-.12.2l-.8 2.41a.25.25 0 0 0 .31.32l2.42-.8a.5.5 0 0 0 .2-.13z"/><path fill-rule="evenodd" d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5z"/></svg>',
        trash: '<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/><path d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1 0-2H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1M4.12 4 4 4.06V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.06L11.88 4z"/></svg>',
        box: '<svg width="44" height="44" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.19.04a.5.5 0 0 0-.38 0L1.25 2.7.5 3v9.71l7.31 2.93a.5.5 0 0 0 .38 0L15.5 12.7V3zM8 1.04 13.83 3.4 8 5.73 2.17 3.4zM1.5 4.14l6 2.4v8.2l-6-2.4zm7 10.6v-8.2l6-2.4v8.2z"/></svg>',
    };

    /** Low stock / expiring tags for an item (plain text is escaped). */
    function statusTags(item) {
        const tags = [];
        if (item.is_low_stock) tags.push('<span class="tag danger">Low stock</span>');
        if (item.expires_soon) {
            const days = daysUntil(item.expiration_date);
            tags.push(`<span class="tag amber">${days < 0 ? 'Expired' : 'Expiring'}</span>`);
        }
        if (item.open_requests_count > 0) tags.push(`<span class="tag" title="Requests waiting for approval">${item.open_requests_count} open request${item.open_requests_count > 1 ? 's' : ''}</span>`);
        return tags.join(' ');
    }

    /** Small bar: how full the shelf is compared with twice the reorder level. */
    function stockMeter(item) {
        if (!(item.reorder_level > 0)) return '';
        const percent = Math.max(4, Math.min(100, (item.quantity / (item.reorder_level * 2)) * 100));
        return `<div class="stock-meter ${item.is_low_stock ? 'danger' : ''}" title="Reorder at ${esc(qty(item.reorder_level))} ${esc(item.unit)}"><span style="width:${percent}%"></span></div>`;
    }

    function thumb(item, size = '') {
        return `<img class="item-thumb ${size}" src="${esc(item.image_url)}" alt="" loading="lazy">`;
    }

    function emptyState(message) {
        return `<div class="empty-state">${icons.box}<p class="mb-0">${esc(message)}</p></div>`;
    }

    /** Page buttons. onPage(n) is called with the page number clicked. */
    function renderPager(container, meta, onPage, label = 'items') {
        if (!container) return;
        if (!meta || meta.total === 0) {
            container.innerHTML = '';
            return;
        }
        const pages = [];
        for (let page = 1; page <= meta.last_page; page++) {
            if (page === 1 || page === meta.last_page || Math.abs(page - meta.current_page) <= 1) pages.push(page);
            else if (pages[pages.length - 1] !== '…') pages.push('…');
        }
        const range = meta.from ? `${meta.from}–${meta.to} of ${meta.total} ${label}` : `${meta.total} ${label}`;
        container.innerHTML = `
            <span>${esc(range)}</span>
            <div class="pager-buttons" role="navigation" aria-label="Pages">
                <button type="button" data-page="${meta.current_page - 1}" ${meta.current_page <= 1 ? 'disabled' : ''} aria-label="Previous page">‹</button>
                ${pages.map((page) => (page === '…'
                    ? '<button type="button" disabled>…</button>'
                    : `<button type="button" data-page="${page}" class="${page === meta.current_page ? 'active' : ''}" ${page === meta.current_page ? 'aria-current="page"' : ''}>${page}</button>`)).join('')}
                <button type="button" data-page="${meta.current_page + 1}" ${meta.current_page >= meta.last_page ? 'disabled' : ''} aria-label="Next page">›</button>
            </div>`;
        container.querySelectorAll('button[data-page]').forEach((button) => {
            button.addEventListener('click', () => onPage(Number(button.dataset.page)));
        });
    }

    // =====================================================================
    // Toast
    // =====================================================================
    let toastTimer;
    function toast(message, type = 'success') {
        const element = document.getElementById('alcea-toast');
        if (!element) return;
        element.querySelector('[data-toast-text]').textContent = message;
        element.classList.toggle('error', type === 'error');
        element.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => element.classList.remove('show'), 3500);
    }

    // =====================================================================
    // Sheets (pop-up forms over a blurred page)
    // =====================================================================
    let lastFocus = null;

    function openSheet(id) {
        const sheet = document.getElementById(id);
        if (!sheet) return;
        document.querySelectorAll('.sheet-backdrop.open').forEach((open) => open.classList.remove('open'));
        lastFocus = document.activeElement;
        sheet.classList.add('open');
        sheet.setAttribute('aria-hidden', 'false');
        document.body.classList.add('is-blurred');
        setTimeout(() => sheet.querySelector('[autofocus], input:not([type=hidden]):not([type=file]), select, button.btn-alcea')?.focus(), 60);
    }

    function closeSheet(id) {
        const sheet = id ? document.getElementById(id) : document.querySelector('.sheet-backdrop.open');
        if (!sheet) return;
        sheet.classList.remove('open');
        sheet.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.sheet-backdrop.open')) document.body.classList.remove('is-blurred');
        sheet.dispatchEvent(new CustomEvent('sheet:closed'));
        if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
    }

    function initSheets() {
        document.addEventListener('click', (event) => {
            const opener = event.target.closest('[data-open]');
            if (opener) {
                event.preventDefault();
                openSheet(opener.dataset.open);
                return;
            }
            if (event.target.closest('[data-close]')) {
                event.preventDefault();
                closeSheet();
                return;
            }
            // Click on the blurred area outside the sheet closes it, like the original forms.
            if (event.target.classList.contains('sheet-backdrop')) closeSheet(event.target.id);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && document.querySelector('.sheet-backdrop.open')) closeSheet();
        });
    }

    /** Custom confirm instead of window.confirm(). Resolves true / false. */
    function confirmDialog({ title, message, confirmText = 'Delete', danger = true }) {
        const sheet = document.getElementById('confirm-sheet');
        sheet.querySelector('[data-confirm-title]').textContent = title;
        sheet.querySelector('[data-confirm-message]').textContent = message;
        const yes = sheet.querySelector('[data-confirm-yes]');
        yes.textContent = confirmText;
        yes.className = danger ? 'btn-danger-soft' : 'btn-alcea';

        return new Promise((resolve) => {
            let answered = false;
            const finish = (answer) => {
                if (answered) return;
                answered = true;
                yes.removeEventListener('click', onYes);
                sheet.removeEventListener('sheet:closed', onClose);
                resolve(answer);
            };
            const onYes = () => { finish(true); closeSheet('confirm-sheet'); };
            const onClose = () => finish(false);
            yes.addEventListener('click', onYes);
            sheet.addEventListener('sheet:closed', onClose);
            openSheet('confirm-sheet');
        });
    }

    // =====================================================================
    // Form errors
    // =====================================================================
    function clearErrors(form) {
        form.querySelectorAll('.field-error').forEach((element) => element.remove());
        form.querySelectorAll('.is-invalid').forEach((element) => element.classList.remove('is-invalid'));
        form.querySelector('[data-form-error]')?.classList.add('d-none');
    }

    // Once a field with an error is edited, its old message goes: it described the previous value.
    function clearFieldError(event) {
        const wrapper = event.target.closest?.('.is-invalid');
        if (!wrapper) return;
        wrapper.classList.remove('is-invalid');
        if (wrapper.nextElementSibling?.classList.contains('field-error')) wrapper.nextElementSibling.remove();
    }
    document.addEventListener('input', clearFieldError);
    document.addEventListener('change', clearFieldError);

    function showErrors(form, error) {
        clearErrors(form);
        const errors = error.errors || {};
        let placed = false;
        Object.entries(errors).forEach(([field, messages]) => {
            const input = form.querySelector(`[name="${field}"]`);
            if (!input) return;
            const wrapper = input.closest('.field-group, fieldset') || input; // a radio group shows one message under the group
            wrapper.classList.add('is-invalid');
            const note = document.createElement('div');
            note.className = 'field-error';
            note.textContent = Array.isArray(messages) ? messages[0] : messages;
            (wrapper.parentElement || form).insertBefore(note, wrapper.nextSibling);
            placed = true;
        });
        if (!placed) {
            const box = form.querySelector('[data-form-error]');
            if (box) {
                box.textContent = error.message || 'Something went wrong.';
                box.classList.remove('d-none');
            } else {
                toast(error.message || 'Something went wrong.', 'error');
            }
        }
        form.querySelector('.is-invalid input, .is-invalid select, .is-invalid textarea, input.is-invalid')?.focus();
    }

    async function withBusy(button, task) {
        const label = button?.innerHTML;
        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Saving…';
        }
        try {
            return await task();
        } finally {
            if (button) {
                button.disabled = false;
                button.innerHTML = label;
            }
        }
    }

    // =====================================================================
    // Auth: login, register, logout, page guard
    // =====================================================================
    function applyAuthState() {
        const user = api.currentUser();
        document.body.dataset.auth = user ? 'in' : 'out';
        document.querySelectorAll('[data-user-name]').forEach((element) => { element.textContent = user ? user.name : ''; });
        document.querySelectorAll('[data-user-role]').forEach((element) => {
            element.textContent = user ? [user.role, user.station_label].filter(Boolean).join(' · ') : '';
        });
        // Menu entries and buttons the user's role does not allow are hidden (the server refuses them anyway).
        document.querySelectorAll('[data-permission]').forEach((element) => {
            element.hidden = !can(element.dataset.permission);
        });

        // Demo pages are static files, so the guards run here instead of in Laravel.
        if (!user && document.body.hasAttribute('data-requires-auth')) {
            window.location.replace(`${config.links.home}?login=1`);
            return false;
        }
        const needs = document.querySelector('[data-needs-permission]')?.dataset.needsPermission;
        if (user && needs && !can(needs)) {
            window.location.replace(config.links.dashboard);
            return false;
        }
        return true;
    }

    /** Whether the signed-in user's role has a permission (codes from config/workflows.json). */
    function can(permission) {
        const user = api.currentUser();
        return Boolean(user && (user.permissions || []).includes(permission));
    }
    Alcea.can = can;

    function initAuthForms() {
        const loginForm = document.getElementById('login-form');
        loginForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = loginForm.querySelector('[type=submit]');
            try {
                const result = await withBusy(button, () => api.login({
                    email: loginForm.email.value,
                    password: loginForm.password.value,
                    remember: loginForm.remember?.checked,
                }));
                window.location.href = result.redirect || config.links.dashboard;
            } catch (error) {
                showErrors(loginForm, error);
            }
        });

        const registerForm = document.getElementById('register-form');
        registerForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = registerForm.querySelector('[type=submit]');
            try {
                const result = await withBusy(button, () => api.register({
                    name: registerForm.name.value,
                    email: registerForm.email.value,
                    password: registerForm.password.value,
                    password_confirmation: registerForm.password_confirmation.value,
                }));
                window.location.href = result.redirect || config.links.dashboard;
            } catch (error) {
                showErrors(registerForm, error);
            }
        });

        // "Try as" cards: sign straight in with one of the sample team logins (seeder data, password "password").
        document.querySelectorAll('[data-login-as]').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    const result = await withBusy(button, () => api.login({ email: button.dataset.loginAs, password: 'password' }));
                    window.location.href = result.redirect || config.links.dashboard;
                } catch (error) {
                    toast(error.message, 'error');
                }
            });
        });

        document.addEventListener('click', async (event) => {
            if (!event.target.closest('[data-action="logout"]')) return;
            event.preventDefault();
            try {
                await api.logout();
            } finally {
                window.location.href = config.links.home;
            }
        });

        const query = new URLSearchParams(window.location.search);
        if (document.body.dataset.auth === 'out') {
            if (query.get('login') === '1') openSheet('login-sheet');
            else if (query.get('register') === '1') openSheet('register-sheet');
        }
    }

    /** Number of requests waiting for the signed-in user, on the Requests menu entry. */
    async function refreshBadges() {
        if (!api.currentUser()) return;
        try {
            const counts = await api.requestCounts();
            document.querySelectorAll('[data-badge="tasks"]').forEach((badge) => {
                const total = counts.tasks + counts.returned;
                badge.textContent = String(total);
                badge.hidden = total === 0;
                badge.title = `${counts.tasks} waiting for you${counts.returned ? `, ${counts.returned} returned to you` : ''}`;
            });
            document.querySelectorAll('[data-badge="returned"]').forEach((badge) => {
                badge.textContent = String(counts.returned);
                badge.hidden = counts.returned === 0;
                badge.title = `${counts.returned} of your requests returned for changes`;
            });
        } catch (error) {
            // The badge is a hint only; the page works without it.
        }
    }

    function initNav() {
        const toggle = document.querySelector('.nav-toggle');
        const nav = document.getElementById('site-nav');
        toggle?.addEventListener('click', () => {
            const open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(open));
        });
    }

    function initDemoBanner() {
        document.querySelector('[data-demo-reset]')?.addEventListener('click', async () => {
            const ok = await confirmDialog({
                title: 'Reset the demo?',
                message: 'This puts the sample stock back and removes every change you made in this browser.',
                confirmText: 'Reset demo',
            });
            if (!ok) return;
            api.reset();
            window.location.reload();
        });
    }

    // =====================================================================
    // Add / edit item form (one form, two modes)
    // =====================================================================
    const itemForm = {
        onSaved: null,
        editingId: null,

        element: () => document.getElementById('item-form'),

        reset() {
            const form = this.element();
            form.reset();
            clearErrors(form);
            form.remove_image.value = '0';
            this.setPreview('/img/items/dry.svg');
        },

        setPreview(src) {
            document.getElementById('item-image-preview').src = src;
        },

        /** An existing item's stock changes through stock in / out / count, never through the edit form. */
        setQuantityEditable(editable) {
            const input = this.element().quantity;
            input.disabled = !editable;
            document.getElementById('item-quantity-hint').classList.toggle('d-none', editable);
        },

        openAdd(onSaved) {
            this.onSaved = onSaved;
            this.editingId = null;
            this.reset();
            document.getElementById('item-sheet-title').textContent = 'Add inventory item';
            this.element().querySelector('[type=submit]').textContent = 'Send for approval';
            this.setQuantityEditable(true);
            document.getElementById('item-remove-image').classList.add('d-none');
            openSheet('item-sheet');
        },

        async openEdit(id, onSaved) {
            this.onSaved = onSaved;
            this.editingId = id;
            this.reset();
            document.getElementById('item-sheet-title').textContent = 'Edit inventory item';
            this.element().querySelector('[type=submit]').textContent = 'Send changes';
            this.setQuantityEditable(false);
            openSheet('item-sheet');
            try {
                const { item } = await api.getItem(id);
                const form = this.element();
                ['name', 'category', 'station', 'description', 'quantity', 'unit', 'unit_cost', 'reorder_level', 'storage_location',
                    'expiration_date', 'supplier_name', 'supplier_contact'].forEach((field) => {
                    if (form[field]) form[field].value = item[field] ?? '';
                });
                form.quantity.value = qty(item.quantity);
                form.reorder_level.value = item.reorder_level ? qty(item.reorder_level) : '';
                this.setPreview(item.image_url);
                document.getElementById('item-remove-image').classList.toggle('d-none', !item.image);
            } catch (error) {
                closeSheet('item-sheet');
                toast(error.message, 'error');
            }
        },

        init() {
            const form = this.element();
            if (!form) return;

            form.image.addEventListener('change', () => {
                const file = form.image.files[0];
                if (file) {
                    this.setPreview(URL.createObjectURL(file));
                    form.remove_image.value = '0';
                }
            });
            form.category.addEventListener('change', () => {
                const preview = document.getElementById('item-image-preview');
                if (preview.src.includes('/img/items/')) this.setPreview(`/img/items/${form.category.value || 'dry'}.svg`);
            });
            document.getElementById('item-remove-image').addEventListener('click', () => {
                form.image.value = '';
                form.remove_image.value = '1';
                this.setPreview(`/img/items/${form.category.value || 'dry'}.svg`);
                document.getElementById('item-remove-image').classList.add('d-none');
            });

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const data = new FormData(form);
                if (!form.image.files.length) data.delete('image');
                if (this.editingId) data.delete('quantity');
                const button = form.querySelector('[type=submit]');
                try {
                    const result = await withBusy(button, () => (this.editingId
                        ? api.updateItem(this.editingId, data)
                        : api.createItem(data)));
                    closeSheet('item-sheet');
                    toast(result.message);
                    this.onSaved?.(result.item);
                } catch (error) {
                    showErrors(form, error);
                }
            });
        },
    };

    // =====================================================================
    // Stock in / out dialog (the + and - buttons)
    // =====================================================================
    const adjustForm = {
        item: null,
        direction: 1,
        onSaved: null,

        open(item, direction, onSaved) {
            this.item = item;
            this.onSaved = onSaved;
            const form = document.getElementById('adjust-form');
            form.reset();
            clearErrors(form);
            document.getElementById('adjust-item-name').textContent = item.name;
            document.getElementById('adjust-current').textContent = `${qty(item.quantity)} ${item.unit} in stock · ${stationLabel(item.station)}`;
            form.querySelectorAll('[data-unit]').forEach((element) => { element.textContent = item.unit; });
            this.setDirection(direction);
            openSheet('adjust-sheet');
        },

        setDirection(direction) {
            this.direction = direction;
            document.querySelectorAll('#adjust-form [data-direction]').forEach((button) => {
                const active = Number(button.dataset.direction) === direction;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', String(active));
            });
            // 1 = stock in, -1 = stock out, 0 = stock count (enter what is on the shelf).
            const reasons = direction > 0
                ? ['Delivery received', 'Returned to stock']
                : direction < 0 ? ['Used in service', 'Wastage', 'Expired'] : ['Monthly stock count', 'Spot check'];
            document.getElementById('adjust-amount-label').textContent = direction === 0 ? 'Counted on the shelf' : 'Amount';
            document.querySelector('#adjust-form .quick-amounts').classList.toggle('d-none', direction === 0);
            document.getElementById('adjust-reasons').innerHTML = reasons.map((reason) => `<option value="${esc(reason)}">`).join('');
            this.updatePreview();
        },

        updatePreview() {
            const form = document.getElementById('adjust-form');
            const amount = Math.abs(Number(form.amount.value) || 0);
            const current = Number(this.item?.quantity) || 0;
            const note = document.getElementById('adjust-after');
            if (this.direction === 0) {
                const difference = amount - current;
                note.textContent = form.amount.value === '' ? '' : `Difference: ${difference > 0 ? '+' : ''}${qty(difference)} ${this.item.unit}`;
                document.getElementById('adjust-count-note').textContent = note.textContent;
                return;
            }
            document.getElementById('adjust-count-note').textContent = '';
            const after = current + this.direction * amount;
            note.textContent = amount ? `After: ${qty(after)} ${this.item.unit}` : '';
        },

        init() {
            const form = document.getElementById('adjust-form');
            if (!form) return;
            form.querySelectorAll('[data-direction]').forEach((button) => {
                button.addEventListener('click', () => this.setDirection(Number(button.dataset.direction)));
            });
            form.querySelectorAll('[data-quick]').forEach((button) => {
                button.addEventListener('click', () => {
                    form.amount.value = qty((Number(form.amount.value) || 0) + Number(button.dataset.quick));
                    form.amount.dispatchEvent(new Event('input', { bubbles: true })); // clears an old error too
                });
            });
            form.amount.addEventListener('input', () => this.updatePreview());
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const amount = Math.abs(Number(form.amount.value) || 0);
                if (this.direction === 0 ? form.amount.value === '' : !amount) {
                    showErrors(form, { errors: { amount: [this.direction === 0 ? 'Enter what you counted.' : 'Enter how much came in or went out.'] } });
                    return;
                }
                const button = form.querySelector('[type=submit]');
                try {
                    // Every change is a request: applied now if your role may approve it, otherwise sent on.
                    const result = await withBusy(button, () => (this.direction === 0
                        ? api.countStock(this.item.id, amount, form.reason.value)
                        : api.adjustStock(this.item.id, this.direction * amount, form.reason.value)));
                    closeSheet('adjust-sheet');
                    toast(result.message);
                    this.onSaved?.(result.item);
                } catch (error) {
                    // The server names the field "change"; the form calls it "amount".
                    if (error.errors?.change || error.errors?.counted) error.errors = { amount: error.errors.change || error.errors.counted };
                    showErrors(form, error);
                }
            });
        },
    };

    async function deleteItem(item, onDeleted) {
        const ok = await confirmDialog({
            title: `Delete ${item.name}?`,
            message: 'This raises a delete request. Once approved, the item leaves the list; its stock history stays on the dashboard.',
            confirmText: 'Send request',
        });
        if (!ok) return;
        try {
            const result = await api.deleteItem(item.id);
            toast(result.message);
            onDeleted?.(result.request);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    // =====================================================================
    // Start
    // =====================================================================
    Alcea.ui = {
        esc, qty, date, daysUntil, expiryText, timeAgo, dueText, taskChips, initials, itemLink, icons,
        statusTags, stockMeter, thumb, emptyState, renderPager,
        toast, openSheet, closeSheet, confirmDialog, showErrors, clearErrors,
        itemForm, adjustForm, deleteItem, can,
        link, money, statusChip, stationLabel, usageChart, refreshBadges,
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (!applyAuthState()) return;
        initSheets();
        initNav();
        initAuthForms();
        initDemoBanner();
        itemForm.init();
        adjustForm.init();
        initChartTips();
        refreshBadges();
        document.dispatchEvent(new CustomEvent('alcea:ready'));
    });
})(window.Alcea);
