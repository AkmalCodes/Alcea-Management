/*
 * Tasks inbox: the signed-in user's workflow tasks, by tab (open, overdue, done or closed).
 * Each row links to the request, where the decision is made.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const root = document.getElementById('tasks-page');
    if (!root) return;

    const list = document.getElementById('task-list');
    const pager = document.getElementById('task-pager');
    const params = new URLSearchParams(window.location.search);
    const state = { tab: ['open', 'overdue', 'done'].includes(params.get('tab')) ? params.get('tab') : 'open', page: 1 };

    const EMPTY = {
        open: 'Nothing is waiting for you. New steps show up here as soon as they reach you.',
        overdue: 'No overdue tasks. Well done.',
        done: 'No finished tasks yet.',
    };

    function note(task) {
        if (task.status === 'open') return ui.dueText(task.due_at);
        if (task.status === 'done') return `Done ${ui.timeAgo(task.acted_at)}`;
        return task.closed_reason || 'Closed';
    }

    function render(result) {
        root.querySelectorAll('[data-tab]').forEach((button) => {
            const active = button.dataset.tab === state.tab;
            button.classList.toggle('active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        root.querySelectorAll('[data-count]').forEach((badge) => {
            const count = result.counts[badge.dataset.count] || 0;
            badge.textContent = count;
            badge.hidden = count === 0;
        });
        const tones = { open: ['amber', 'Open'], done: ['', 'Done'], closed: ['muted', 'Closed'] };
        list.innerHTML = result.items.length ? `<ul class="plain-list">${result.items.map((task) => {
            const [tone, label] = tones[task.status] || ['', task.status];
            return `<li><a class="request-row grow" href="${ui.esc(ui.link('request', task.request.id))}">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="ref-no">${ui.esc(task.request.ref_no)}</span>
                    <span class="tag">${ui.esc(task.request.process_label)}</span>
                    <strong>${ui.esc(task.step_label)}</strong>
                    <span class="tag ${tone}">${label}</span>${task.overdue ? '<span class="tag danger">Overdue</span>' : ''}
                </div>
                <div class="truncate">${ui.esc(task.request.summary)}</div>
                <span class="item-sub">${ui.esc(task.request.requester)}${task.request.station ? ` · ${ui.esc(ui.stationLabel(task.request.station))}` : ''} · given ${ui.esc(ui.timeAgo(task.created_at))} · ${ui.esc(note(task))}</span>
            </a></li>`;
        }).join('')}</ul>` : ui.emptyState(EMPTY[state.tab]);
        ui.renderPager(pager, result.meta, (page) => { state.page = page; load(); }, 'tasks');
    }

    async function load() {
        try {
            render(await api.listTasks({ tab: state.tab, page: state.page }));
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    root.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => {
        state.tab = button.dataset.tab;
        state.page = 1;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', state.tab);
        history.replaceState(null, '', url);
        load();
    }));

    load();
});
