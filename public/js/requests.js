/*
 * Requests: the list (Waiting for me / My requests / All) and the detail page
 * (route, details, history, and the decision panel for whoever may act now).
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;

    const DECISIONS = {
        raised: 'Raised',
        resubmitted: 'Resubmitted',
        auto: 'Done automatically',
        approved: 'Approved',
        returned: 'Returned',
        rejected: 'Rejected',
        cancelled: 'Cancelled',
        applied: 'Change applied',
    };

    function waitingText(request) {
        if (request.status === 'returned') return `Returned to ${request.requester.name}`;
        if (request.status !== 'pending') return request.decided_at ? `${ui.statusChip(request.status).replace(/<[^>]+>/g, '')} ${ui.timeAgo(request.decided_at)}` : '';
        const names = request.waiting_for.length ? request.waiting_for.join(', ') : 'no receiver';
        return `${request.current_step_label}: ${names}`;
    }

    // =====================================================================
    // List
    // =====================================================================
    function initList() {
        const root = document.getElementById('requests-page');
        if (!root) return;
        const list = document.getElementById('request-list');
        const pager = document.getElementById('request-pager');
        const statusSelect = document.getElementById('request-status');
        const params = new URLSearchParams(window.location.search);
        const filters = { tab: params.get('tab') || 'tasks', status: params.get('status') || '', page: 1 };
        statusSelect.value = filters.status;

        function syncUrl() {
            const query = new URLSearchParams();
            if (filters.tab !== 'tasks') query.set('tab', filters.tab);
            if (filters.status) query.set('status', filters.status);
            const text = query.toString();
            window.history.replaceState(null, '', text ? `?${text}` : window.location.pathname);
        }

        function markTabs() {
            root.querySelectorAll('[data-tab]').forEach((button) => {
                const active = button.dataset.tab === filters.tab;
                button.classList.toggle('active', active);
                button.setAttribute('aria-selected', String(active));
            });
        }

        function row(request) {
            return `<li>
                <a class="request-row d-flex flex-wrap align-items-center gap-3 w-100" href="${ui.link('request', request.id)}">
                    <div class="grow">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="ref-no">${ui.esc(request.ref_no)}</span>
                            <span class="tag">${ui.esc(request.process_label)}</span>
                            ${ui.statusChip(request.status)}
                            ${request.can_act ? '<span class="tag amber">Your turn</span>' : ''}
                            ${ui.taskChips(request)}
                        </div>
                        <div class="item-name truncate mt-1">${ui.esc(request.summary)}</div>
                        <span class="item-sub">${ui.esc(request.requester.name)} · ${ui.esc(request.station_label || 'All stations')} · ${ui.esc(ui.timeAgo(request.created_at))}</span>
                    </div>
                    <div class="text-end small">
                        <div class="fw-semibold">${request.value > 0 ? ui.esc(ui.money(request.value)) : ''}</div>
                        <div class="item-sub">${ui.esc(waitingText(request))}</div>
                    </div>
                </a>
            </li>`;
        }

        const EMPTY = {
            tasks: 'Nothing is waiting for you.',
            mine: 'You have not raised any requests yet. Use Stock in, Stock out, Count, or the asset buttons.',
            all: 'No requests yet.',
        };

        async function load() {
            syncUrl();
            markTabs();
            try {
                const result = await api.listRequests({ tab: filters.tab, status: filters.status, page: filters.page });
                root.querySelector('[data-tab="all"]').hidden = !result.sees_all;
                root.querySelectorAll('[data-count]').forEach((badge) => {
                    const count = result.counts[badge.dataset.count] || 0;
                    badge.textContent = String(count);
                    badge.hidden = count === 0;
                });
                list.innerHTML = result.items.length
                    ? `<ul class="plain-list">${result.items.map(row).join('')}</ul>`
                    : ui.emptyState(EMPTY[filters.tab] || EMPTY.all);
                ui.renderPager(pager, result.meta, (page) => { filters.page = page; load(); }, 'requests');
            } catch (error) {
                list.innerHTML = ui.emptyState(error.message);
            }
        }

        root.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => {
            filters.tab = button.dataset.tab;
            filters.page = 1;
            load();
        }));
        statusSelect.addEventListener('change', () => {
            filters.status = statusSelect.value;
            filters.page = 1;
            load();
        });
        load();
    }

    // =====================================================================
    // Detail
    // =====================================================================
    function initDetail() {
        const root = document.getElementById('request-page');
        if (!root) return;
        const requestId = root.dataset.requestId || new URLSearchParams(window.location.search).get('id');
        const panel = document.getElementById('request-panel');
        const panelBody = document.getElementById('request-panel-body');
        let current = null;

        function payloadRows(request) {
            const payload = request.payload || {};
            const rows = [];
            const add = (label, value) => { if (value !== null && value !== undefined && value !== '') rows.push([label, value]); };

            if (request.subject_name) {
                const href = request.subject_type === 'item' ? ui.itemLink(request.subject_id) : ui.link('asset', request.subject_id);
                add(request.subject_type === 'asset' ? 'Asset' : 'Item', `<a href="${href}">${ui.esc(request.subject_name)}</a>`);
            }
            if ('change' in payload) add('Change', ui.esc(`${payload.change > 0 ? '+' : ''}${ui.qty(payload.change)}`));
            if ('counted' in payload) add('Counted', ui.esc(`${ui.qty(payload.counted)} (stock was ${ui.qty(payload.before)})`));
            if (payload.changes) {
                add('Changes', Object.entries(payload.changes).map(([field, change]) => `<div><span class="item-sub">${ui.esc(field.replace(/_/g, ' '))}:</span>
                    <span class="diff-from">${ui.esc(change.from ?? '—')}</span> → <strong>${ui.esc(change.to ?? '—')}</strong></div>`).join(''));
            }
            if (payload.data) {
                const data = payload.data;
                add('Name', ui.esc(data.name));
                if (data.quantity !== undefined) add('Opening stock', ui.esc(`${ui.qty(data.quantity)} ${data.unit || ''}`));
                if (data.type) add('Type', ui.esc(data.type));
                if (data.cost !== undefined) add('Cost', ui.esc(ui.money(data.cost)));
                if (data.supplier || data.supplier_name) add('Supplier', ui.esc(data.supplier || data.supplier_name));
            }
            if (payload.proposed_method) add('Proposed method', ui.esc(payload.proposed_method.replace('_', ' ')));
            add('Reason', payload.reason ? ui.esc(payload.reason) : '');
            add('Station', ui.esc(request.station_label || 'All stations'));
            add('Value', request.value > 0 ? `${ui.esc(ui.money(request.value))} <span class="item-sub">(limit ${ui.esc(ui.money(request.approval_limit))})</span>` : '');
            add('Raised by', `${ui.esc(request.requester.name)} · ${ui.esc(ui.date(request.created_at))}`);
            return `<dl class="detail-list">${rows.map(([label, value]) => `<dt>${ui.esc(label)}</dt><dd>${value}</dd>`).join('')}</dl>`;
        }

        function stepNote(step, request) {
            switch (step.state) {
                case 'done': return 'Approved';
                case 'auto': return 'Done automatically';
                case 'current': return request.waiting_for.length ? `Waiting for ${request.waiting_for.join(', ')}` : 'Waiting';
                case 'rejected': return 'Rejected here';
                case 'returned': return 'Returned here';
                case 'not_needed': return step.when === 'over_limit' ? `Not needed: ${ui.money(request.value)} is within the limit` : 'Not needed';
                default: return request.status === 'pending' || request.status === 'returned' ? 'Later' : '—';
            }
        }

        function fieldsText(fields) {
            if (!fields) return '';
            const parts = [];
            if (fields.outcome) parts.push(fields.outcome === 'repair' ? 'Outcome: repair' : 'Outcome: write off');
            if (fields.method) parts.push(`Method: ${fields.method.replace('_', ' ')}`);
            if (fields.sale_price !== undefined) parts.push(`Sale price: ${ui.money(fields.sale_price)}`);
            if (fields.receipt_no) parts.push(`Receipt: ${fields.receipt_no}`);
            if (fields.recipient) parts.push(`Recipient: ${fields.recipient}`);
            return parts.join(' · ');
        }

        function photoSrc(photo) {
            return photo.startsWith('data:') ? photo : `/${photo}`;
        }

        function history(request) {
            return `<ol class="timeline">${request.actions.map((action) => `
                <li class="${ui.esc(action.decision)}">
                    <div><strong>${ui.esc(DECISIONS[action.decision] || action.decision)}</strong>${action.step_label ? ` · ${ui.esc(action.step_label)}` : ''}</div>
                    <span class="item-sub">${ui.esc([action.user_name, action.role_name].filter(Boolean).join(', ') || 'System')} · ${ui.esc(ui.date(action.created_at))} ${ui.esc(new Date(action.created_at).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }))}</span>
                    ${action.remark ? `<div class="remark">${ui.esc(action.remark)}</div>` : ''}
                    ${fieldsText(action.fields) ? `<div class="small mt-1">${ui.esc(fieldsText(action.fields))}</div>` : ''}
                    ${action.fields?.photo ? `<img class="proof-photo mt-2" src="${ui.esc(photoSrc(action.fields.photo))}" alt="Disposal proof photo">` : ''}
                </li>`).join('')}</ol>`;
        }

        /** Signature lines for the printed form: everyone who acted, in order. */
        function signatures(request) {
            const people = request.actions.filter((action) => ['raised', 'approved', 'auto'].includes(action.decision) && action.user_name);
            return people.map((action) => `<div>${ui.esc(action.user_name)}<br>${ui.esc(action.role_name || '')} · ${ui.esc(action.step_label || 'Requester')}<br>${ui.esc(ui.date(action.created_at))}</div>`).join('');
        }

        function stepFormHtml(request) {
            if (request.step_form === 'assess') {
                return `<fieldset class="mb-3" data-outcome><legend class="form-label small fw-semibold mb-1">Outcome *</legend>
                    <div class="form-check"><input class="form-check-input" type="radio" name="outcome" id="outcome-repair" value="repair"><label class="form-check-label" for="outcome-repair">Repair: back in service</label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="outcome" id="outcome-write-off" value="write_off"><label class="form-check-label" for="outcome-write-off">Write off: keep as damaged, ready for disposal</label></div>
                </fieldset>`;
            }
            if (request.step_form === 'complete') {
                const proposed = request.payload.proposed_method || 'sell';
                const option = (value, label) => `<option value="${value}" ${proposed === value ? 'selected' : ''}>${label}</option>`;
                return `<div class="field-group mb-2"><label class="form-label small" for="dispose-method">How was it disposed of? *</label>
                        <select class="form-select" id="dispose-method" name="method">${option('sell', 'Sold')}${option('donate', 'Donated')}${option('scrap', 'Scrapped')}${option('trade_in', 'Traded in')}</select></div>
                    <div class="row g-2 mb-2" data-method-fields="sell">
                        <div class="col-6"><div class="field-group"><label class="form-label small" for="sale-price">Sale price (RM) *</label><input class="form-control" id="sale-price" name="sale_price" type="number" min="0" step="0.01"></div></div>
                        <div class="col-6"><div class="field-group"><label class="form-label small" for="receipt-no">Receipt no. *</label><input class="form-control" id="receipt-no" name="receipt_no" maxlength="60"></div></div>
                    </div>
                    <div class="field-group mb-2" data-method-fields="donate"><label class="form-label small" for="recipient">Given to *</label><input class="form-control" id="recipient" name="recipient" maxlength="255"></div>
                    <div class="field-group mb-2"><label class="form-label small" for="proof-photo">Proof photo *</label><input class="form-control" id="proof-photo" name="photo" type="file" accept="image/*"></div>`;
            }
            return '';
        }

        function renderPanel(request) {
            let html = '';
            if (request.can_act) {
                document.getElementById('request-panel-title').textContent = `Your decision · ${request.current_step_label}`;
                const remarkLabel = request.step_form === 'inspect' ? 'Inspection findings *'
                    : request.step_form === 'complete' ? 'Remark (required for scrap and trade in)' : 'Remark (required to return or reject)';
                html = `<form id="decision-form" novalidate>
                    <div class="alert alert-danger py-2 small d-none" data-form-error></div>
                    ${stepFormHtml(request)}
                    <div class="field-group mb-3"><label class="form-label small" for="decision-remark">${remarkLabel}</label>
                        <textarea class="form-control" id="decision-remark" name="remark" rows="2" maxlength="1000"></textarea></div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn-alcea" data-decision="approve">${request.step_form === 'complete' ? 'Record disposal' : 'Approve'}</button>
                        <button type="submit" class="btn-alcea-outline" data-decision="return">Return to requester</button>
                        <button type="submit" class="btn-danger-soft ms-auto" data-decision="reject">Reject</button>
                    </div>
                </form>`;
            } else if (request.can_resubmit) {
                document.getElementById('request-panel-title').textContent = 'Returned to you';
                const stock = ['stock_in', 'stock_out', 'stock_count'].includes(request.process);
                const amount = request.process === 'stock_count' ? request.payload.counted : Math.abs(request.payload.change || 0);
                html = `<form id="resubmit-form" novalidate>
                    <div class="alert alert-danger py-2 small d-none" data-form-error></div>
                    ${stock ? `<div class="field-group mb-2"><label class="form-label small" for="resubmit-amount">${request.process === 'stock_count' ? 'Counted' : 'Amount'}</label>
                        <input class="form-control" id="resubmit-amount" name="amount" type="number" min="0" step="0.01" value="${ui.esc(ui.qty(amount))}"></div>` : ''}
                    <div class="field-group mb-3"><label class="form-label small" for="resubmit-remark">Reply</label>
                        <textarea class="form-control" id="resubmit-remark" name="remark" rows="2" maxlength="1000"></textarea></div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn-alcea">Resubmit</button>
                        <button type="button" class="btn-danger-soft ms-auto" data-cancel-request>Cancel request</button>
                    </div>
                </form>`;
            } else if (request.can_cancel) {
                document.getElementById('request-panel-title').textContent = 'Your request';
                html = `<p class="item-sub mb-2">Waiting for ${ui.esc(request.current_step_label || 'someone')}. You can cancel it while it is open.</p>
                    <button type="button" class="btn-danger-soft" data-cancel-request>Cancel request</button>`;
            }
            panel.hidden = !html;
            panelBody.innerHTML = html;

            const methodSelect = panelBody.querySelector('#dispose-method');
            if (methodSelect) {
                const sync = () => panelBody.querySelectorAll('[data-method-fields]').forEach((block) => {
                    block.hidden = block.dataset.methodFields !== methodSelect.value;
                });
                methodSelect.addEventListener('change', sync);
                sync();
            }
        }

        /** Everyone who was given a task on this request: open (with due time), done, or closed and why. */
        function taskList(request) {
            if (!request.tasks.length) {
                return request.no_receiver
                    ? '<p class="item-sub mb-0">Nobody can receive this step. The Employer should check the workflow setup and the team.</p>'
                    : '<p class="item-sub mb-0">No tasks: every step was done automatically.</p>';
            }
            const tones = { open: ['amber', 'Open'], done: ['', 'Done'], closed: ['muted', 'Closed'] };
            return `<ul class="task-list">${request.tasks.map((task) => {
                const [tone, label] = tones[task.status] || ['', task.status];
                const note = task.status === 'open' ? ui.dueText(task.due_at)
                    : task.status === 'done' ? `Done ${ui.timeAgo(task.acted_at)}` : (task.closed_reason || 'Closed');
                return `<li class="${task.overdue ? 'overdue' : ''}">
                    <span class="avatar">${ui.esc(ui.initials(task.user_name))}</span>
                    <div class="grow"><strong>${ui.esc(task.user_name)}</strong> <span class="item-sub">· ${ui.esc(task.step_label)}</span>
                        <div class="item-sub">Given ${ui.esc(ui.timeAgo(task.created_at))} · ${ui.esc(note)}</div></div>
                    <span class="tag ${tone}">${label}</span>${task.overdue ? '<span class="tag danger">Overdue</span>' : ''}
                </li>`;
            }).join('')}</ul>`;
        }

        function render(request) {
            current = request;
            document.title = `${request.ref_no} · Alcea Management`;
            document.getElementById('request-title').textContent = request.ref_no;
            document.getElementById('print-title').textContent = `${request.process_label} form · ${request.ref_no}`;
            document.getElementById('request-subtitle').innerHTML = `<span class="tag">${ui.esc(request.process_label)}</span> ${ui.statusChip(request.status)} <span class="ms-1">${ui.esc(request.summary)}</span>`;
            document.getElementById('request-route').innerHTML = request.steps.map((step) => `
                <li class="${ui.esc(step.state)}"><strong>${ui.esc(step.label)}</strong><span>${ui.esc(stepNote(step, request))}</span></li>`).join('');
            document.getElementById('request-route-note').textContent = request.status === 'approved' ? 'Applied' : '';
            document.getElementById('request-tasks').innerHTML = taskList(request);
            document.getElementById('request-tasks-note').innerHTML = ui.taskChips(request);
            document.getElementById('request-detail').innerHTML = payloadRows(request);
            document.getElementById('request-history').innerHTML = history(request);
            document.getElementById('request-signatures').innerHTML = signatures(request);
            renderPanel(request);
        }

        async function load() {
            try {
                const { request } = await api.getRequest(requestId);
                render(request);
            } catch (error) {
                document.getElementById('request-title').textContent = 'Request not found';
                document.getElementById('request-detail').innerHTML = ui.emptyState(error.message);
                // Nothing to route, print or show history for: keep only the message.
                document.getElementById('request-route').closest('section').hidden = true;
                document.getElementById('request-tasks').closest('section').hidden = true;
                document.getElementById('request-history').closest('section').hidden = true;
                root.querySelector('[data-print]').hidden = true;
            }
        }

        async function done(promise, button) {
            try {
                const result = await promise;
                ui.toast(result.message);
                render(result.request);
                ui.refreshBadges();
            } catch (error) {
                const form = button?.closest('form');
                if (form) ui.showErrors(form, error);
                else ui.toast(error.message, 'error');
            }
        }

        panelBody.addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = event.target;
            const button = event.submitter;
            ui.clearErrors(form);

            if (form.id === 'resubmit-form') {
                const fields = { remark: form.remark.value.trim() || null };
                if (form.amount) fields.amount = form.amount.value;
                await done(api.resubmitRequest(current.id, fields), button);
                return;
            }

            const decision = button?.dataset.decision || 'approve';
            if (decision === 'reject') {
                const ok = await ui.confirmDialog({ title: `Reject ${current.ref_no}?`, message: 'The request is closed and nothing changes.', confirmText: 'Reject' });
                if (!ok) return;
            }
            // FormData so the disposal proof photo can travel with the decision.
            const data = new FormData();
            data.append('decision', decision);
            data.append('remark', form.elements.namedItem('remark').value.trim());
            if (decision === 'approve') {
                const outcome = form.querySelector('input[name="outcome"]:checked');
                if (outcome) data.append('fields[outcome]', outcome.value);
                // form.elements, not form.method: that is the <form>'s own HTTP method attribute.
                const method = form.elements.namedItem('method');
                if (method) {
                    data.append('fields[method]', method.value);
                    ['sale_price', 'receipt_no', 'recipient'].forEach((name) => {
                        const input = form.elements[name];
                        if (input && !input.closest('[hidden]') && input.value !== '') data.append(`fields[${name}]`, input.value);
                    });
                    const photo = form.elements.namedItem('photo');
                    if (photo.files[0]) data.append('photo', photo.files[0]);
                }
            }
            await done(api.actOnRequest(current.id, data), button);
        });

        panelBody.addEventListener('click', async (event) => {
            if (!event.target.closest('[data-cancel-request]')) return;
            const ok = await ui.confirmDialog({ title: `Cancel ${current.ref_no}?`, message: 'The request is closed and nothing changes.', confirmText: 'Cancel request' });
            if (ok) await done(api.cancelRequest(current.id, null), null);
        });

        root.querySelector('[data-print]').addEventListener('click', () => window.print());
        load();
    }

    initList();
    initDetail();
});
