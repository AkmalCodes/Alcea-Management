/*
 * Requests, assets and the forecast for the static demo, kept in this browser (localStorage).
 * The browser twin of app/Workflow (WorkflowService, Effects, RequestPresenter, RequestMessages):
 * the rules themselves come from public/js/core/workflow-core.js, which the tests run against the
 * same scenarios as the PHP rules, and the steps from config/workflows.json (window.ALCEA_DEMO_DATA.rules).
 */
(function (Alcea) {
    'use strict';

    const core = window.AlceaWorkflowCore;
    const d = Alcea.demoInternals;
    const LocalApi = Alcea.LocalApi;
    const ApiError = d.ApiError;
    const OPEN = ['pending', 'returned'];
    const REQUEST_PER_PAGE = 10;
    const ASSET_TYPES = { equipment: 'Equipment', appliance: 'Appliance', furniture: 'Furniture', electronics: 'Electronics' };
    const DISPOSAL_METHODS = { sell: 'Sell', donate: 'Donate', scrap: 'Scrap', trade_in: 'Trade in' };
    const MAX_PHOTO_BYTES = 4 * 1024 * 1024;

    const processConfig = (process) => d.rules().processes[process];
    const fail = (field, message) => { throw d.validationError({ [field]: [message] }); };
    const forbidden = (message) => new ApiError(message, 403);

    function qtyText(value) {
        return String(d.round2(Number(value)));
    }

    // ---------- users as the rules see them ----------
    function userById(state, id) {
        return state.users.find((user) => user.id === id);
    }

    function ruleUser(state, user) {
        const client = d.toClient(state, user);
        return { id: client.id, permissions: client.permissions, station: client.station };
    }

    function signedIn(state) {
        const client = d.requireUser();
        return state.users.find((user) => user.id === client.id);
    }

    function roleName(state, user) {
        return state.roles.find((role) => role.id === user.role_id)?.name ?? null;
    }

    function approvalLimit(state) {
        return Number(state.settings.approval_limit ?? 100);
    }

    // ---------- workflow versions (same as App\Workflow\Definitions) ----------
    const FORM_STEPS = ['assess', 'inspect', 'complete'];
    const DEFAULT_DUE_DAYS = 2;

    /** Fill the fields a seed step leaves out, so every reader sees one shape. */
    function normaliseStep(step) {
        const out = { ...step };
        out.receiver = out.receiver || { type: 'permission', permission: out.permission || null };
        out.due_days = Number(out.due_days ?? DEFAULT_DUE_DAYS);
        out.outcomes = [...new Set(['approve', ...(out.outcomes || ['approve', 'return', 'reject'])])];
        out.station = Boolean(out.station);
        out.when = out.when || 'always';
        out.self = out.self || 'never';
        if (FORM_STEPS.includes(out.code)) out.form = out.code;
        return out;
    }

    /** The published version of a process; version 1 is made from the seed steps when there is none. */
    function publishedVersion(state, process) {
        state.workflowVersions = state.workflowVersions || [];
        let version = state.workflowVersions.find((row) => row.process === process && row.status === 'published');
        if (!version) {
            state.nextVersionId = state.nextVersionId || 1;
            version = {
                id: state.nextVersionId++, process, version: 1, status: 'published', note: 'Starting setup',
                steps: processConfig(process).steps.map(normaliseStep), published_at: d.nowIso(), published_by: null,
            };
            state.workflowVersions.push(version);
        }
        return version;
    }

    /** Config meta with the steps of the version the request was raised on. */
    function requestProcess(state, request) {
        const version = (state.workflowVersions || []).find((row) => row.id === request.workflow_version_id) || publishedVersion(state, request.process);
        return { ...processConfig(request.process), steps: version.steps.map(normaliseStep) };
    }

    // ---------- requests ----------
    function steps(state, request) {
        const byCode = Object.fromEntries(requestProcess(state, request).steps.map((step) => [step.code, step]));
        return request.route.map((code) => byCode[code]);
    }

    function currentStep(state, request) {
        return steps(state, request).find((step) => step.code === request.current_step) || null;
    }

    // ---------- tasks (same as WorkflowService) ----------
    function tasksOf(state, request) {
        return (state.tasks || []).filter((task) => task.request_id === request.id);
    }

    /** The user's open task on the current step, or null. Only a task holder may act. */
    function openTask(state, request, user) {
        if (request.status !== 'pending' || !request.current_step) return null;
        return tasksOf(state, request).find((task) => task.status === 'open' && task.step === request.current_step && task.user_id === user.id) || null;
    }

    function canAct(state, request, user) {
        return Boolean(openTask(state, request, user));
    }

    function openOnCurrentStep(state, request) {
        if (request.status !== 'pending') return [];
        return tasksOf(state, request).filter((task) => task.status === 'open' && task.step === request.current_step);
    }

    function stepLabel(state, request, step) {
        if (step === null) return 'Resubmit';
        return requestProcess(state, request).steps.find((row) => row.code === step)?.label || step;
    }

    /** A transaction-log line about this request (same as WorkflowService::audit). */
    function audit(state, request, event, text, { by = undefined, after = null } = {}) {
        d.audit(state, event, `${request.ref_no} ${processConfig(request.process).label}: ${text}`, {
            subjectType: 'WorkflowRequest', subjectId: request.id, reference: request.ref_no, station: request.station, after, by,
        });
    }

    /** Same as Effects::audit: the change itself, tagged with the request. */
    function effectAudit(state, request, event, text, subject, subjectType, before, after) {
        d.audit(state, event, `${text} · ${request.ref_no}`, {
            subjectType, subjectId: subject ? subject.id : null, before, after, reference: request.ref_no, station: request.station,
        });
    }

    function giveTask(state, request, user, step, dueDays) {
        const now = d.nowIso();
        state.tasks = state.tasks || [];
        state.nextTaskId = state.nextTaskId || 1;
        const task = {
            id: state.nextTaskId++, request_id: request.id, step, user_id: user.id, status: 'open',
            due_at: core.dueAt(now, dueDays), acted_at: null, closed_reason: null, created_at: now,
        };
        state.tasks.push(task);
        audit(state, request, 'task.assigned', `${stepLabel(state, request, step)} task given to ${user.name}, due in ${dueDays} days`,
            { after: { user: user.name, step, due_at: task.due_at } });
    }

    /** Same as WorkflowService::userDeactivated. */
    function userDeactivated(state, user) {
        (state.tasks || []).filter((task) => task.user_id === user.id && task.status === 'open').forEach((task) => {
            Object.assign(task, { status: 'closed', closed_reason: `${user.name} was deactivated` });
            const request = state.requests.find((row) => row.id === task.request_id);
            audit(state, request, 'task.closed', `${stepLabel(state, request, task.step)} task of ${user.name} closed: deactivated`);
            const stillOpen = tasksOf(state, request).some((other) => other.status === 'open' && other.step === request.current_step);
            if (request.status === 'pending' && task.step === request.current_step && !stillOpen) {
                assignTasks(state, request, currentStep(state, request));
            }
        });
    }

    /** One open task for every active user who receives the step (none = "no receiver"). */
    function assignTasks(state, request, step) {
        const active = state.users.filter((user) => user.active !== false);
        const requester = userById(state, request.requested_by);
        core.receivers(step, active.map((user) => ruleUser(state, user)), ruleUser(state, requester), request.station)
            .forEach((receiver) => giveTask(state, request, userById(state, receiver.id), step.code, step.due_days ?? DEFAULT_DUE_DAYS));
    }

    function closeOpenTasks(state, request, reason) {
        tasksOf(state, request).filter((task) => task.status === 'open').forEach((task) => {
            Object.assign(task, { status: 'closed', closed_reason: reason });
            audit(state, request, 'task.closed', `${stepLabel(state, request, task.step)} task of ${userById(state, task.user_id)?.name} closed: ${reason}`);
        });
    }

    /** The acting receiver's task is done; everyone else's open task closes with the reason. */
    function finishTask(state, request, task, reason) {
        Object.assign(task, { status: 'done', acted_at: d.nowIso() });
        audit(state, request, 'task.done', `${stepLabel(state, request, task.step)} task done by ${userById(state, task.user_id)?.name}`);
        closeOpenTasks(state, request, reason);
    }

    function presentTask(task) {
        return {
            id: task.id, step: task.step, status: task.status, due_at: task.due_at,
            overdue: core.isOverdue(task, d.nowIso()),
            age_days: Math.floor((Date.now() - new Date(task.created_at).getTime()) / 86400000),
            acted_at: task.acted_at, closed_reason: task.closed_reason, created_at: task.created_at,
        };
    }

    function log(state, request, step, decision, user, remark = null, fields = null) {
        request.actions.push({
            step,
            decision,
            user_id: user ? user.id : null,
            user_name: user ? user.name : null,
            role_name: user ? roleName(state, user) : null,
            remark: remark || null,
            fields,
            created_at: d.nowIso(),
        });
        request.updated_at = d.nowIso();
        const text = decision.charAt(0).toUpperCase() + decision.slice(1) + (step ? ` at ${stepLabel(state, request, step)}` : '') + (remark ? ` (${remark})` : '');
        const after = {};
        if (remark) after.remark = remark;
        if (fields && Object.keys(fields).length) after.fields = fields;
        audit(state, request, `workflow.${decision}`, text, { by: user || null, after: Object.keys(after).length ? after : null });
    }

    /** PREFIX/0001/YY: one counter per prefix and year. */
    function nextReference(state, prefix) {
        const year = String(new Date().getFullYear()).slice(-2);
        const key = `${prefix}/${year}`;
        state.counters[key] = (state.counters[key] || 0) + 1;
        return `${prefix}/${String(state.counters[key]).padStart(4, '0')}/${year}`;
    }

    function subjectOf(state, request) {
        if (request.subject_type === 'item') return state.items.find((item) => item.id === request.subject_id) || null;
        if (request.subject_type === 'asset') return state.assets.find((asset) => asset.id === request.subject_id) || null;
        return null;
    }

    // ---------- effects (same as app/Workflow/Effects.php) ----------
    function checkStock(item, change) {
        if (item && item.quantity + change < 0) fail('change', `Only ${item.quantity} ${item.unit} in stock.`);
    }

    function check(process, payload, subject) {
        if (process === 'stock_out') checkStock(subject, payload.change);
        if (process === 'asset_damage' && subject.status !== 'active') fail('asset', 'Only an active asset can be reported damaged.');
        if (process === 'asset_disposal' && !['active', 'damaged'].includes(subject.status)) fail('asset', 'This asset is already being disposed of.');
    }

    function onRaise(state, request) {
        if (['asset_damage', 'asset_disposal'].includes(request.process)) {
            const asset = subjectOf(state, request);
            request.payload.previous_status = asset.status;
            asset.status = request.process === 'asset_damage' ? 'damaged' : 'disposal_pending';
            effectAudit(state, request, 'asset.status', `${asset.name} marked ${asset.status}`, asset, 'Asset', { status: request.payload.previous_status }, { status: asset.status });
        }
    }

    async function stepFields(request, step, fields, remark, photo) {
        const key = `${request.process}.${step}`;
        if (key === 'asset_damage.assess') {
            if (!['repair', 'write_off'].includes(fields.outcome)) fail('outcome', 'Choose repair or write off.');
            return { outcome: fields.outcome };
        }
        if (key === 'asset_disposal.inspect' && !remark) fail('remark', 'Write what you found when you inspected the asset.');
        if (key === 'asset_disposal.complete') {
            const errors = {};
            const method = fields.method;
            if (!DISPOSAL_METHODS[method]) errors.method = ['The selected method is invalid.'];
            const price = fields.sale_price;
            if (method === 'sell' && (price === undefined || price === '')) errors.sale_price = ['Enter the sale price.'];
            else if (price !== undefined && price !== '' && (Number.isNaN(Number(price)) || Number(price) < 0)) errors.sale_price = ['The sale price must be at least 0.'];
            if (method === 'sell' && !fields.receipt_no) errors.receipt_no = ['Enter the receipt number.'];
            if (method === 'donate' && !fields.recipient) errors.recipient = ['Who received the asset?'];
            if (['scrap', 'trade_in'].includes(method) && !remark) errors.remark = ['Add a remark about how it was disposed of.'];
            if (!photo || !photo.size) errors.photo = ['Attach a photo as proof.'];
            else if (!/^image\//.test(photo.type)) errors.photo = ['The photo must be an image.'];
            else if (photo.size > MAX_PHOTO_BYTES) errors.photo = ['The photo may not be larger than 4 MB.'];
            if (Object.keys(errors).length) throw d.validationError(errors);
            const clean = { method, photo: await d.shrinkImage(photo) };
            if (price !== undefined && price !== '') clean.sale_price = d.round2(Number(price));
            if (fields.receipt_no) clean.receipt_no = String(fields.receipt_no).slice(0, 60);
            if (fields.recipient) clean.recipient = String(fields.recipient).slice(0, 255);
            return clean;
        }
        return {};
    }

    function lastApproved(request, step) {
        return [...request.actions].reverse().find((action) => action.step === step && action.decision === 'approved');
    }

    function apply(state, request) {
        const payload = request.payload;
        const by = userById(state, request.requested_by).name;
        const note = (text) => `${text} · ${request.ref_no}`;
        const item = request.subject_type === 'item' ? d.findItem(state, request.subject_id) : null;

        switch (request.process) {
            case 'stock_in':
            case 'stock_out':
                checkStock(item, payload.change);
                effectAudit(state, request, 'stock.moved', `${item.name} ${payload.change > 0 ? '+' : ''}${payload.change} ${item.unit} (${payload.reason || 'no reason'})`, item, 'Inventory',
                    { quantity: item.quantity }, { quantity: d.round2(item.quantity + payload.change) });
                item.quantity = d.round2(item.quantity + payload.change);
                item.updated_at = d.nowIso();
                d.pushAction(state, item, 'adjusted', payload.change, note(payload.reason), by);
                break;
            case 'stock_count': {
                const difference = d.round2(payload.counted - item.quantity);
                effectAudit(state, request, 'stock.moved', `${item.name} counted ${payload.counted} ${item.unit} (${difference > 0 ? '+' : ''}${difference})`, item, 'Inventory',
                    { quantity: item.quantity }, { quantity: payload.counted });
                item.quantity = payload.counted;
                item.updated_at = d.nowIso();
                d.pushAction(state, item, 'adjusted', difference, note(payload.reason || 'Stock count'), by);
                break;
            }
            case 'item_create': {
                const when = d.nowIso();
                const created = { id: state.nextItemId++, ...payload.data, forecast: [], created_at: when, updated_at: when, deleted_at: null };
                state.items.push(created);
                request.subject_type = 'item';
                request.subject_id = created.id;
                d.pushAction(state, created, 'added', created.quantity, note('New item'), by);
                const { image: ignoredImage, ...facts } = payload.data;
                effectAudit(state, request, 'item.created', `New item ${created.name}`, created, 'Inventory', null, facts);
                break;
            }
            case 'item_update':
                effectAudit(state, request, 'item.updated', `${item.name} details changed`, item, 'Inventory',
                    Object.fromEntries(Object.entries(payload.changes).map(([field, change]) => [field, change.from ?? null])),
                    Object.fromEntries(Object.entries(payload.changes).map(([field, change]) => [field, change.to])));
                Object.entries(payload.changes).forEach(([field, change]) => { item[field] = change.to; });
                item.updated_at = d.nowIso();
                break;
            case 'item_delete':
                d.pushAction(state, item, 'removed', -item.quantity, note(payload.reason || 'Item deleted'), by);
                effectAudit(state, request, 'item.deleted', `${item.name} deleted`, item, 'Inventory', { name: item.name, quantity: item.quantity }, null);
                item.deleted_at = d.nowIso();
                break;
            case 'asset_register': {
                const asset = { id: state.nextAssetId++, ...payload.data, tag: request.ref_no, status: 'active', disposal: null, created_at: d.nowIso() };
                state.assets.push(asset);
                request.subject_type = 'asset';
                request.subject_id = asset.id;
                effectAudit(state, request, 'asset.registered', `Asset ${asset.name} registered as ${asset.tag}`, asset, 'Asset', null, { ...payload.data });
                break;
            }
            case 'asset_damage': {
                const asset = subjectOf(state, request);
                const repaired = lastApproved(request, 'assess')?.fields?.outcome === 'repair';
                asset.status = repaired ? 'active' : 'damaged';
                effectAudit(state, request, 'asset.status', `${asset.name} ${repaired ? 'repaired, back in use' : 'written off'}`, asset, 'Asset', { status: 'damaged' }, { status: asset.status });
                break;
            }
            case 'asset_disposal': {
                const complete = lastApproved(request, 'complete');
                const asset = subjectOf(state, request);
                asset.status = 'disposed';
                asset.disposal = { ...complete.fields, remark: complete.remark, date: d.dateOnly(new Date()), ref_no: request.ref_no };
                effectAudit(state, request, 'asset.disposed', `${asset.name} disposed (${complete.fields.method})`, asset, 'Asset', { status: 'disposal_pending' }, { status: 'disposed', method: complete.fields.method });
                break;
            }
            default:
                break;
        }
    }

    function onClose(state, request) {
        if (['asset_damage', 'asset_disposal'].includes(request.process) && request.payload.previous_status) {
            const asset = subjectOf(state, request);
            if (asset) {
                const before = asset.status;
                asset.status = request.payload.previous_status;
                effectAudit(state, request, 'asset.status', `${asset.name} back to ${asset.status} (${request.status})`, asset, 'Asset', { status: before }, { status: asset.status });
            }
        }
    }

    // ---------- engine (same as WorkflowService) ----------
    function advance(state, request, fromIndex) {
        const list = steps(state, request);
        const requester = userById(state, request.requested_by);
        const result = core.nextPending(list, fromIndex, ruleUser(state, requester), request.station);
        result.auto.forEach((auto) => {
            request.actions.push({
                step: auto.code, decision: 'auto', user_id: null, user_name: requester.name,
                role_name: roleName(state, requester), remark: auto.reason, fields: null, created_at: d.nowIso(),
            });
            audit(state, request, 'workflow.auto', `${stepLabel(state, request, auto.code)} done automatically: ${auto.reason}`, { by: requester });
        });
        if (result.pending === -1) {
            apply(state, request);
            Object.assign(request, { status: 'approved', current_step: null, decided_at: d.nowIso() });
            request.actions.push({ step: null, decision: 'applied', user_id: null, user_name: null, role_name: null, remark: 'Change applied', fields: null, created_at: d.nowIso() });
            audit(state, request, 'workflow.applied', 'Approved and applied');
        } else {
            Object.assign(request, { status: 'pending', current_step: list[result.pending].code });
            assignTasks(state, request, list[result.pending]);
        }
    }

    function authorizeRaise(state, user, process) {
        const config = processConfig(process);
        if (!core.hasPermission(ruleUser(state, user), config.raise)) {
            throw forbidden(`Your role cannot raise "${config.label}" requests.`);
        }
    }

    /** Raise a request; changes are made to a copy of the state and saved only when everything passed. */
    function raise(state, user, process, data) {
        authorizeRaise(state, user, process);
        const version = publishedVersion(state, process);
        const config = { ...processConfig(process), steps: version.steps.map(normaliseStep) };
        check(process, data.payload, data.subject || null);
        const value = d.round2(Number(data.value) || 0);
        const now = d.nowIso();
        const request = {
            id: state.nextRequestId++,
            ref_no: nextReference(state, config.prefix),
            process,
            workflow_version_id: version.id,
            status: 'pending',
            station: data.station,
            subject_type: data.subject_type || null,
            subject_id: data.subject_id || null,
            summary: data.summary,
            value,
            payload: data.payload,
            route: core.route(config, value, approvalLimit(state)).map((step) => step.code),
            current_step: null,
            requested_by: user.id,
            created_at: now,
            updated_at: now,
            decided_at: null,
            actions: [],
        };
        state.requests.push(request);
        log(state, request, null, 'raised', user, data.payload.reason || null);
        onRaise(state, request);
        advance(state, request, 0);
        return request;
    }

    // ---------- shaping (same as RequestPresenter) ----------
    function summary(state, request, viewer) {
        const config = processConfig(request.process);
        const step = currentStep(state, request);
        const requester = userById(state, request.requested_by);
        const waitingTasks = openOnCurrentStep(state, request);
        const mine = tasksOf(state, request).find((task) => task.user_id === viewer.id && task.status === 'open'
            && (task.step === null || task.step === request.current_step));
        return {
            id: request.id,
            ref_no: request.ref_no,
            process: request.process,
            process_label: config.label,
            status: request.status,
            station: request.station,
            station_label: request.station ? d.stationLabel(request.station) : null,
            subject_type: request.subject_type,
            subject_id: request.subject_id,
            summary: request.summary,
            value: request.value,
            current_step: request.current_step,
            current_step_label: step ? step.label : null,
            waiting_for: waitingTasks.map((task) => userById(state, task.user_id).name).sort((a, b) => a.localeCompare(b)),
            no_receiver: request.status === 'pending' && waitingTasks.length === 0,
            my_task: mine ? presentTask(mine) : null,
            requester: { id: requester.id, name: requester.name },
            created_at: request.created_at,
            decided_at: request.decided_at,
            can_act: request.status === 'pending' && Boolean(mine) && mine.step !== null,
        };
    }

    function stepStates(state, request) {
        const lastRound = request.actions.map((action) => action.decision).lastIndexOf('resubmitted');
        const round = request.actions.slice(Math.max(0, lastRound));
        return requestProcess(state, request).steps.map((step) => {
            const last = [...round].reverse().find((action) => action.step === step.code);
            let state = 'waiting';
            if (!request.route.includes(step.code)) state = 'not_needed';
            else if (last?.decision === 'auto') state = 'auto';
            else if (last?.decision === 'approved') state = 'done';
            else if (last?.decision === 'rejected') state = 'rejected';
            else if (last?.decision === 'returned') state = 'returned';
            else if (request.current_step === step.code) state = 'current';
            return { code: step.code, label: step.label, state, when: step.when };
        });
    }

    function detail(state, request, viewer) {
        const labels = Object.fromEntries(requestProcess(state, request).steps.map((step) => [step.code, step.label]));
        const subject = subjectOf(state, request);
        const isRequester = request.requested_by === viewer.id;
        return {
            ...summary(state, request, viewer),
            payload: request.payload,
            subject_name: subject ? (request.subject_type === 'asset' ? `${subject.name} (${subject.tag})` : subject.name) : null,
            steps: stepStates(state, request),
            tasks: tasksOf(state, request).map((task) => ({
                ...presentTask(task),
                step_label: task.step ? labels[task.step] || task.step : 'Resubmit',
                user_name: userById(state, task.user_id).name,
            })),
            approval_limit: approvalLimit(state),
            actions: request.actions.map((action) => ({ ...action, step_label: action.step ? labels[action.step] || action.step : null })),
            can_cancel: isRequester && OPEN.includes(request.status),
            can_resubmit: isRequester && request.status === 'returned',
            step_form: request.status === 'pending' ? (currentStep(state, request)?.form || null) : null,
        };
    }

    // ---------- messages (same as RequestMessages) ----------
    function waiting(row) {
        const names = row.waiting_for;
        const who = names.length === 0 ? 'nobody yet (give someone this permission on Team & roles)'
            : names.length === 1 ? names[0]
                : names.length === 2 ? `${names[0]} or ${names[1]}`
                    : `${names[0]}, ${names[1]} or ${names.length - 2} more`;
        return `Waiting for ${row.current_step_label}: ${who}.`;
    }

    function raisedMessage(row) {
        if (row.status === 'approved') return `Done: ${row.summary} (${row.ref_no}).`;
        if (row.status === 'pending') return `${row.ref_no} sent. ${waiting(row)}`;
        return `${row.ref_no}: ${row.status}.`;
    }

    function actedMessage(row, decision) {
        if (row.status === 'approved') return `${row.ref_no} approved and applied.`;
        if (decision === 'approve') return `${row.ref_no} moved on. ${waiting(row)}`;
        if (decision === 'return') return `${row.ref_no} returned to ${row.requester.name}.`;
        if (decision === 'reject') return `${row.ref_no} rejected.`;
        if (decision === 'cancel') return `${row.ref_no} cancelled.`;
        if (decision === 'resubmit') return row.status === 'pending' ? `${row.ref_no} resubmitted. ${waiting(row)}` : `${row.ref_no} resubmitted.`;
        return `${row.ref_no} saved.`;
    }

    function seesAll(state, user) {
        const permissions = ruleUser(state, user).permissions;
        return ['stock.verify', 'stock.approve', 'asset.assess', 'asset.inspect', 'asset.approve', 'roles.manage'].some((code) => permissions.includes(code));
    }

    function counts(state, user) {
        return {
            tasks: state.requests.filter((request) => canAct(state, request, user)).length,
            returned: state.requests.filter((request) => request.requested_by === user.id && request.status === 'returned').length,
            // Same number as the Open tab of the Tasks page.
            open_tasks: (state.tasks || []).filter((task) => task.user_id === user.id && task.status === 'open').length,
        };
    }

    /** Runs `change` on a fresh copy of the state and saves it only when nothing threw (like a transaction). */
    async function transaction(change) {
        const state = d.load();
        const result = await change(state);
        d.save(state);
        return result;
    }

    function respondRaised(state, request, user, extra = {}) {
        const row = summary(state, request, user);
        const item = request.subject_type === 'item' ? state.items.find((candidate) => candidate.id === request.subject_id) : null;
        return { message: raisedMessage(row), request: row, item: item ? presentItem(state, item) : null, ...extra };
    }

    function amount(quantity, unit) {
        return `${qtyText(quantity)} ${unit || ''}`.trim();
    }

    // ---------- items: open requests, usage, forecast ----------
    function openRequestCount(state, item) {
        return state.requests.filter((request) => request.subject_type === 'item' && request.subject_id === item.id && OPEN.includes(request.status)).length;
    }

    function presentItem(state, item) {
        const { forecast, ...rest } = item;
        return { ...d.present(rest), open_requests_count: openRequestCount(state, item) };
    }

    function monthKey(date) {
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
    }

    function monthFromNow(offset) {
        const date = new Date();
        date.setDate(1);
        date.setMonth(date.getMonth() + offset);
        return monthKey(date);
    }

    function usageOf(state, item) {
        const totals = {};
        state.actions.forEach((action) => {
            if (action.inventory_id !== item.id || action.action_type !== 'adjusted' || action.quantity_changed >= 0) return;
            const key = monthKey(new Date(action.created_at));
            totals[key] = (totals[key] || 0) - action.quantity_changed;
        });
        return Array.from({ length: 12 }, (_, index) => {
            const period = monthFromNow(index - 12);
            return { period, quantity: d.round2(totals[period] || 0) };
        });
    }

    function forecastOf(item) {
        return (item.forecast || []).map((quantity, index) => ({ period: monthFromNow(index), quantity }));
    }

    const original = { listInventory: LocalApi.listInventory, getItem: LocalApi.getItem, dashboard: LocalApi.dashboard };

    Object.assign(LocalApi, {
        async listInventory(filters = {}) {
            const result = await original.listInventory(filters);
            const state = d.load();
            result.items = result.items.map((row) => ({ ...row, forecast: undefined, open_requests_count: openRequestCount(state, row) }));
            return result;
        },

        async getItem(id) {
            const result = await original.getItem(id);
            const state = d.load();
            const user = signedIn(state);
            const item = d.findItem(state, id);
            return {
                item: presentItem(state, item),
                history: result.history,
                forecast: forecastOf(item),
                usage: usageOf(state, item),
                open_requests: state.requests
                    .filter((request) => request.subject_type === 'item' && request.subject_id === item.id && OPEN.includes(request.status))
                    .sort((a, b) => b.id - a.id)
                    .map((request) => summary(state, request, user)),
            };
        },

        // ---------- stock and item changes, as requests ----------
        async createItem(formData) {
            await d.wait();
            d.requireUser();
            const fields = await d.readItemForm(formData, null);
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'item_create');
                const request = raise(state, user, 'item_create', {
                    station: fields.station,
                    summary: `New item: ${fields.name} (${amount(fields.quantity, fields.unit)})`,
                    value: fields.quantity * fields.unit_cost,
                    payload: { data: fields },
                });
                return respondRaised(state, request, user);
            });
        },

        async updateItem(id, formData) {
            await d.wait();
            d.requireUser();
            const before = d.findItem(d.load(), id);
            const fields = await d.readItemForm(formData, before);
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'item_update');
                const item = d.findItem(state, id);
                delete fields.quantity;
                const changes = {};
                Object.entries(fields).forEach(([field, value]) => {
                    const old = item[field] ?? null;
                    const same = String(old ?? '') === String(value ?? '') || (old !== null && value !== null && !Number.isNaN(Number(old)) && !Number.isNaN(Number(value)) && String(old) !== '' && Number(old) === Number(value));
                    if (!same) changes[field] = { from: old, to: value };
                });
                if (!Object.keys(changes).length) fail('name', 'Nothing was changed.');
                const value = changes.unit_cost ? Math.abs(Number(changes.unit_cost.to) - Number(changes.unit_cost.from)) * item.quantity : 0;
                const request = raise(state, user, 'item_update', {
                    station: fields.station || item.station,
                    subject_type: 'item',
                    subject_id: item.id,
                    subject: item,
                    summary: `Edit ${item.name}: ${Object.keys(changes).map((field) => field.replace(/_/g, ' ')).join(', ')}`,
                    value,
                    payload: { changes },
                });
                return respondRaised(state, request, user);
            });
        },

        async adjustStock(id, change, reason) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'stock_in');
                const item = d.findItem(state, id);
                const amountValue = d.round2(Number(change));
                if (!amountValue || Number.isNaN(amountValue)) fail('change', 'Enter an amount other than 0.');
                const request = raise(state, user, amountValue > 0 ? 'stock_in' : 'stock_out', {
                    station: item.station,
                    subject_type: 'item',
                    subject_id: item.id,
                    subject: item,
                    summary: `${item.name} ${amountValue > 0 ? '+' : '−'}${amount(Math.abs(amountValue), item.unit)}`,
                    value: Math.abs(amountValue) * item.unit_cost,
                    payload: { change: amountValue, reason: String(reason || '').trim() || (amountValue > 0 ? 'Stock received' : 'Stock used') },
                });
                return respondRaised(state, request, user);
            });
        },

        async countStock(id, counted, reason) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'stock_count');
                const item = d.findItem(state, id);
                const value = d.round2(Number(counted));
                if (Number.isNaN(value) || value < 0) fail('counted', 'Enter what you counted.');
                if (value === item.quantity) fail('counted', 'The count matches the stock already. Nothing to change.');
                const request = raise(state, user, 'stock_count', {
                    station: item.station,
                    subject_type: 'item',
                    subject_id: item.id,
                    subject: item,
                    summary: `${item.name} counted: ${amount(value, item.unit)} (was ${qtyText(item.quantity)})`,
                    value: Math.abs(value - item.quantity) * item.unit_cost,
                    payload: { counted: value, before: item.quantity, reason: String(reason || '').trim() || 'Stock count' },
                });
                return respondRaised(state, request, user);
            });
        },

        async deleteItem(id) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'item_delete');
                const item = d.findItem(state, id);
                const request = raise(state, user, 'item_delete', {
                    station: item.station,
                    subject_type: 'item',
                    subject_id: item.id,
                    subject: item,
                    summary: `Delete ${item.name}`,
                    payload: { reason: 'Item deleted' },
                });
                return respondRaised(state, request, user);
            });
        },

        // ---------- requests ----------
        async listRequests(filters = {}) {
            await d.wait();
            const state = d.load();
            const user = signedIn(state);
            const tab = filters.tab || 'tasks';
            let rows = [...state.requests].sort((a, b) => b.id - a.id);
            if (tab === 'mine') rows = rows.filter((request) => request.requested_by === user.id);
            else if (tab === 'all') rows = seesAll(state, user) ? rows : [];
            else rows = rows.filter((request) => canAct(state, request, user));
            if (filters.status) rows = rows.filter((request) => request.status === filters.status);
            const page = d.paginate(rows, filters.page, REQUEST_PER_PAGE);
            return {
                items: page.items.map((request) => summary(state, request, user)),
                meta: page.meta,
                counts: counts(state, user),
                sees_all: seesAll(state, user),
            };
        },

        async requestCounts() {
            const state = d.load();
            return counts(state, signedIn(state));
        },

        async getRequest(id) {
            await d.wait();
            const state = d.load();
            const user = signedIn(state);
            const request = state.requests.find((candidate) => String(candidate.id) === String(id));
            if (!request) throw new ApiError('That request does not exist.', 404);
            if (!seesAll(state, user) && request.requested_by !== user.id && !canAct(state, request, user)) {
                throw forbidden('You cannot see this request.');
            }
            return { request: detail(state, request, user) };
        },

        /** fields: FormData (decision, remark, fields[...], photo) or a plain object. */
        async actOnRequest(id, input) {
            await d.wait();
            const get = (name) => (input instanceof FormData ? input.get(name) : input[name]);
            const decision = get('decision');
            const remark = String(get('remark') || '').trim();
            const fields = {};
            if (input instanceof FormData) {
                for (const [key, value] of input.entries()) {
                    const match = key.match(/^fields\[(\w+)\]$/);
                    if (match) fields[match[1]] = value;
                }
            } else Object.assign(fields, input.fields || {});
            const photo = input instanceof FormData ? input.get('photo') : null;

            const state = d.load();
            const user = signedIn(state);
            const request = state.requests.find((candidate) => String(candidate.id) === String(id));
            if (!request) throw new ApiError('That request does not exist.', 404);
            if (request.status !== 'pending') fail('request', 'This request is not waiting for anyone.');
            const task = openTask(state, request, user);
            if (!task) throw forbidden('You cannot act on this step.');
            if (['reject', 'return'].includes(decision) && !remark) fail('remark', decision === 'reject' ? 'Say why you reject it.' : 'Say what needs changing.');
            const step = currentStep(state, request);

            if (decision === 'approve') {
                const clean = await stepFields(request, step.code, fields, remark, photo);
                finishTask(state, request, task, `Done by ${user.name}`);
                log(state, request, step.code, 'approved', user, remark, Object.keys(clean).length ? clean : null);
                advance(state, request, request.route.indexOf(step.code) + 1); // throws (nothing saved) if the change no longer fits
            } else if (decision === 'return') {
                finishTask(state, request, task, `Returned by ${user.name}`);
                log(state, request, step.code, 'returned', user, remark);
                Object.assign(request, { status: 'returned', current_step: null });
                // The requester's turn: fix and resubmit (or cancel).
                giveTask(state, request, userById(state, request.requested_by), null, DEFAULT_DUE_DAYS);
            } else {
                finishTask(state, request, task, `Rejected by ${user.name}`);
                log(state, request, step.code, 'rejected', user, remark);
                Object.assign(request, { status: 'rejected', current_step: null, decided_at: d.nowIso() });
                onClose(state, request);
            }
            d.save(state);
            const row = detail(state, request, user);
            return { message: actedMessage(row, decision), request: row };
        },

        async cancelRequest(id, remark) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                const request = state.requests.find((candidate) => String(candidate.id) === String(id));
                if (!request) throw new ApiError('That request does not exist.', 404);
                if (request.requested_by !== user.id) throw forbidden('Only the person who raised this request can do that.');
                if (!OPEN.includes(request.status)) fail('request', 'Only an open request can be cancelled.');
                closeOpenTasks(state, request, 'Cancelled by the requester');
                log(state, request, null, 'cancelled', user, remark);
                Object.assign(request, { status: 'cancelled', current_step: null, decided_at: d.nowIso() });
                onClose(state, request);
                const row = detail(state, request, user);
                return { message: actedMessage(row, 'cancel'), request: row };
            });
        },

        async resubmitRequest(id, input = {}) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                const request = state.requests.find((candidate) => String(candidate.id) === String(id));
                if (!request) throw new ApiError('That request does not exist.', 404);
                if (request.requested_by !== user.id) throw forbidden('Only the person who raised this request can do that.');
                if (request.status !== 'returned') fail('request', 'Only a returned request can be resubmitted.');

                const newAmount = input.amount === undefined || input.amount === '' ? null : d.round2(Number(input.amount));
                if (newAmount !== null && ['stock_in', 'stock_out', 'stock_count'].includes(request.process)) {
                    if (Number.isNaN(newAmount) || newAmount <= 0) fail('amount', 'The amount must be greater than 0.');
                    const item = d.findItem(state, request.subject_id);
                    if (request.process === 'stock_count') {
                        Object.assign(request.payload, { counted: newAmount, before: item.quantity });
                        request.value = d.round2(Math.abs(newAmount - item.quantity) * item.unit_cost);
                        request.summary = `${item.name} counted: ${amount(newAmount, item.unit)} (was ${qtyText(item.quantity)})`;
                    } else {
                        request.payload.change = request.process === 'stock_in' ? newAmount : -newAmount;
                        request.value = d.round2(newAmount * item.unit_cost);
                        request.summary = `${item.name} ${request.process === 'stock_in' ? '+' : '−'}${amount(newAmount, item.unit)}`;
                    }
                    check(request.process, request.payload, item);
                }
                request.route = core.route(requestProcess(state, request), request.value, approvalLimit(state)).map((step) => step.code);
                request.status = 'pending';
                tasksOf(state, request).filter((task) => task.step === null && task.status === 'open')
                    .forEach((task) => Object.assign(task, { status: 'done', acted_at: d.nowIso() }));
                log(state, request, null, 'resubmitted', user, String(input.remark || '').trim() || null);
                advance(state, request, 0);
                const row = detail(state, request, user);
                return { message: actedMessage(row, 'resubmit'), request: row };
            });
        },

        // ---------- assets ----------
        async listAssets(filters = {}) {
            await d.wait();
            const state = d.load();
            signedIn(state);
            const search = String(filters.search || '').trim().toLowerCase();
            let rows = [...state.assets].sort((a, b) => a.name.localeCompare(b.name));
            if (filters.status) rows = rows.filter((asset) => asset.status === filters.status);
            if (search) rows = rows.filter((asset) => asset.name.toLowerCase().includes(search) || asset.tag.toLowerCase().includes(search));
            const page = d.paginate(rows, filters.page, d.PER_PAGE);
            const statusCounts = {};
            ['active', 'damaged', 'disposal_pending', 'disposed'].forEach((status) => {
                statusCounts[status] = state.assets.filter((asset) => asset.status === status).length;
            });
            return { items: page.items, meta: page.meta, counts: statusCounts };
        },

        async getAsset(id) {
            await d.wait();
            const state = d.load();
            const user = signedIn(state);
            const asset = state.assets.find((candidate) => String(candidate.id) === String(id));
            if (!asset) throw new ApiError('That asset does not exist.', 404);
            return {
                asset,
                requests: state.requests
                    .filter((request) => request.subject_type === 'asset' && request.subject_id === asset.id)
                    .sort((a, b) => b.id - a.id)
                    .map((request) => summary(state, request, user)),
            };
        },

        async registerAsset(input) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'asset_register');
                const errors = {};
                const data = {
                    name: String(input.name || '').trim(),
                    type: input.type,
                    station: input.station,
                    purchase_date: input.purchase_date || null,
                    cost: input.cost,
                    supplier: String(input.supplier || '').trim() || null,
                    notes: String(input.notes || '').trim() || null,
                };
                if (!data.name) errors.name = ['The name field is required.'];
                if (!ASSET_TYPES[data.type]) errors.type = ['The selected type is invalid.'];
                if (!['bar', 'kitchen', 'store'].includes(data.station)) errors.station = ['The station field is required.'];
                if (data.cost === '' || data.cost === undefined || Number.isNaN(Number(data.cost)) || Number(data.cost) < 0) errors.cost = ['The cost field is required.'];
                if (data.purchase_date && new Date(`${data.purchase_date}T00:00:00`) > new Date()) errors.purchase_date = ['The purchase date cannot be in the future.'];
                if (Object.keys(errors).length) throw d.validationError(errors);
                data.cost = d.round2(Number(data.cost));
                const request = raise(state, user, 'asset_register', {
                    station: data.station,
                    summary: `Register asset: ${data.name} (RM ${data.cost.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`,
                    value: data.cost,
                    payload: { data },
                });
                return respondRaised(state, request, user);
            });
        },

        async reportDamage(id, reason) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'asset_damage');
                const asset = state.assets.find((candidate) => String(candidate.id) === String(id));
                if (!asset) throw new ApiError('That asset does not exist.', 404);
                if (!String(reason || '').trim()) fail('reason', 'Describe the damage.');
                const request = raise(state, user, 'asset_damage', {
                    station: asset.station,
                    subject_type: 'asset',
                    subject_id: asset.id,
                    subject: asset,
                    summary: `Damage: ${asset.name} (${asset.tag})`,
                    payload: { reason: String(reason).trim() },
                });
                return respondRaised(state, request, user);
            });
        },

        async raiseDisposal(id, input) {
            await d.wait();
            return transaction((state) => {
                const user = signedIn(state);
                authorizeRaise(state, user, 'asset_disposal');
                const asset = state.assets.find((candidate) => String(candidate.id) === String(id));
                if (!asset) throw new ApiError('That asset does not exist.', 404);
                const errors = {};
                if (!DISPOSAL_METHODS[input.method]) errors.method = ['The selected method is invalid.'];
                if (!String(input.reason || '').trim()) errors.reason = ['Say why it should be disposed of.'];
                if (Object.keys(errors).length) throw d.validationError(errors);
                const request = raise(state, user, 'asset_disposal', {
                    station: asset.station,
                    subject_type: 'asset',
                    subject_id: asset.id,
                    subject: asset,
                    summary: `Dispose: ${asset.name} (${asset.tag}) by ${DISPOSAL_METHODS[input.method].toLowerCase()}`,
                    value: asset.cost,
                    payload: { proposed_method: input.method, reason: String(input.reason).trim() },
                });
                return respondRaised(state, request, user);
            });
        },

        // ---------- dashboard additions ----------
        async dashboard(activityPage = 1) {
            const result = await original.dashboard(activityPage);
            const state = d.load();
            const user = signedIn(state);
            const tasks = state.requests.filter((request) => canAct(state, request, user)).sort((a, b) => a.id - b.id);
            result.low_stock = result.low_stock.map((row) => ({ ...row, forecast: undefined }));
            result.expiring = result.expiring.map((row) => ({ ...row, forecast: undefined }));
            const taskRows = tasks.map((request) => summary(state, request, user));
            result.tasks = { total: taskRows.length, overdue: taskRows.filter((row) => row.my_task?.overdue).length, items: taskRows.slice(0, 5) };
            result.my_requests = state.requests.filter((request) => request.requested_by === user.id)
                .sort((a, b) => b.id - a.id).slice(0, 4).map((request) => summary(state, request, user));
            // This month's forecast and how many days the stock lasts at that rate (same rule as DashboardController).
            result.forecast = state.items
                .filter((item) => !item.deleted_at && (item.forecast || []).length)
                .map((item) => {
                    const monthly = item.forecast[0];
                    const days = monthly > 0 ? Math.floor(item.quantity / (monthly / 30)) : null;
                    return {
                        id: item.id, name: item.name, unit: item.unit, quantity: item.quantity, forecast: monthly,
                        days_left: days, reorder: days !== null && days < 7, image_url: d.present(item).image_url,
                    };
                })
                .sort((a, b) => (a.days_left ?? Infinity) - (b.days_left ?? Infinity))
                .slice(0, 6);
            return result;
        },
    });

    // Shared with demo-admin.js (workflow setup, team tree, transaction log, role dashboards).
    Alcea.demoWorkflow = {
        core, normaliseStep, publishedVersion, processConfig, ruleUser, signedIn, approvalLimit, summary, canAct,
        tasksOf, closeOpenTasks, userById, userDeactivated, FORM_STEPS, DEFAULT_DUE_DAYS,
    };
})(window.Alcea);
