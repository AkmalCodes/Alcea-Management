/*
 * Transaction log (logs.view): filter by date, person, kind, station and reference / words; open a line to
 * see what changed (before and after). The CSV link carries the same filters. The server decides whose
 * lines show: everyone for the owner, otherwise the user and the people below them.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const root = document.getElementById('logs-page');
    if (!root) return;

    const form = document.getElementById('log-filters');
    const list = document.getElementById('log-list');
    const pager = document.getElementById('log-pager');
    const exportLink = document.getElementById('log-export');
    let page = 1;
    let filtersLoaded = false;
    let searchTimer = null;

    function filters() {
        return Object.fromEntries([...new FormData(form).entries()].filter(([, value]) => value !== ''));
    }

    function fillSelect(select, rows, valueKey, labelKey) {
        const first = select.options[0].outerHTML;
        select.innerHTML = first + rows.map((row) => `<option value="${ui.esc(row[valueKey])}">${ui.esc(row[labelKey])}</option>`).join('');
    }

    const when = (iso) => new Date(iso).toLocaleString('en-MY', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

    /** before / after as a small table of the keys that changed. */
    function changes(log) {
        const before = log.before || {};
        const after = log.after || {};
        const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])];
        if (!keys.length) return '<p class="item-sub mb-0">No field changes recorded for this line.</p>';
        const show = (value) => (value === null || value === undefined ? '—' : typeof value === 'object' ? JSON.stringify(value) : String(value));
        return `<table class="table table-sm log-diff mb-0"><thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead><tbody>
            ${keys.map((key) => `<tr><th scope="row">${ui.esc(key.replace(/_/g, ' '))}</th><td>${ui.esc(show(before[key]))}</td><td>${ui.esc(show(after[key]))}</td></tr>`).join('')}
        </tbody></table>`;
    }

    function render(result) {
        if (!filtersLoaded) {
            fillSelect(form.user_id, result.filters.users, 'id', 'name');
            fillSelect(form.group, result.filters.groups, 'code', 'label');
            fillSelect(form.station, result.filters.stations, 'code', 'label');
            filtersLoaded = true;
            document.getElementById('log-scope').textContent = result.scope === 'everyone'
                ? 'Every change in the app by everyone: requests, tasks, stock, items, assets, setup and sign-ins. Lines are never edited or deleted.'
                : 'Your changes and those of the people who report to you (and their staff). Lines are never edited or deleted.';
        }
        list.innerHTML = result.items.length ? `<ul class="plain-list log-list">${result.items.map((log) => `
            <li>
                <details>
                    <summary>
                        <span class="log-when">${ui.esc(when(log.occurred_at))}</span>
                        <span class="tag">${ui.esc(log.group_label)}</span>
                        <span class="grow log-summary">${ui.esc(log.summary)}</span>
                        <span class="item-sub log-who">${ui.esc(log.user_name || 'System')}${log.role_name ? ` · ${ui.esc(log.role_name)}` : ''}</span>
                    </summary>
                    <div class="log-detail">
                        <div class="item-sub mb-2">Event <code>${ui.esc(log.event)}</code>${log.reference ? ` · ${ui.esc(log.reference)}` : ''}${log.station ? ` · ${ui.esc(ui.stationLabel(log.station))}` : ''}</div>
                        ${changes(log)}
                    </div>
                </details>
            </li>`).join('')}</ul>` : ui.emptyState('No log lines match these filters.');
        ui.renderPager(pager, result.meta, (next) => { page = next; load(); }, 'lines');
        exportLink.href = api.exportLogsUrl ? api.exportLogsUrl(filters()) : '#';
    }

    async function load() {
        try {
            render(await api.listLogs({ ...filters(), page }));
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    form.addEventListener('change', () => { page = 1; load(); });
    form.addEventListener('input', (event) => {
        if (event.target.name !== 'search') return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { page = 1; load(); }, 300);
    });
    form.addEventListener('submit', (event) => event.preventDefault());

    // The demo has no server: build the CSV in the browser from the same filtered lines.
    exportLink.addEventListener('click', async (event) => {
        if (!api.exportLogsCsv) return;
        event.preventDefault();
        const csv = await api.exportLogsCsv(filters());
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        link.download = `alcea_transaction_log_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
    });

    load();
});
