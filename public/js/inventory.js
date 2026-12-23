/*
 * Inventory list: search, category tabs, stock filters, paging, and the
 * + / - / edit / delete buttons on every row. Filters are kept in the address
 * bar (?category=wet&stock=low), so a reload or a dashboard link keeps them.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const tableBody = document.getElementById('inventory-rows');
    const cards = document.getElementById('inventory-cards');
    const pager = document.getElementById('inventory-pager');
    const summary = document.getElementById('inventory-summary');
    const searchInput = document.getElementById('inventory-search');
    if (!tableBody) return;

    const params = new URLSearchParams(window.location.search);
    const filters = {
        category: params.get('category') || 'all',
        stock: params.get('stock') || '',
        search: params.get('search') || '',
        page: Number(params.get('page')) || 1,
    };
    let itemsById = new Map();
    let requestNumber = 0;

    searchInput.value = filters.search;

    function syncUrl() {
        const query = new URLSearchParams();
        if (filters.category !== 'all') query.set('category', filters.category);
        if (filters.stock) query.set('stock', filters.stock);
        if (filters.search) query.set('search', filters.search);
        if (filters.page > 1) query.set('page', filters.page);
        const text = query.toString();
        window.history.replaceState(null, '', text ? `?${text}` : window.location.pathname);
    }

    function markActiveFilters() {
        document.querySelectorAll('[data-category]').forEach((button) => {
            const active = button.dataset.category === filters.category;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        document.querySelectorAll('[data-stock]').forEach((button) => {
            const active = button.dataset.stock === filters.stock;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', String(active));
        });
    }

    function actionButtons(item) {
        // Roles without "stock.request" (e.g. the inspector) only look.
        if (!ui.can('stock.request')) return '';
        const name = ui.esc(item.name);
        return `
            <div class="row-actions">
                <button type="button" class="icon-btn" data-act="in" data-id="${item.id}" title="Stock in" aria-label="Add stock to ${name}">${ui.icons.plus}</button>
                <button type="button" class="icon-btn" data-act="out" data-id="${item.id}" title="Stock out" aria-label="Take stock out of ${name}">${ui.icons.minus}</button>
                <button type="button" class="icon-btn" data-act="edit" data-id="${item.id}" title="Edit" aria-label="Edit ${name}">${ui.icons.edit}</button>
                <button type="button" class="icon-btn danger" data-act="delete" data-id="${item.id}" title="Delete" aria-label="Delete ${name}">${ui.icons.trash}</button>
            </div>`;
    }

    function tableRow(item) {
        const link = ui.itemLink(item.id);
        return `
            <tr>
                <td>
                    <a class="item-cell" href="${ui.esc(link)}">
                        ${ui.thumb(item)}
                        <span>
                            <span class="item-name d-block">${ui.esc(item.name)}</span>
                            <span class="item-sub">${ui.esc(item.storage_location || 'No location')}</span>
                        </span>
                    </a>
                </td>
                <td><span class="tag cap">${ui.esc(item.category)}</span></td>
                <td>
                    <span class="qty">${ui.esc(ui.qty(item.quantity))} <small>${ui.esc(item.unit)}</small></span>
                    ${ui.stockMeter(item)}
                </td>
                <td class="item-sub">${ui.esc(item.supplier_name || '—')}</td>
                <td>
                    ${item.expiration_date ? `<span class="d-block">${ui.esc(ui.date(item.expiration_date))}</span>` : '<span class="item-sub">—</span>'}
                    ${ui.statusTags(item)}
                </td>
                <td>${actionButtons(item)}</td>
            </tr>`;
    }

    function card(item) {
        return `
            <article class="soft-card inv-card">
                <a href="${ui.esc(ui.itemLink(item.id))}">${ui.thumb(item)}</a>
                <div class="min-w-0">
                    <div class="d-flex justify-content-between gap-2">
                        <a class="item-name text-reset text-decoration-none" href="${ui.esc(ui.itemLink(item.id))}">${ui.esc(item.name)}</a>
                        <span class="qty">${ui.esc(ui.qty(item.quantity))} <small>${ui.esc(item.unit)}</small></span>
                    </div>
                    <div class="item-sub"><span class="text-capitalize">${ui.esc(item.category)}</span> · ${ui.esc(item.storage_location || 'No location')}</div>
                    <div class="mt-1">${ui.statusTags(item)}</div>
                    ${ui.stockMeter(item)}
                    ${actionButtons(item)}
                </div>
            </article>`;
    }

    function showLoading() {
        tableBody.innerHTML = Array.from({ length: 4 }, () => `
            <tr><td colspan="6"><div class="skeleton" style="height:48px"></div></td></tr>`).join('');
        cards.innerHTML = Array.from({ length: 3 }, () => '<div class="skeleton" style="height:96px"></div>').join('');
    }

    async function load() {
        const thisRequest = ++requestNumber;
        markActiveFilters();
        syncUrl();
        showLoading();
        try {
            const result = await api.listInventory(filters);
            // Typing fast sends several searches; only draw the latest answer.
            if (thisRequest !== requestNumber) return;

            itemsById = new Map(result.items.map((item) => [String(item.id), item]));
            if (result.items.length === 0) {
                const message = filters.search || filters.category !== 'all' || filters.stock
                    ? 'No items match these filters.'
                    : 'No items yet. Add your first one.';
                tableBody.innerHTML = `<tr><td colspan="6">${ui.emptyState(message)}</td></tr>`;
                cards.innerHTML = `<div class="soft-card">${ui.emptyState(message)}</div>`;
            } else {
                tableBody.innerHTML = result.items.map(tableRow).join('');
                cards.innerHTML = result.items.map(card).join('');
            }

            summary.textContent = `${result.meta.total} item${result.meta.total === 1 ? '' : 's'}`;
            ui.renderPager(pager, result.meta, (page) => {
                filters.page = page;
                load();
                document.getElementById('inventory-top').scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            // Page number past the end after a delete: step back one page.
            if (result.meta.current_page < filters.page) filters.page = result.meta.current_page;
        } catch (error) {
            if (thisRequest !== requestNumber) return;
            tableBody.innerHTML = `<tr><td colspan="6">${ui.emptyState(error.message)}</td></tr>`;
            cards.innerHTML = `<div class="soft-card">${ui.emptyState(error.message)}</div>`;
        }
    }

    // ---------- filters ----------
    document.querySelectorAll('[data-category]').forEach((button) => {
        button.addEventListener('click', () => {
            filters.category = button.dataset.category;
            filters.page = 1;
            load();
        });
    });

    document.querySelectorAll('[data-stock]').forEach((button) => {
        button.addEventListener('click', () => {
            filters.stock = filters.stock === button.dataset.stock ? '' : button.dataset.stock;
            filters.page = 1;
            load();
        });
    });

    let searchTimer;
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        // Wait for a short pause in typing instead of asking on every key (the old keyup did).
        searchTimer = setTimeout(() => {
            filters.search = searchInput.value.trim();
            filters.page = 1;
            load();
        }, 250);
    });
    document.getElementById('inventory-search-form').addEventListener('submit', (event) => event.preventDefault());

    // ---------- row buttons (one listener for table and cards) ----------
    document.getElementById('inventory-list').addEventListener('click', (event) => {
        const button = event.target.closest('[data-act]');
        if (!button) return;
        const item = itemsById.get(button.dataset.id);
        if (!item) return;

        switch (button.dataset.act) {
            case 'in':
                ui.adjustForm.open(item, 1, load);
                break;
            case 'out':
                ui.adjustForm.open(item, -1, load);
                break;
            case 'edit':
                ui.itemForm.openEdit(item.id, load);
                break;
            case 'delete':
                ui.deleteItem(item, load);
                break;
            default:
                break;
        }
    });

    document.querySelectorAll('[data-add-item]').forEach((button) => {
        button.addEventListener('click', () => ui.itemForm.openAdd(() => {
            filters.page = 1;
            load();
        }));
    });

    load();
});
