/*
 * Assets: list (status tabs, search), detail (with its requests), and the three pop-ups:
 * register (owner approves), report damage (station manager assesses), raise disposal.
 * Which buttons show depends on the role's permissions; the server checks them again.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const TYPES = { equipment: 'Equipment', appliance: 'Appliance', furniture: 'Furniture', electronics: 'Electronics' };
    let target = null; // the asset a pop-up is about
    let afterChange = () => {};

    /** Buttons this user may use on this asset. */
    function actionsFor(asset) {
        const user = api.currentUser();
        const coversStation = !user.station || user.station === asset.station;
        const buttons = [];
        if (asset.status === 'active' && ui.can('asset.damage.report')) {
            buttons.push(`<button type="button" class="btn-alcea-outline btn-sm" data-asset-act="damage" data-id="${asset.id}">Report damage</button>`);
        }
        if (['active', 'damaged'].includes(asset.status) && ui.can('asset.assess') && coversStation) {
            buttons.push(`<button type="button" class="btn-alcea-outline btn-sm text-danger" data-asset-act="dispose" data-id="${asset.id}">Raise disposal</button>`);
        }
        return buttons.join('');
    }

    function openSheetFor(name, asset) {
        target = asset;
        const form = document.getElementById(`${name}-form`);
        form.reset();
        ui.clearErrors(form);
        document.querySelectorAll(`#${name}-sheet [data-asset-name]`).forEach((element) => {
            element.textContent = `${asset.name} · ${asset.tag}`;
        });
        if (name === 'dispose' && asset.status === 'damaged') form.elements.namedItem('method').value = 'scrap'; // not form.method: that is the form's HTTP method
        ui.openSheet(`${name}-sheet`);
    }

    async function submit(form, call, sheet) {
        ui.clearErrors(form);
        const button = form.querySelector('[type=submit]');
        button.disabled = true;
        try {
            const result = await call();
            ui.closeSheet(sheet);
            ui.toast(result.message);
            ui.refreshBadges();
            afterChange();
        } catch (error) {
            ui.showErrors(form, error);
        } finally {
            button.disabled = false;
        }
    }

    function initSheets() {
        const assetForm = document.getElementById('asset-form');
        if (!assetForm) return;
        assetForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const fields = Object.fromEntries(new FormData(assetForm));
            submit(assetForm, () => api.registerAsset(fields), 'asset-sheet');
        });
        const damageForm = document.getElementById('damage-form');
        damageForm.addEventListener('submit', (event) => {
            event.preventDefault();
            submit(damageForm, () => api.reportDamage(target.id, damageForm.reason.value.trim()), 'damage-sheet');
        });
        const disposeForm = document.getElementById('dispose-form');
        disposeForm.addEventListener('submit', (event) => {
            event.preventDefault();
            submit(disposeForm, () => api.raiseDisposal(target.id, { method: disposeForm.elements.namedItem('method').value, reason: disposeForm.reason.value.trim() }), 'dispose-sheet');
        });
        document.querySelector('[data-register-asset]')?.addEventListener('click', () => {
            assetForm.reset();
            ui.clearErrors(assetForm);
            const station = api.currentUser()?.station;
            if (station) assetForm.station.value = station;
            ui.openSheet('asset-sheet');
        });
    }

    // =====================================================================
    // List
    // =====================================================================
    function initList() {
        const root = document.getElementById('assets-page');
        if (!root) return;
        const list = document.getElementById('asset-list');
        const pager = document.getElementById('asset-pager');
        const search = document.getElementById('asset-search');
        const filters = { status: new URLSearchParams(window.location.search).get('status') || '', search: '', page: 1 };
        let rows = new Map();
        let timer = null;

        function markTabs() {
            root.querySelectorAll('[data-status]').forEach((button) => {
                const active = button.dataset.status === filters.status;
                button.classList.toggle('active', active);
                button.setAttribute('aria-selected', String(active));
            });
        }

        async function load() {
            markTabs();
            window.history.replaceState(null, '', filters.status ? `?status=${filters.status}` : window.location.pathname);
            try {
                const result = await api.listAssets(filters);
                rows = new Map(result.items.map((asset) => [String(asset.id), asset]));
                root.querySelectorAll('[data-asset-count]').forEach((badge) => {
                    const count = result.counts[badge.dataset.assetCount] || 0;
                    badge.textContent = String(count);
                    badge.hidden = count === 0;
                });
                list.innerHTML = result.items.length ? `<ul class="plain-list">${result.items.map((asset) => `
                    <li class="flex-wrap">
                        <a class="request-row grow" href="${ui.link('asset', asset.id)}">
                            <div class="d-flex flex-wrap align-items-center gap-2"><span class="ref-no">${ui.esc(asset.tag)}</span>${ui.statusChip(asset.status)}</div>
                            <div class="item-name mt-1">${ui.esc(asset.name)}</div>
                            <span class="item-sub">${ui.esc(TYPES[asset.type] || asset.type)} · ${ui.esc(ui.stationLabel(asset.station))} · ${ui.esc(ui.money(asset.cost))}</span>
                        </a>
                        <div class="row-actions d-flex gap-2">${actionsFor(asset)}</div>
                    </li>`).join('')}</ul>` : ui.emptyState('No assets match.');
                ui.renderPager(pager, result.meta, (page) => { filters.page = page; load(); }, 'assets');
            } catch (error) {
                list.innerHTML = ui.emptyState(error.message);
            }
        }

        root.querySelectorAll('[data-status]').forEach((button) => button.addEventListener('click', () => {
            filters.status = button.dataset.status;
            filters.page = 1;
            load();
        }));
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { filters.search = search.value.trim(); filters.page = 1; load(); }, 250);
        });
        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-asset-act]');
            if (button) openSheetFor(button.dataset.assetAct, rows.get(button.dataset.id));
        });
        afterChange = load;
        load();
    }

    // =====================================================================
    // Detail
    // =====================================================================
    function initDetail() {
        const root = document.getElementById('asset-page');
        if (!root) return;
        const assetId = root.dataset.assetId || new URLSearchParams(window.location.search).get('id');
        let current = null;

        function render({ asset, requests }) {
            current = asset;
            document.title = `${asset.name} · Alcea Management`;
            document.getElementById('asset-title').textContent = asset.name;
            document.getElementById('asset-subtitle').innerHTML = `<span class="ref-no me-2">${ui.esc(asset.tag)}</span>${ui.statusChip(asset.status)}`;
            document.getElementById('asset-actions').innerHTML = actionsFor(asset);
            const disposal = asset.disposal;
            const rows = [
                ['Type', TYPES[asset.type] || asset.type],
                ['Station', ui.stationLabel(asset.station)],
                ['Cost', ui.money(asset.cost)],
                ['Purchased', asset.purchase_date ? ui.date(asset.purchase_date) : '—'],
                ['Supplier', asset.supplier || '—'],
                ['Notes', asset.notes || '—'],
            ];
            if (disposal) {
                rows.push(['Disposed', `${ui.date(disposal.date)} · ${disposal.method.replace('_', ' ')}`]);
                if (disposal.sale_price !== undefined) rows.push(['Sale price', `${ui.money(disposal.sale_price)} (receipt ${disposal.receipt_no})`]);
                if (disposal.recipient) rows.push(['Given to', disposal.recipient]);
                if (disposal.remark) rows.push(['Remark', disposal.remark]);
            }
            document.getElementById('asset-detail').innerHTML = `<dl class="detail-list">${rows.map(([label, value]) => `<dt>${ui.esc(label)}</dt><dd>${ui.esc(value)}</dd>`).join('')}</dl>
                ${disposal?.photo ? `<img class="proof-photo mt-3" src="${ui.esc(disposal.photo.startsWith('data:') ? disposal.photo : `/${disposal.photo}`)}" alt="Disposal proof photo">` : ''}`;
            document.getElementById('asset-requests').innerHTML = requests.length ? `<ul class="plain-list">${requests.map((request) => `
                <li><a class="request-row grow" href="${ui.link('request', request.id)}">
                    <div class="d-flex flex-wrap gap-2 align-items-center"><span class="ref-no">${ui.esc(request.ref_no)}</span><span class="tag">${ui.esc(request.process_label)}</span>${ui.statusChip(request.status)}</div>
                    <span class="item-sub">${ui.esc(request.requester.name)} · ${ui.esc(ui.timeAgo(request.created_at))}${request.status === 'pending' ? ` · waiting for ${ui.esc(request.current_step_label)}` : ''}</span>
                </a></li>`).join('')}</ul>` : ui.emptyState('No requests for this asset yet.');
        }

        async function load() {
            try {
                render(await api.getAsset(assetId));
            } catch (error) {
                document.getElementById('asset-title').textContent = 'Asset not found';
                document.getElementById('asset-detail').innerHTML = ui.emptyState(error.message);
                document.getElementById('asset-requests').innerHTML = '';
            }
        }

        document.getElementById('asset-actions').addEventListener('click', (event) => {
            const button = event.target.closest('[data-asset-act]');
            if (button && current) openSheetFor(button.dataset.assetAct, current);
        });
        afterChange = load;
        load();
    }

    initSheets();
    initList();
    initDetail();
});
