/*
 * Workflows (workflow.manage): pick a process, see its live steps and route, start a draft,
 * edit / add / remove / reorder steps, save, publish (new version) or discard. Old versions are
 * listed read-only and can be copied back into the draft (rollback).
 * The server checks every save (Rules::validateSetup); its errors show under the fields.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const root = document.getElementById('workflows');
    if (!root) return;

    const processList = document.getElementById('process-list');
    const stepList = document.getElementById('step-list');
    const editorBody = stepList.parentElement;
    const actions = document.getElementById('editor-actions');
    const startDraft = document.getElementById('start-draft');
    const preview = document.getElementById('route-preview');
    const messages = document.getElementById('setup-messages');
    const versionList = document.getElementById('version-list');
    const noteInput = document.getElementById('version-note');
    const limitForm = document.getElementById('limit-form');

    const WHEN = { always: 'Always', over_limit: 'Only over the approval limit' };
    const SELF = {
        skip: 'Done automatically (their own authority)',
        owner: 'Someone else, but the owner skips it',
        never: 'Someone else must act',
        allow: 'They may act on it',
    };

    let overview = null; // processes, permissions, roles, users, stations, approval_limit
    let detail = null;   // the chosen process: live, draft, versions, warnings
    let steps = null;    // the draft being edited (null = read-only view)
    let viewing = null;  // the version shown read-only

    const permissionLabel = (code) => overview.permissions.find((entry) => entry.code === code)?.label || code || '(none)';
    const userName = (id) => overview.users.find((user) => user.id === Number(id))?.name || 'nobody';
    const rolesWith = (code) => overview.roles.filter((role) => role.permissions.includes(code)).map((role) => role.name);

    /** "Verify (Manager, Employer · each station)" */
    function receiverText(step) {
        const receiver = step.receiver || {};
        const who = receiver.type === 'user'
            ? `${userName(receiver.user_id)}, else ${rolesWith(receiver.fallback).join(' / ') || 'nobody'}`
            : (rolesWith(receiver.permission).join(', ') || 'no role has it yet');
        const extra = [step.station ? 'each station' : null, step.when === 'over_limit' ? `over ${ui.money(overview.approval_limit)}` : null].filter(Boolean);
        return `${who}${extra.length ? ` · ${extra.join(', ')}` : ''}`;
    }

    function renderPreview(list) {
        preview.innerHTML = ['<span class="route-chip">Raised</span>',
            ...list.map((step) => `<span class="route-chip"><strong>${ui.esc(step.label || 'Unnamed step')}</strong> <small>(${ui.esc(receiverText(step))})</small></span>`),
            '<span class="route-chip">Applied</span>'].join('<span aria-hidden="true">→</span>');
    }

    function renderMessages(warnings) {
        messages.innerHTML = (warnings || []).map((text) => `<div class="alert alert-warning py-2 small mb-2" role="status">${ui.esc(text)}</div>`).join('')
            + '<div class="alert alert-danger py-2 small d-none mb-2" data-form-error role="alert"></div>';
    }

    function renderProcesses() {
        processList.innerHTML = `<ul class="plain-list">${overview.processes.map((process) => `
            <li><button type="button" class="process-pick ${detail?.process.code === process.code ? 'active' : ''}" data-process="${ui.esc(process.code)}" ${detail?.process.code === process.code ? 'aria-current="true"' : ''}>
                <span class="grow text-start"><strong>${ui.esc(process.label)}</strong>
                    <span class="item-sub d-block">v${process.live_version} · ${process.steps} ${process.steps === 1 ? 'step' : 'steps'}${process.open_requests ? ` · ${process.open_requests} open` : ''}</span></span>
                ${process.has_draft ? '<span class="tag amber">Draft</span>' : ''}
            </button></li>`).join('')}</ul>`;
        limitForm.approval_limit.value = overview.approval_limit;
    }

    function options(list, selected, empty) {
        return (empty ? `<option value="">${ui.esc(empty)}</option>` : '')
            + list.map(([value, label]) => `<option value="${ui.esc(value)}" ${String(value) === String(selected ?? '') ? 'selected' : ''}>${ui.esc(label)}</option>`).join('');
    }

    /** One editable step. Field names match the server's error keys (steps.0.label). */
    function stepCard(step, index) {
        const name = (field) => `steps.${index}.${field}`;
        const id = (field) => `step-${index}-${field}`;
        const permissions = overview.permissions.map((entry) => [entry.code, entry.label]);
        const people = overview.users.filter((user) => user.active || user.id === Number(step.receiver.user_id)).map((user) => [user.id, user.name + (user.active ? '' : ' (inactive)')]);
        const isForm = detail.process.required.includes(step.code);
        const isUser = step.receiver.type === 'user';
        const field = (label, fieldId, control) => `<div class="field-group"><label for="${fieldId}">${label}</label>${control}</div>`;

        return `<article class="step-card" data-index="${index}">
            <div class="step-card-head">
                <span class="step-no" aria-hidden="true">${index + 1}</span>
                <div class="field-group grow"><label for="${id('label')}">Step name</label>
                    <input class="form-control" id="${id('label')}" name="${name('label')}" data-field="label" maxlength="40" value="${ui.esc(step.label)}"></div>
                ${isForm ? '<span class="tag" title="This step has its own form, so it cannot be removed">Has a form</span>' : ''}
                <button type="button" class="icon-btn" data-move="-1" ${index === 0 ? 'disabled' : ''} aria-label="Move step ${index + 1} up">↑</button>
                <button type="button" class="icon-btn" data-move="1" ${index === steps.length - 1 ? 'disabled' : ''} aria-label="Move step ${index + 1} down">↓</button>
                <button type="button" class="icon-btn danger" data-remove ${isForm ? 'disabled' : ''} aria-label="Remove step ${index + 1}">✕</button>
            </div>
            <div class="step-grid">
                ${field('Received by', id('type'), `<select class="form-select" id="${id('type')}" data-field="type">${options([['permission', 'Everyone with a permission'], ['user', 'A named person']], step.receiver.type)}</select>`)}
                ${isUser
                    ? field('Person', id('user'), `<select class="form-select" id="${id('user')}" name="${name('user_id')}" data-field="user_id">${options(people, step.receiver.user_id, 'Pick a person')}</select>`)
                        + field('If away', id('fallback'), `<select class="form-select" id="${id('fallback')}" name="${name('fallback')}" data-field="fallback">${options(permissions, step.receiver.fallback, 'Pick a fallback permission')}</select>`)
                    : field('Permission', id('permission'), `<select class="form-select" id="${id('permission')}" name="${name('permission')}" data-field="permission">${options(permissions, step.receiver.permission, 'Pick a permission')}</select>`)}
                ${field('Applies', id('when'), `<select class="form-select" id="${id('when')}" name="${name('when')}" data-field="when">${options(Object.entries(WHEN), step.when)}</select>`)}
                ${field('If the requester could act', id('self'), `<select class="form-select" id="${id('self')}" name="${name('self')}" data-field="self">${options(Object.entries(SELF), step.self)}</select>`)}
                ${field('Due in (days)', id('due'), `<input class="form-control" type="number" min="1" max="30" step="1" id="${id('due')}" name="${name('due_days')}" data-field="due_days" value="${ui.esc(step.due_days)}">`)}
            </div>
            <div class="step-checks">
                <label><input type="checkbox" data-field="station" ${step.station ? 'checked' : ''}> Only people at the request's station</label>
                <span name="${name('outcomes')}" class="d-inline-flex gap-3">
                    <label><input type="checkbox" checked disabled> Approve</label>
                    <label><input type="checkbox" data-outcome="return" ${step.outcomes.includes('return') ? 'checked' : ''}> Return for changes</label>
                    <label><input type="checkbox" data-outcome="reject" ${step.outcomes.includes('reject') ? 'checked' : ''}> Reject</label>
                </span>
            </div>
        </article>`;
    }

    /** A read-only step row (live or an old version). */
    function stepRow(step, index) {
        const self = SELF[step.self] || step.self;
        return `<li class="step-row"><span class="step-no" aria-hidden="true">${index + 1}</span>
            <div class="grow"><strong>${ui.esc(step.label)}</strong>${step.form ? ' <span class="tag">Has a form</span>' : ''}
                <div class="item-sub">${ui.esc(step.receiver.type === 'user' ? `${userName(step.receiver.user_id)} (if away: ${permissionLabel(step.receiver.fallback)})` : permissionLabel(step.receiver.permission))}</div>
                <div class="item-sub">${ui.esc(WHEN[step.when] || step.when)} · due in ${step.due_days} ${step.due_days === 1 ? 'day' : 'days'} · requester: ${ui.esc(self)}${step.station ? ' · own station' : ''} · can ${ui.esc(step.outcomes.join(', '))}</div>
            </div></li>`;
    }

    function renderEditor() {
        document.getElementById('editor-title').textContent = detail.process.label;
        const tags = [`<span class="tag">Live v${detail.live.version}</span>`];
        if (detail.draft) tags.push(`<span class="tag amber">Draft v${detail.draft.version}</span>`);
        if (viewing && viewing.id !== detail.live.id && !steps) tags.push(`<span class="tag muted">Viewing v${viewing.version}</span>`);
        document.getElementById('editor-tags').innerHTML = tags.join('');

        if (steps) {
            stepList.innerHTML = steps.length ? steps.map(stepCard).join('') : '<p class="item-sub">No steps yet. Add one below.</p>';
            renderPreview(steps);
        } else {
            const shown = viewing || detail.live;
            stepList.innerHTML = `<ol class="plain-list">${shown.steps.map(stepRow).join('')}</ol>`;
            renderPreview(shown.steps);
        }
        actions.hidden = !steps;
        startDraft.hidden = Boolean(steps);
        actions.querySelector('[data-discard]').hidden = !detail.draft;
        noteInput.value = detail.draft?.note || '';
    }

    function renderVersions() {
        const list = [...(detail.draft ? [detail.draft] : []), ...detail.versions];
        versionList.innerHTML = `<ul class="plain-list">${list.map((version) => {
            const tone = { published: ['', 'Live'], draft: ['amber', 'Draft'], retired: ['muted', 'Retired'] }[version.status] || ['', version.status];
            return `<li>
                <div class="grow"><strong>v${version.version}</strong> <span class="tag ${tone[0]}">${tone[1]}</span>
                    <span class="item-sub d-block">${ui.esc(version.note || 'No note')}${version.published_at ? ` · published ${ui.esc(ui.date(version.published_at))}${version.published_by ? ` by ${ui.esc(version.published_by)}` : ''}` : ''}${version.open_requests ? ` · ${version.open_requests} open ${version.open_requests === 1 ? 'request' : 'requests'}` : ''}</span></div>
                ${version.status !== 'draft' ? `<button type="button" class="btn-alcea-outline btn-sm" data-view="${version.id}">View</button>
                <button type="button" class="btn-alcea-outline btn-sm" data-copy="${version.id}">Copy to draft</button>` : ''}
            </li>`;
        }).join('')}</ul>`;
    }

    function showDetail(next, keepEditing = false) {
        detail = next;
        viewing = null;
        steps = keepEditing || detail.draft ? structuredClone(detail.draft ? detail.draft.steps : detail.live.steps) : null;
        renderMessages(detail.warnings);
        renderEditor();
        renderVersions();
        const summary = overview.processes.find((process) => process.code === detail.process.code);
        if (summary) {
            summary.has_draft = Boolean(detail.draft);
            summary.live_version = detail.live.version;
            summary.steps = detail.live.steps.length;
        }
        renderProcesses();
    }

    async function openProcess(code) {
        try {
            showDetail(await api.workflowDetail(code));
            const url = new URL(window.location.href);
            url.searchParams.set('process', code);
            history.replaceState(null, '', url);
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    async function load() {
        try {
            overview = await api.workflowsData();
            renderProcesses();
            const wanted = new URLSearchParams(window.location.search).get('process');
            const first = overview.processes.find((process) => process.code === wanted) || overview.processes[0];
            if (first) openProcess(first.code);
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    /** Read a changed field back into the draft; structure changes redraw the cards. */
    function readField(target) {
        const card = target.closest('.step-card');
        if (!card) return;
        const step = steps[Number(card.dataset.index)];
        const fieldName = target.dataset.field;
        if (target.dataset.outcome) {
            const wanted = new Set(step.outcomes);
            target.checked ? wanted.add(target.dataset.outcome) : wanted.delete(target.dataset.outcome);
            step.outcomes = ['approve', 'return', 'reject'].filter((code) => code === 'approve' || wanted.has(code));
        } else if (fieldName === 'type') {
            step.receiver = target.value === 'user'
                ? { type: 'user', user_id: null, fallback: step.receiver.permission || '' }
                : { type: 'permission', permission: step.receiver.fallback || '' };
            renderEditor();
            return;
        } else if (['permission', 'user_id', 'fallback'].includes(fieldName)) {
            step.receiver[fieldName] = fieldName === 'user_id' ? Number(target.value) || null : target.value;
        } else if (fieldName === 'station') {
            step.station = target.checked;
        } else if (fieldName === 'due_days') {
            step.due_days = target.value === '' ? '' : Number(target.value);
        } else if (fieldName) {
            step[fieldName] = target.value;
        }
        renderPreview(steps);
    }

    stepList.addEventListener('input', (event) => steps && readField(event.target));
    stepList.addEventListener('change', (event) => steps && event.target.type !== 'text' && readField(event.target));

    stepList.addEventListener('click', (event) => {
        const card = event.target.closest('.step-card');
        if (!card || !steps) return;
        const index = Number(card.dataset.index);
        const move = event.target.closest('[data-move]');
        if (move) {
            const to = index + Number(move.dataset.move);
            [steps[index], steps[to]] = [steps[to], steps[index]];
            renderEditor();
            stepList.querySelector(`[data-index="${to}"] [data-move="${move.dataset.move}"]:not([disabled])`)?.focus();
        }
        if (event.target.closest('[data-remove]')) {
            steps.splice(index, 1);
            renderEditor();
        }
    });

    processList.addEventListener('click', (event) => {
        const pick = event.target.closest('[data-process]');
        if (pick) openProcess(pick.dataset.process);
    });

    root.querySelector('[data-start-draft]').addEventListener('click', () => {
        steps = structuredClone((viewing || detail.live).steps);
        viewing = null;
        renderEditor();
        stepList.querySelector('input')?.focus();
    });

    root.querySelector('[data-add-step]').addEventListener('click', () => {
        steps.push({
            code: '', label: 'New step', receiver: { type: 'permission', permission: '' },
            station: false, when: 'always', self: 'never', due_days: 2, outcomes: ['approve', 'return', 'reject'],
        });
        renderEditor();
        const inputs = stepList.querySelectorAll('[data-field="label"]');
        inputs[inputs.length - 1]?.select();
    });

    async function save() {
        ui.clearErrors(editorBody);
        try {
            const result = await api.saveWorkflowDraft(detail.process.code, { steps, note: noteInput.value });
            showDetail(result, true);
            ui.toast(result.message);
            return true;
        } catch (error) {
            renderMessages(error.warnings || detail.warnings);
            ui.showErrors(editorBody, error);
            return false;
        }
    }

    root.querySelector('[data-save]').addEventListener('click', save);

    root.querySelector('[data-publish]').addEventListener('click', async () => {
        const ok = await ui.confirmDialog({
            title: `Publish ${detail.process.label}?`,
            message: 'New requests will follow these steps. Requests already on their way keep the version they started with.',
            confirmText: 'Publish', danger: false,
        });
        if (!ok || !(await save())) return;
        try {
            const result = await api.publishWorkflow(detail.process.code, { note: noteInput.value });
            showDetail(result);
            ui.toast(result.message);
        } catch (error) {
            renderMessages(error.warnings || detail.warnings);
            ui.showErrors(editorBody, error);
        }
    });

    root.querySelector('[data-discard]').addEventListener('click', async () => {
        const ok = await ui.confirmDialog({ title: 'Discard the draft?', message: 'Your unpublished changes to these steps will be lost.', confirmText: 'Discard' });
        if (!ok) return;
        try {
            const result = await api.discardWorkflowDraft(detail.process.code);
            showDetail(result);
            ui.toast(result.message);
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    });

    versionList.addEventListener('click', async (event) => {
        const view = event.target.closest('[data-view]');
        const copy = event.target.closest('[data-copy]');
        if (view) {
            steps = null;
            viewing = detail.versions.find((version) => version.id === Number(view.dataset.view));
            renderEditor();
            preview.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (copy) {
            try {
                const result = await api.copyWorkflowVersion(detail.process.code, copy.dataset.copy);
                showDetail(result);
                ui.toast(result.message);
            } catch (error) {
                ui.toast(error.message, 'error');
            }
        }
    });

    limitForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        ui.clearErrors(limitForm);
        try {
            const result = await api.saveSettings({ approval_limit: limitForm.approval_limit.value });
            overview = { ...overview, ...result };
            renderProcesses();
            if (detail) renderPreview(steps || (viewing || detail.live).steps);
            ui.toast(result.message);
        } catch (error) {
            ui.showErrors(limitForm, error);
        }
    });

    load();
});
