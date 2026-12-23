/*
 * Dashboard: totals, stock by category, what to reorder, what expires soon,
 * and the last 7 days of stock movements.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const root = document.getElementById('dashboard');
    if (!root) return;

    const byId = (id) => document.getElementById(id);
    let activityPage = 1;
    let lastData = null;

    function renderTotals(totals) {
        byId('stat-items').textContent = totals.items;
        byId('stat-low').textContent = totals.low_stock;
        byId('stat-expiring').textContent = totals.expiring_soon;
        byId('stat-movements').textContent = totals.movements_this_week;
    }

    function renderCategories(categories) {
        const total = Object.values(categories).reduce((sum, count) => sum + count, 0) || 1;
        byId('category-bar').innerHTML = Object.entries(categories)
            .map(([category, count]) => `<span class="cat-${ui.esc(category)}" style="width:${(count / total) * 100}%" title="${ui.esc(category)}: ${count}"></span>`)
            .join('');
        byId('category-legend').innerHTML = Object.entries(categories)
            .map(([category, count]) => `
                <a class="text-reset text-decoration-none me-3" href="${ui.esc(window.Alcea.config.links.inventory)}?category=${encodeURIComponent(category)}">
                    <span class="legend-dot cat-${ui.esc(category)}"></span><span class="text-capitalize">${ui.esc(category)}</span>
                    <strong class="ms-1">${count}</strong>
                </a>`)
            .join('');
    }

    function renderLowStock(items) {
        const list = byId('low-stock-list');
        byId('low-stock-count').textContent = items.length;
        if (!items.length) {
            list.innerHTML = ui.emptyState('Everything is above its reorder level.');
            return;
        }
        list.innerHTML = `<ul class="plain-list">${items.map((item) => `
            <li>
                ${ui.thumb(item)}
                <div class="grow">
                    <a class="item-name text-reset text-decoration-none d-block truncate" href="${ui.esc(ui.itemLink(item.id))}">${ui.esc(item.name)}</a>
                    <span class="item-sub">${ui.esc(ui.qty(item.quantity))} of ${ui.esc(ui.qty(item.reorder_level))} ${ui.esc(item.unit)} · ${ui.esc(item.supplier_name || 'No supplier')}</span>
                    ${ui.stockMeter(item)}
                </div>
                <button type="button" class="btn-alcea-outline btn-sm" data-restock="${item.id}">${ui.icons.plus} Restock</button>
            </li>`).join('')}</ul>`;
    }

    function renderExpiring(items) {
        const list = byId('expiring-list');
        byId('expiring-count').textContent = items.length;
        if (!items.length) {
            list.innerHTML = ui.emptyState('Nothing expires in the next 7 days.');
            return;
        }
        list.innerHTML = `<ul class="plain-list">${items.map((item) => {
            const days = ui.daysUntil(item.expiration_date);
            return `
            <li>
                ${ui.thumb(item)}
                <div class="grow">
                    <a class="item-name text-reset text-decoration-none d-block truncate" href="${ui.esc(ui.itemLink(item.id))}">${ui.esc(item.name)}</a>
                    <span class="item-sub">${ui.esc(ui.qty(item.quantity))} ${ui.esc(item.unit)} · ${ui.esc(item.storage_location || 'No location')}</span>
                </div>
                <span class="tag ${days <= 2 ? 'danger' : 'amber'}">${ui.esc(ui.expiryText(item.expiration_date))}</span>
            </li>`;
        }).join('')}</ul>`;
    }

    function renderActivity(activity) {
        const list = byId('activity-list');
        if (!activity.items.length) {
            list.innerHTML = ui.emptyState('No stock movements in the last 7 days.');
            byId('activity-pager').innerHTML = '';
            return;
        }
        list.innerHTML = `<ul class="plain-list">${activity.items.map((action) => {
            const change = Number(action.quantity_changed) || 0;
            const item = action.inventory || {};
            const deleted = Boolean(item.deleted_at);
            const name = deleted
                ? `<span class="item-name">${ui.esc(item.name || 'Deleted item')}</span> <span class="tag">deleted</span>`
                : `<a class="item-name text-reset text-decoration-none" href="${ui.esc(ui.itemLink(action.inventory_id))}">${ui.esc(item.name || 'Item')}</a>`;
            return `
            <li>
                <span class="avatar" title="${ui.esc(action.performed_by || 'Unknown')}">${ui.esc(ui.initials(action.performed_by))}</span>
                <div class="grow">
                    <div class="truncate">${name}</div>
                    <span class="item-sub">${ui.esc(action.reason_for_action || action.action_type)} · ${ui.esc(action.performed_by || 'Unknown')} · ${ui.esc(ui.timeAgo(action.created_at))}</span>
                </div>
                <span class="movement ${change >= 0 ? 'up' : 'down'}">${change > 0 ? '+' : ''}${ui.esc(ui.qty(change))} <small class="item-sub">${ui.esc(item.unit || '')}</small></span>
            </li>`;
        }).join('')}</ul>`;

        ui.renderPager(byId('activity-pager'), { ...activity.meta, from: null }, (page) => {
            activityPage = page;
            load();
        }, 'movements');
    }

    function requestItem(request) {
        return `<li><a class="request-row grow" href="${ui.link('request', request.id)}">
            <div class="d-flex flex-wrap gap-2 align-items-center"><span class="ref-no">${ui.esc(request.ref_no)}</span><span class="tag">${ui.esc(request.process_label)}</span>${ui.statusChip(request.status)}${ui.taskChips(request)}</div>
            <div class="truncate">${ui.esc(request.summary)}</div>
            <span class="item-sub">${ui.esc(request.requester.name)} · ${ui.esc(ui.timeAgo(request.created_at))}${request.status === 'pending' ? ` · ${ui.esc(request.current_step_label)}` : ''}</span>
        </a></li>`;
    }

    function renderTasks(tasks, mine) {
        byId('tasks-count').textContent = tasks.overdue ? `${tasks.total} · ${tasks.overdue} overdue` : tasks.total;
        const parts = [];
        parts.push(tasks.items.length ? `<ul class="plain-list">${tasks.items.map(requestItem).join('')}</ul>` : ui.emptyState('Nothing is waiting for you.'));
        if (mine.length) parts.push(`<div class="item-sub small mt-3 mb-1">Your latest requests</div><ul class="plain-list">${mine.map(requestItem).join('')}</ul>`);
        byId('tasks-list').innerHTML = parts.join('');
    }

    function renderForecast(rows) {
        byId('forecast-list').innerHTML = rows.length ? `<ul class="plain-list forecast-list">${rows.map((row) => `
            <li>
                ${ui.thumb(row)}
                <div class="grow">
                    <a class="item-name text-reset text-decoration-none d-block truncate" href="${ui.esc(ui.itemLink(row.id))}">${ui.esc(row.name)}</a>
                    <span class="item-sub">About ${ui.esc(ui.qty(row.forecast))} ${ui.esc(row.unit)} this month · ${ui.esc(ui.qty(row.quantity))} in stock</span>
                </div>
                ${row.days_left === null ? '' : `<span class="tag ${row.reorder ? 'danger' : ''}">${row.reorder ? 'Reorder: ' : ''}${row.days_left} day${row.days_left === 1 ? '' : 's'} left</span>`}
            </li>`).join('')}</ul>` : ui.emptyState('No forecast yet. It is made from at least 6 months of usage.');
    }

    async function load() {
        try {
            const data = await api.dashboard(activityPage);
            lastData = data;
            renderTotals(data.totals);
            renderCategories(data.categories);
            renderLowStock(data.low_stock);
            renderExpiring(data.expiring);
            renderActivity(data.activity);
            renderTasks(data.tasks, data.my_requests);
            renderForecast(data.forecast);
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-restock]');
        if (!button || !lastData) return;
        const item = lastData.low_stock.find((candidate) => String(candidate.id) === button.dataset.restock);
        if (item) ui.adjustForm.open(item, 1, load);
    });

    document.querySelectorAll('[data-add-item]').forEach((button) => {
        button.addEventListener('click', () => ui.itemForm.openAdd(load));
    });

    load();
});
