/*
 * Item detail page: everything about one item and its stock history.
 * The id comes from the page (Laravel: /inventory/5) or from ?id=5 (static demo).
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui, config } = window.Alcea;
    const root = document.getElementById('item-page');
    if (!root) return;

    const itemId = root.dataset.itemId || new URLSearchParams(window.location.search).get('id');
    const detail = document.getElementById('item-detail');
    const history = document.getElementById('item-history');
    let current = null;

    function row(label, value) {
        return `<div class="d-flex justify-content-between gap-3 py-2 border-bottom" style="border-color:var(--alcea-tint)!important">
            <span class="item-sub">${ui.esc(label)}</span><span class="text-end">${value}</span></div>`;
    }

    /** Forecast summary: how long the stock lasts at the forecast rate, and whether to reorder. */
    function forecastNote(item, forecast) {
        if (!forecast.length) return '<p class="item-sub small mb-2">No forecast yet: it needs at least 6 months of usage.</p>';
        const perDay = forecast[0].quantity / 30;
        const days = perDay > 0 ? Math.floor(item.quantity / perDay) : null;
        const suggest = days !== null && days < 7;
        return `<p class="small mb-2">Forecast for this month: <strong>${ui.esc(ui.qty(forecast[0].quantity))} ${ui.esc(item.unit)}</strong>.
            ${days === null ? '' : `Current stock lasts about <strong>${days} day${days === 1 ? '' : 's'}</strong>.`}
            ${suggest ? '<span class="tag danger ms-1">Reorder suggested</span>' : ''}</p>`;
    }

    function render({ item, history: actions, forecast = [], usage = [], open_requests: open = [] }) {
        current = item;
        document.title = `${item.name} · Alcea Management`;
        document.getElementById('item-title').textContent = item.name;
        document.getElementById('item-subtitle').innerHTML = `<span class="tag cap">${ui.esc(item.category)}</span> <span class="tag">${ui.esc(ui.stationLabel(item.station))}</span> ${ui.statusTags(item)}`;
        document.getElementById('item-forecast').innerHTML = forecastNote(item, forecast) + ui.usageChart(usage, forecast, item.unit);
        document.getElementById('item-open-wrap').hidden = !open.length;
        document.getElementById('item-open').innerHTML = `<ul class="plain-list">${open.map((request) => `<li><a class="request-row grow" href="${ui.link('request', request.id)}">
            <div class="d-flex flex-wrap gap-2 align-items-center"><span class="ref-no">${ui.esc(request.ref_no)}</span><span class="tag">${ui.esc(request.process_label)}</span>${ui.statusChip(request.status)}</div>
            <span class="item-sub">${ui.esc(request.summary)} · ${request.status === 'pending' ? `waiting for ${ui.esc(request.current_step_label)}` : 'returned'}</span></a></li>`).join('')}</ul>`;

        detail.innerHTML = `
            <div class="d-flex gap-3 align-items-center mb-3">
                <img class="item-thumb" style="width:96px;height:96px;flex-basis:96px" src="${ui.esc(item.image_url)}" alt="">
                <div>
                    <div class="stat-value">${ui.esc(ui.qty(item.quantity))} <small class="item-sub fs-6">${ui.esc(item.unit)}</small></div>
                    <div class="stat-label">in stock${item.reorder_level > 0 ? ` · reorder at ${ui.esc(ui.qty(item.reorder_level))}` : ''}</div>
                    ${ui.stockMeter(item)}
                </div>
            </div>
            ${item.description ? `<p class="mb-2">${ui.esc(item.description)}</p>` : ''}
            ${row('Storage location', ui.esc(item.storage_location || '—'))}
            ${row('Expiry date', item.expiration_date ? `${ui.esc(ui.date(item.expiration_date))}<br><span class="item-sub">${ui.esc(ui.expiryText(item.expiration_date))}</span>` : '—')}
            ${row('Cost per unit', ui.esc(ui.money(item.unit_cost)))}
            ${row('Supplier', ui.esc(item.supplier_name || '—'))}
            ${row('Supplier contact', ui.esc(item.supplier_contact || '—'))}
            ${row('Last updated', ui.esc(ui.date(item.updated_at)))}`;

        history.innerHTML = actions.length
            ? `<ul class="plain-list">${actions.map((action) => {
                const change = Number(action.quantity_changed) || 0;
                return `<li>
                    <span class="avatar">${ui.esc(ui.initials(action.performed_by))}</span>
                    <div class="grow">
                        <div>${ui.esc(action.reason_for_action || action.action_type)}</div>
                        <span class="item-sub">${ui.esc(action.performed_by || 'Unknown')} · ${ui.esc(ui.date(action.created_at))} · ${ui.esc(ui.timeAgo(action.created_at))}</span>
                    </div>
                    <span class="movement ${change >= 0 ? 'up' : 'down'}">${change > 0 ? '+' : ''}${ui.esc(ui.qty(change))}</span>
                </li>`;
            }).join('')}</ul>`
            : ui.emptyState('No stock movements yet.');
    }

    async function load() {
        try {
            render(await api.getItem(itemId));
        } catch (error) {
            document.getElementById('item-title').textContent = 'Item not found';
            document.getElementById('item-actions').classList.add('d-none');
            detail.innerHTML = ui.emptyState(error.message);
            history.innerHTML = '';
        }
    }

    document.getElementById('item-actions').addEventListener('click', (event) => {
        const button = event.target.closest('[data-act]');
        if (!button || !current) return;
        if (button.dataset.act === 'in') ui.adjustForm.open(current, 1, load);
        if (button.dataset.act === 'out') ui.adjustForm.open(current, -1, load);
        if (button.dataset.act === 'count') ui.adjustForm.open(current, 0, load);
        if (button.dataset.act === 'edit') ui.itemForm.openEdit(current.id, load);
        // A delete is a request: leave the page only once it was applied.
        if (button.dataset.act === 'delete') ui.deleteItem(current, (request) => { if (request?.status === 'approved') window.location.href = config.links.inventory; else load(); });
    });

    load();
});
