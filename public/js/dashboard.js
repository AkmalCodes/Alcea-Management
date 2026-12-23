/*
 * Dashboard, tailored per role: the server lists the cards this user gets (data.cards) and only sends
 * their data. Quick links show only what the user may do. Everyone sees their tasks; stock people see
 * their station's stock; managers see their team; the inspector sees assets to inspect; the owner sees
 * totals, requests per process, steps with no receiver and who is slowest to act.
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
        parts.push(tasks.items.length ? `<ul class="plain-list">${tasks.items.map(requestItem).join('')}</ul>` : quiet('Nothing is waiting for you.'));
        if (mine.length) parts.push(`<div class="item-sub small mt-3 mb-1">Your latest requests</div><ul class="plain-list">${mine.map(requestItem).join('')}</ul>`);
        byId('tasks-list').innerHTML = parts.join('');
    }

    /** Links to the parts of the process this user plays, so someone with little to approve has a starting point. */
    const QUICK_LINKS = [
        { permission: null, label: 'My tasks', hint: 'Steps waiting for you', href: () => ui.link('tasks') },
        { permission: 'stock.request', label: 'Record stock in or out', hint: 'Find the item, then Adjust', href: () => ui.link('inventory') },
        { permission: 'stock.request', label: 'Add a new item', hint: 'Sent for approval', action: 'add-item' },
        { permission: 'stock.request', label: 'Reorder list', hint: 'Items below their reorder level', href: () => `${ui.link('inventory')}?stock=low` },
        { permission: null, label: 'My requests', hint: 'What you raised and where it is', href: () => `${ui.link('requests')}?tab=mine` },
        { permission: 'asset.damage.report', label: 'Report a damaged asset', hint: 'Pick the asset, then Report damage', href: () => ui.link('assets') },
        { permission: 'asset.register', label: 'Register an asset', hint: 'New equipment', href: () => ui.link('assets') },
        { permission: 'asset.inspect', label: 'Inspect assets', hint: 'Disposals waiting for you', href: () => ui.link('tasks') },
        { permission: 'logs.view', label: 'Transaction log', hint: 'Every change, filterable', href: () => ui.link('logs') },
        { permission: 'workflow.manage', label: 'Workflow setup', hint: 'Steps, receivers, due days', href: () => ui.link('workflows') },
        { permission: 'roles.manage', label: 'Team & roles', hint: 'Roles, reports to, deactivate', href: () => ui.link('access') },
    ];

    /** One quiet line for an empty dashboard card (the big empty picture is kept for full pages). */
    const quiet = (text) => `<p class="dash-empty">${ui.esc(text)}</p>`;

    function renderQuickLinks() {
        byId('quick-links').innerHTML = QUICK_LINKS.filter((entry) => !entry.permission || ui.can(entry.permission)).map((entry) => {
            const body = `<strong>${ui.esc(entry.label)}</strong><span class="item-sub" title="${ui.esc(entry.hint)}">${ui.esc(entry.hint)}</span>`;
            return entry.action
                ? `<button type="button" class="quick-link" data-quick="${entry.action}">${body}</button>`
                : `<a class="quick-link" href="${ui.esc(entry.href())}">${body}</a>`;
        }).join('');
    }

    function showCards(cards) {
        root.querySelectorAll('[data-card]').forEach((element) => { element.hidden = !cards.includes(element.dataset.card); });
        const intro = cards.includes('owner') ? 'The whole café at a glance: stock, requests, people and setup.'
            : cards.includes('team') ? 'Your tasks, your team and your station.'
                : cards.includes('assets') ? 'Assets waiting for your inspection and your tasks.'
                    : 'Your tasks and the things you can start from here.';
        byId('dashboard-intro').textContent = intro;
    }

    function renderTeam(team) {
        byId('team-people').textContent = `${team.people} ${team.people === 1 ? 'person' : 'people'}`;
        const counts = ['pending', 'returned', 'approved', 'rejected']
            .map((status) => `<span class="team-count">${ui.statusChip(status)} <strong>${team.counts[status] || 0}</strong></span>`).join('');
        const overdue = team.overdue_tasks.length ? `<div class="item-sub small mt-3 mb-1">Overdue tasks in your team</div><ul class="plain-list">${team.overdue_tasks.map((task) => `
            <li><a class="request-row grow" href="${ui.esc(ui.link('request', task.request_id))}">
                <div><span class="ref-no">${ui.esc(task.ref_no)}</span> <span class="tag danger">Overdue ${task.overdue_days} day${task.overdue_days === 1 ? '' : 's'}</span></div>
                <span class="item-sub">${ui.esc(task.user_name)} · ${ui.esc(task.step_label)} · ${ui.esc(task.process_label)}</span>
            </a></li>`).join('')}</ul>` : '<p class="item-sub small mt-3 mb-0">No overdue tasks in your team.</p>';
        const open = team.requests.length ? `<div class="item-sub small mt-3 mb-1">Open requests from your team</div><ul class="plain-list">${team.requests.map(requestItem).join('')}</ul>` : '';
        byId('team-card').innerHTML = `<div class="team-counts">${counts}</div>${overdue}${open}`;
    }

    function renderAssets(assets) {
        byId('inspect-count').textContent = assets.waiting.length;
        const waiting = assets.waiting.length ? `<ul class="plain-list">${assets.waiting.map((asset) => `
            <li><a class="request-row grow" href="${ui.esc(ui.link('asset', asset.id))}">
                <div><span class="ref-no">${ui.esc(asset.tag)}</span> ${ui.esc(asset.name)}</div>
                <span class="item-sub">${ui.esc(ui.stationLabel(asset.station))} · disposal raised, waiting for inspection</span>
            </a></li>`).join('')}</ul>` : quiet('No asset is waiting for an inspection.');
        const recent = assets.recent.length ? `<div class="item-sub small mt-3 mb-1">Latest inspections</div><ul class="plain-list">${assets.recent.map((row) => `
            <li><a class="request-row grow" href="${ui.esc(ui.link('request', row.request_id))}">
                <div><span class="ref-no">${ui.esc(row.ref_no || '')}</span> <span class="truncate">${ui.esc(row.summary || '')}</span></div>
                <span class="item-sub">${ui.esc(row.user_name || '')} · ${ui.esc(ui.timeAgo(row.created_at))}${row.remark ? ` · ${ui.esc(row.remark)}` : ''}</span>
            </a></li>`).join('')}</ul>` : '';
        byId('assets-card').innerHTML = waiting + recent;
    }

    function renderLogs(logs) {
        byId('log-card').innerHTML = logs.length ? `<ul class="plain-list">${logs.map((log) => `
            <li><span class="tag">${ui.esc(log.group_label)}</span>
                <div class="grow"><div class="truncate">${ui.esc(log.summary)}</div>
                <span class="item-sub">${ui.esc(log.user_name || 'System')} · ${ui.esc(ui.timeAgo(log.occurred_at))}</span></div></li>`).join('')}</ul>`
            : quiet('Nothing in the log yet.');
    }

    /** Requests per process this month as labelled bars (one measure, numbers written out). */
    function renderOwner(owner) {
        const max = Math.max(1, ...owner.per_process.map((row) => row.count));
        byId('per-process').innerHTML = `<ul class="bar-list">${owner.per_process.map((row) => `
            <li><span class="bar-label">${ui.esc(row.label)}</span>
                <span class="bar-track" aria-hidden="true"><span class="bar-fill" style="width:${(row.count / max) * 100}%"></span></span>
                <strong class="bar-value">${row.count}</strong></li>`).join('')}</ul>`;
        byId('no-receiver-count').textContent = owner.no_receiver.length;
        byId('no-receiver').innerHTML = owner.no_receiver.length
            ? `<p class="item-sub small mb-1">Nobody can act on these steps. Check the workflow or turn someone back on.</p><ul class="plain-list">${owner.no_receiver.map(requestItem).join('')}</ul>`
            : quiet('Every waiting step has someone to act on it.');
        byId('slowest').innerHTML = owner.slowest.length ? `<ul class="plain-list">${owner.slowest.map((row) => `
            <li><span class="avatar">${ui.esc(ui.initials(row.user_name))}</span>
                <div class="grow"><strong>${ui.esc(row.user_name)}</strong>
                <span class="item-sub d-block">${row.open} open · oldest ${row.oldest_days} day${row.oldest_days === 1 ? '' : 's'}</span></div>
                ${row.overdue ? `<span class="tag danger">${row.overdue} overdue</span>` : ''}</li>`).join('')}</ul>`
            : quiet('No open tasks right now.');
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
            </li>`).join('')}</ul>` : quiet('No forecast yet. It is made from at least 6 months of usage.');
    }

    // The last dashboard is kept for this browser tab, so coming back shows it at once while fresh data loads.
    const cacheKey = () => `alcea-dashboard:${api.currentUser()?.id || 'guest'}`;

    async function load() {
        if (!lastData && activityPage === 1) {
            try {
                const cached = JSON.parse(sessionStorage.getItem(cacheKey()) || 'null');
                if (cached) render(cached);
            } catch (error) { /* no copy: wait for the server */ }
        }
        try {
            const data = await api.dashboard(activityPage);
            render(data);
            if (activityPage === 1) {
                try { sessionStorage.setItem(cacheKey(), JSON.stringify(data)); } catch (error) { /* storage full: fine */ }
            }
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    /** Shows the cards this user gets and fills each one. */
    function render(data) {
        lastData = data;
        const cards = data.cards || [];
        showCards(cards);
        renderQuickLinks();
        renderTasks(data.tasks, data.my_requests || []);
        if (data.totals) {
            renderTotals(data.totals);
            renderCategories(data.categories);
            renderLowStock(data.low_stock);
            renderExpiring(data.expiring);
            renderActivity(data.activity);
            renderForecast(data.forecast);
        }
        if (data.team) renderTeam(data.team);
        if (data.assets) renderAssets(data.assets);
        if (data.logs) renderLogs(data.logs);
        if (data.owner) renderOwner(data.owner);
    }

    root.addEventListener('click', (event) => {
        if (event.target.closest('[data-quick="add-item"]')) {
            ui.itemForm.openAdd(load);
            return;
        }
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
