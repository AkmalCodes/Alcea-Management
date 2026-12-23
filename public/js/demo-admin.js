/*
 * Workflow setup, the team tree, the transaction log and the role dashboards for the static demo.
 * The browser twin of Admin\WorkflowSetupController, Admin\AccessController (team tree, deactivate),
 * Admin\LogController and the DashboardController cards. Rules come from workflow-core.js.
 */
(function (Alcea) {
    'use strict';

    const d = Alcea.demoInternals;
    const w = Alcea.demoWorkflow;
    const LocalApi = Alcea.LocalApi;
    const ApiError = d.ApiError;
    const OUTCOMES = ['approve', 'return', 'reject'];

    const processes = () => d.rules().processes;
    const label = (process) => processes()[process].label;
    const stepNames = (steps) => steps.map((step) => step.label || step.code);

    function known(process) {
        if (!processes()[process]) throw new ApiError('That process does not exist.', 404);
    }

    // ---------- workflow setup (same as WorkflowSetupController) ----------
    function required(process) {
        const codes = processes()[process].steps.map((step) => step.code);
        return w.FORM_STEPS.filter((code) => codes.includes(code));
    }

    function draftOf(state, process) {
        return (state.workflowVersions || []).find((row) => row.process === process && row.status === 'draft') || null;
    }

    function setupContext(state, process) {
        return {
            required: required(process),
            permissions: Object.keys(d.rules().permissions),
            users: state.users.map((user) => ({ ...w.ruleUser(state, user), active: user.active !== false })),
            stations: d.rules().stations,
        };
    }

    function cleanSteps(process, steps) {
        const needed = required(process);
        const codes = [];
        return (steps || []).map((raw) => {
            const step = raw && typeof raw === 'object' ? raw : {};
            const stepLabel = String(step.label || '').trim();
            let code = String(step.code || '');
            const valid = /^[a-z][a-z0-9_]{0,30}$/.test(code)
                && (!w.FORM_STEPS.includes(code) || needed.includes(code))
                && !codes.includes(code);
            if (!valid) {
                let base = stepLabel.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
                    .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 24) || 'step';
                if (!/^[a-z]/.test(base)) base = `step_${base}`;
                code = base;
                for (let i = 2; codes.includes(code) || w.FORM_STEPS.includes(code); i++) code = `${base}_${i}`;
            }
            codes.push(code);
            const receiver = step.receiver || {};
            const due = step.due_days;
            return {
                code,
                label: stepLabel,
                receiver: receiver.type === 'user'
                    ? { type: 'user', user_id: Number(receiver.user_id) || 0, fallback: String(receiver.fallback || '') }
                    : { type: 'permission', permission: String(receiver.permission || '') },
                station: Boolean(step.station),
                when: String(step.when || ''),
                self: String(step.self || ''),
                due_days: due === '' || due === null || due === undefined || Number.isNaN(Number(due)) ? null : Number(due),
                outcomes: OUTCOMES.filter((outcome) => outcome === 'approve' || (step.outcomes || []).includes(outcome)),
            };
        });
    }

    function checkSteps(state, process, steps) {
        const result = w.core.validateSetup(steps, setupContext(state, process));
        if (!result.errors.length) return result.warnings;
        const errors = {};
        result.errors.forEach((error) => {
            const key = error.step === null ? 'steps' : `steps.${error.step}.${error.field}`;
            (errors[key] = errors[key] || []).push(error.message);
        });
        const failure = d.validationError(errors);
        failure.warnings = result.warnings;
        throw failure;
    }

    function openCounts(state, process) {
        const counts = {};
        state.requests.filter((request) => request.process === process && request.status === 'pending')
            .forEach((request) => { counts[request.workflow_version_id] = (counts[request.workflow_version_id] || 0) + 1; });
        return counts;
    }

    function setupOverview(state) {
        return {
            processes: Object.entries(processes()).map(([code, config]) => {
                const live = w.publishedVersion(state, code);
                return {
                    code,
                    label: config.label,
                    live_version: live.version,
                    steps: live.steps.length,
                    has_draft: Boolean(draftOf(state, code)),
                    open_requests: state.requests.filter((request) => request.process === code && request.status === 'pending').length,
                };
            }),
            permissions: Object.entries(d.rules().permissions).map(([code, text]) => ({ code, label: text })),
            stations: Object.entries(d.rules().stations).map(([code, text]) => ({ code, label: text })),
            roles: state.roles.map((role) => ({ name: role.name, permissions: d.rolePermissions(role) })),
            users: [...state.users].sort((a, b) => a.name.localeCompare(b.name)).map((user) => ({ id: user.id, name: user.name, active: user.active !== false })),
            approval_limit: w.approvalLimit(state),
            self_rules: d.rules().self_rules,
        };
    }

    function setupDetail(state, process) {
        const live = w.publishedVersion(state, process);
        const draft = draftOf(state, process);
        const open = openCounts(state, process);
        const present = (version) => ({
            id: version.id,
            version: version.version,
            status: version.status,
            note: version.note || null,
            steps: version.steps.map(w.normaliseStep),
            published_at: version.published_at || null,
            published_by: version.published_by ? (w.userById(state, version.published_by)?.name ?? null) : null,
            open_requests: open[version.id] || 0,
        });
        const editing = draft || live;
        return {
            process: { code: process, label: label(process), required: required(process) },
            live: present(live),
            draft: draft ? present(draft) : null,
            versions: state.workflowVersions.filter((row) => row.process === process && row.status !== 'draft')
                .sort((a, b) => b.version - a.version).map(present),
            warnings: w.core.validateSetup(editing.steps.map(w.normaliseStep), setupContext(state, process)).warnings,
        };
    }

    function newDraft(state, process, user) {
        const version = Math.max(0, ...state.workflowVersions.filter((row) => row.process === process).map((row) => row.version)) + 1;
        const draft = { id: state.nextVersionId++, process, version, status: 'draft', note: null, steps: [], created_by: user.id, published_at: null, published_by: null };
        state.workflowVersions.push(draft);
        return draft;
    }

    Object.assign(LocalApi, {
        async workflowsData() {
            await d.wait();
            d.requirePermission('workflow.manage');
            const state = d.load();
            const result = setupOverview(state);
            d.save(state); // publishedVersion() may have made version 1
            return result;
        },

        async workflowDetail(process) {
            await d.wait();
            d.requirePermission('workflow.manage');
            known(process);
            const state = d.load();
            const result = setupDetail(state, process);
            d.save(state);
            return result;
        },

        async saveWorkflowDraft(process, fields) {
            await d.wait();
            d.requirePermission('workflow.manage');
            known(process);
            const state = d.load();
            const user = w.signedIn(state);
            const steps = cleanSteps(process, fields.steps);
            checkSteps(state, process, steps);
            let draft = draftOf(state, process);
            const isNew = !draft;
            draft = draft || newDraft(state, process, user);
            draft.steps = steps;
            draft.note = String(fields.note || '').trim().slice(0, 255) || draft.note;
            d.audit(state, 'workflow_setup.draft_saved', `${isNew ? 'Started' : 'Saved'} draft v${draft.version} of ${label(process)}`,
                { subjectType: 'WorkflowVersion', subjectId: draft.id, after: { steps: stepNames(steps) } });
            d.save(state);
            return { message: 'Draft saved.', ...setupDetail(state, process) };
        },

        async publishWorkflow(process, fields = {}) {
            await d.wait();
            d.requirePermission('workflow.manage');
            known(process);
            const state = d.load();
            const user = w.signedIn(state);
            const draft = draftOf(state, process);
            if (!draft) throw d.refuse('There is no draft to publish. Edit the steps first.');
            const steps = cleanSteps(process, draft.steps);
            checkSteps(state, process, steps);
            const live = w.publishedVersion(state, process);
            live.status = 'retired';
            Object.assign(draft, {
                steps, status: 'published', published_by: user.id, published_at: d.nowIso(),
                note: String(fields.note || '').trim().slice(0, 255) || draft.note,
            });
            d.audit(state, 'workflow_setup.published', `Published v${draft.version} of ${label(process)}`, {
                subjectType: 'WorkflowVersion', subjectId: draft.id,
                before: { version: live.version, steps: stepNames(live.steps) }, after: { version: draft.version, steps: stepNames(steps) },
            });
            d.save(state);
            return { message: `Version ${draft.version} is live. New requests use it; open ones keep theirs.`, ...setupDetail(state, process) };
        },

        async discardWorkflowDraft(process) {
            await d.wait();
            d.requirePermission('workflow.manage');
            known(process);
            const state = d.load();
            const draft = draftOf(state, process);
            if (draft) {
                d.audit(state, 'workflow_setup.draft_discarded', `Discarded draft v${draft.version} of ${label(process)}`, { subjectType: 'WorkflowVersion', subjectId: draft.id });
                state.workflowVersions = state.workflowVersions.filter((row) => row !== draft);
            }
            d.save(state);
            return { message: 'Draft discarded.', ...setupDetail(state, process) };
        },

        async copyWorkflowVersion(process, versionId) {
            await d.wait();
            d.requirePermission('workflow.manage');
            known(process);
            const state = d.load();
            const user = w.signedIn(state);
            const source = state.workflowVersions.find((row) => row.id === Number(versionId) && row.process === process);
            if (!source) throw new ApiError('That version does not exist.', 404);
            const draft = draftOf(state, process) || newDraft(state, process, user);
            draft.steps = d.clone(source.steps);
            draft.note = `Copy of v${source.version}`;
            d.audit(state, 'workflow_setup.copied', `Copied v${source.version} of ${label(process)} into draft v${draft.version}`,
                { subjectType: 'WorkflowVersion', subjectId: draft.id, after: { steps: stepNames(source.steps) } });
            d.save(state);
            return { message: `Version ${source.version} copied into the draft. Publish it to make it live.`, ...setupDetail(state, process) };
        },

        async saveSettings(fields) {
            await d.wait();
            d.requirePermission('workflow.manage');
            const limit = Number(fields.approval_limit);
            if (fields.approval_limit === '' || !Number.isFinite(limit) || limit < 0 || limit > 1000000) {
                throw d.validationError({ approval_limit: ['Enter an amount between 0 and 1,000,000.'] });
            }
            const state = d.load();
            const before = w.approvalLimit(state);
            state.settings.approval_limit = d.round2(limit);
            if (before !== state.settings.approval_limit) {
                d.audit(state, 'setting.approval_limit', `Approval limit RM${before.toFixed(2)} to RM${state.settings.approval_limit.toFixed(2)}`,
                    { before: { approval_limit: before }, after: { approval_limit: state.settings.approval_limit } });
            }
            d.save(state);
            return { message: 'Approval limit saved.', ...setupOverview(state) };
        },
    });

    // ---------- team tree and deactivation (same as AccessController::updateUser) ----------
    function teamIds(state, userId) {
        const found = [];
        let frontier = [userId];
        while (frontier.length) {
            const next = state.users.filter((user) => frontier.includes(user.reports_to) && user.id !== userId && !found.includes(user.id)).map((user) => user.id);
            found.push(...next);
            frontier = next;
        }
        return found;
    }

    /** null = everyone (whoever manages roles), else the user and everyone below them. */
    function visibleUserIds(state, user) {
        const client = d.toClient(state, user);
        return client.permissions.includes('roles.manage') ? null : [user.id, ...teamIds(state, user.id)];
    }

    function isOwner(state, user) {
        return d.toClient(state, user).permissions.includes('roles.manage');
    }

    function noOtherActiveManager(state, user) {
        return !state.users.some((other) => other.id !== user.id && other.active !== false && isOwner(state, other));
    }

    Object.assign(LocalApi, {
        async updateMember(id, fields) {
            await d.wait();
            d.requirePermission('roles.manage');
            const state = d.load();
            const me = w.signedIn(state);
            const user = w.userById(state, Number(id));
            if (!user) throw new ApiError('That person no longer exists.', 404);
            const has = (key) => Object.prototype.hasOwnProperty.call(fields, key);

            if (has('role_id')) {
                const role = state.roles.find((candidate) => candidate.id === Number(fields.role_id));
                if (!role) throw d.validationError({ role_id: ['The selected role is invalid.'] });
                if (isOwner(state, user) && !d.rolePermissions(role).includes('roles.manage') && noOtherActiveManager(state, user)) {
                    throw d.refuse(`${user.name} is the last person who can manage roles, so their role cannot change.`);
                }
            }
            if (has('station') && fields.station && !d.rules().stations[fields.station]) throw d.validationError({ station: ['The selected station is invalid.'] });
            if (has('reports_to') && fields.reports_to) {
                const boss = Number(fields.reports_to);
                if (!w.userById(state, boss)) throw d.validationError({ reports_to: ['The selected person is invalid.'] });
                if (boss === user.id) throw d.refuse(`${user.name} cannot report to themselves.`);
                if (teamIds(state, user.id).includes(boss)) throw d.refuse(`${user.name} cannot report to someone who reports to them.`);
            }
            if (has('active') && !fields.active) {
                if (user.id === me.id) throw d.refuse('You cannot deactivate yourself.');
                if (isOwner(state, user) && noOtherActiveManager(state, user)) throw d.refuse(`${user.name} is the last active person who can manage roles.`);
            }

            const facts = () => ({
                role: state.roles.find((role) => role.id === user.role_id)?.name ?? null,
                station: user.station ?? null,
                reports_to: w.userById(state, user.reports_to)?.name ?? null,
                active: user.active !== false,
            });
            const before = facts();
            if (has('role_id')) user.role_id = Number(fields.role_id);
            if (has('station')) user.station = fields.station || null;
            if (has('reports_to')) user.reports_to = Number(fields.reports_to) || null;
            if (has('active')) user.active = Boolean(fields.active);
            const after = facts();

            const messages = [];
            const subject = { subjectType: 'User', subjectId: user.id };
            const events = {
                role: ['user.role', `${user.name} is now ${after.role} (${d.stationLabel(user.station)}).`],
                station: ['user.station', `${user.name} moved to ${d.stationLabel(user.station)}.`],
                reports_to: ['user.reports_to', after.reports_to ? `${user.name} now reports to ${after.reports_to}.` : `${user.name} reports to nobody.`],
            };
            Object.entries(events).forEach(([key, [event, text]]) => {
                if (before[key] !== after[key]) {
                    d.audit(state, event, text, { ...subject, before: { [key]: before[key] }, after: { [key]: after[key] } });
                    if (!(key === 'station' && before.role !== after.role)) messages.push(text);
                }
            });
            if (before.active !== after.active) {
                if (after.active) {
                    d.audit(state, 'user.activated', `${user.name} turned back on`, { ...subject, before: { active: false }, after: { active: true } });
                    messages.push(`${user.name} can sign in again.`);
                } else {
                    d.audit(state, 'user.deactivated', `${user.name} deactivated`, { ...subject, before: { active: true }, after: { active: false } });
                    w.userDeactivated(state, user);
                    messages.push(`${user.name} is deactivated. Their open tasks went to the others who can act.`);
                }
            }
            d.save(state);
            return d.accessSnapshot(state, messages.length ? messages.join(' ') : 'Nothing changed.');
        },
    });

    // ---------- transaction log (same as LogController) ----------
    const LOG_GROUPS = {
        workflow: 'Requests', task: 'Tasks', stock: 'Stock', item: 'Items', asset: 'Assets', role: 'Roles',
        user: 'Team', workflow_setup: 'Workflow setup', setting: 'Settings', auth: 'Sign-ins',
    };
    const LOG_PER_PAGE = 25;

    function logRows(state, user, filters) {
        if (filters.group && !LOG_GROUPS[filters.group]) throw d.validationError({ group: ['The selected group is invalid.'] });
        const visible = visibleUserIds(state, user);
        const search = String(filters.search || '').trim().toLowerCase();
        return (state.auditLogs || [])
            .filter((log) => visible === null || visible.includes(log.user_id))
            .filter((log) => !filters.from || log.occurred_at >= `${filters.from}T00:00:00`)
            .filter((log) => !filters.to || log.occurred_at <= `${filters.to}T23:59:59.999Z`)
            .filter((log) => !filters.user_id || log.user_id === Number(filters.user_id))
            .filter((log) => !filters.group || log.group === filters.group)
            .filter((log) => !filters.station || log.station === filters.station)
            .filter((log) => !search || String(log.reference || '').toLowerCase().includes(search) || log.summary.toLowerCase().includes(search))
            .sort((a, b) => b.occurred_at.localeCompare(a.occurred_at) || b.id - a.id);
    }

    const safeCell = (value) => {
        const text = value === null || value === undefined ? '' : String(value);
        return /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;
    };
    const csvCell = (value) => `"${safeCell(value).replace(/"/g, '""')}"`;

    Object.assign(LocalApi, {
        async listLogs(filters = {}) {
            await d.wait();
            d.requirePermission('logs.view');
            const state = d.load();
            const user = w.signedIn(state);
            const visible = visibleUserIds(state, user);
            const page = d.paginate(logRows(state, user, filters), filters.page, LOG_PER_PAGE);
            return {
                items: page.items.map((log) => ({ ...log, group_label: LOG_GROUPS[log.group] || log.group })),
                meta: page.meta,
                filters: {
                    users: state.users.filter((row) => visible === null || visible.includes(row.id)).sort((a, b) => a.name.localeCompare(b.name)).map((row) => ({ id: row.id, name: row.name })),
                    groups: Object.entries(LOG_GROUPS).map(([code, text]) => ({ code, label: text })),
                    stations: Object.entries(d.rules().stations).map(([code, text]) => ({ code, label: text })),
                },
                scope: visible === null ? 'everyone' : 'team',
            };
        },

        exportLogsUrl: null,

        /** The demo has no server, so the CSV is built here (same columns as LogController::export). */
        async exportLogsCsv(filters = {}) {
            d.requirePermission('logs.view');
            const state = d.load();
            const rows = logRows(state, w.signedIn(state), filters);
            const lines = [['When', 'Who', 'Role', 'Event', 'Reference', 'Station', 'Summary', 'Before', 'After'].join(',')];
            rows.forEach((log) => lines.push([log.occurred_at, log.user_name, log.role_name, log.event, log.reference, log.station, log.summary,
                log.before ? JSON.stringify(log.before) : '', log.after ? JSON.stringify(log.after) : ''].map(csvCell).join(',')));
            return `${lines.join('\r\n')}\r\n`;
        },
    });

    // ---------- role dashboards (same as DashboardController) ----------
    const core = w.core;
    const stepLabelOf = (state, request, step) => {
        if (step === null) return 'Resubmit';
        const version = state.workflowVersions.find((row) => row.id === request.workflow_version_id) || w.publishedVersion(state, request.process);
        return version.steps.find((row) => row.code === step)?.label || step;
    };

    function dashboardCards(state, user) {
        const client = d.toClient(state, user);
        const can = (permission) => client.permissions.includes(permission);
        const cards = ['quick_links', 'tasks'];
        if (Object.values(processes()).some((config) => can(config.raise))) cards.push('my_requests');
        if (can('stock.request') || can('stock.verify')) cards.push('stock');
        if (state.users.some((other) => other.reports_to === user.id)) cards.push('team');
        if (can('asset.inspect')) cards.push('assets');
        if (can('logs.view')) cards.push('logs');
        if (can('roles.manage')) cards.push('owner');
        return cards;
    }

    const original = { dashboard: LocalApi.dashboard };

    Object.assign(LocalApi, {
        async dashboard(activityPage = 1) {
            const base = await original.dashboard(activityPage);
            const state = d.load();
            const user = w.signedIn(state);
            const cards = dashboardCards(state, user);
            const station = user.station || null;
            const result = { cards, tasks: base.tasks };
            if (cards.includes('my_requests')) result.my_requests = base.my_requests;

            if (cards.includes('stock') || cards.includes('owner')) {
                const here = (item) => !station || item.station === station;
                const weekAgo = new Date(Date.now() - 7 * d.day).toISOString();
                const recent = state.actions.filter((action) => action.created_at >= weekAgo)
                    .filter((action) => here(state.items.find((item) => item.id === action.inventory_id) || {}))
                    .sort((a, b) => b.created_at.localeCompare(a.created_at))
                    .map((action) => ({ ...action, inventory: d.present(state.items.find((item) => item.id === action.inventory_id)) }));
                const activity = d.paginate(recent, activityPage, 8);
                Object.assign(result, {
                    station,
                    totals: base.totals,
                    categories: base.categories,
                    low_stock: base.low_stock.filter(here),
                    expiring: base.expiring.filter(here),
                    forecast: base.forecast.filter((row) => here(state.items.find((item) => item.id === row.id) || {})),
                    activity: { items: activity.items, meta: activity.meta },
                });
            }

            if (cards.includes('team')) {
                const ids = teamIds(state, user.id);
                const theirs = state.requests.filter((request) => ids.includes(request.requested_by));
                const now = d.nowIso();
                const overdue = (state.tasks || []).filter((task) => ids.includes(task.user_id) && task.status === 'open' && task.due_at < now)
                    .sort((a, b) => a.due_at.localeCompare(b.due_at)).slice(0, 6)
                    .map((task) => {
                        const request = state.requests.find((row) => row.id === task.request_id);
                        return {
                            request_id: request.id, ref_no: request.ref_no, process_label: label(request.process),
                            step_label: stepLabelOf(state, request, task.step), user_name: w.userById(state, task.user_id).name,
                            due_at: task.due_at, overdue_days: Math.max(1, Math.ceil((Date.now() - new Date(task.due_at).getTime()) / 86400000)),
                        };
                    });
                result.team = {
                    people: ids.length,
                    counts: Object.fromEntries(['pending', 'returned', 'approved', 'rejected', 'cancelled'].map((status) => [status, theirs.filter((row) => row.status === status).length])),
                    requests: theirs.filter((row) => ['pending', 'returned'].includes(row.status)).sort((a, b) => b.id - a.id).slice(0, 5).map((row) => w.summary(state, row, user)),
                    overdue_tasks: overdue,
                };
            }

            if (cards.includes('assets')) {
                result.assets = {
                    waiting: state.assets.filter((asset) => asset.status === 'disposal_pending').sort((a, b) => a.name.localeCompare(b.name)).slice(0, 6)
                        .map((asset) => ({ id: asset.id, tag: asset.tag, name: asset.name, station: asset.station })),
                    recent: state.requests.flatMap((request) => request.actions.filter((action) => action.step === 'inspect' && action.decision === 'approved')
                        .map((action) => ({ request_id: request.id, ref_no: request.ref_no, summary: request.summary, user_name: action.user_name, remark: action.remark, created_at: action.created_at })))
                        .sort((a, b) => b.created_at.localeCompare(a.created_at)).slice(0, 5),
                };
            }

            if (cards.includes('logs')) {
                const visible = visibleUserIds(state, user);
                result.logs = (state.auditLogs || []).filter((log) => visible === null || visible.includes(log.user_id))
                    .sort((a, b) => b.occurred_at.localeCompare(a.occurred_at) || b.id - a.id).slice(0, 6)
                    .map((log) => ({ id: log.id, occurred_at: log.occurred_at, summary: log.summary, user_name: log.user_name, group_label: LOG_GROUPS[log.group] || log.group }));
            }

            if (cards.includes('owner')) {
                const monthStart = new Date(); monthStart.setDate(1); monthStart.setHours(0, 0, 0, 0);
                const open = (state.tasks || []).filter((task) => task.status === 'open');
                const byUser = {};
                open.forEach((task) => { (byUser[task.user_id] = byUser[task.user_id] || []).push(task); });
                result.owner = {
                    per_process: Object.entries(processes()).map(([code, config]) => ({
                        code, label: config.label, count: state.requests.filter((row) => row.process === code && row.created_at >= monthStart.toISOString()).length,
                    })),
                    no_receiver: state.requests.filter((row) => row.status === 'pending').map((row) => w.summary(state, row, user)).filter((row) => row.no_receiver),
                    slowest: Object.entries(byUser).map(([id, tasks]) => ({
                        user_name: w.userById(state, Number(id)).name,
                        open: tasks.length,
                        overdue: tasks.filter((task) => core.isOverdue(task, d.nowIso())).length,
                        oldest_days: Math.max(...tasks.map((task) => Math.floor((Date.now() - new Date(task.created_at).getTime()) / 86400000))),
                    })).sort((a, b) => b.oldest_days - a.oldest_days).slice(0, 5),
                    people: { active: state.users.filter((row) => row.active !== false).length, inactive: state.users.filter((row) => row.active === false).length },
                };
            }
            return result;
        },

        // ---------- Tasks inbox (same as TaskController) ----------
        async listTasks(filters = {}) {
            await d.wait();
            d.requireUser();
            const state = d.load();
            const user = w.signedIn(state);
            const tab = ['open', 'overdue', 'done'].includes(filters.tab) ? filters.tab : 'open';
            const now = d.nowIso();
            const mine = (state.tasks || []).filter((task) => task.user_id === user.id);
            const pick = {
                open: () => mine.filter((task) => task.status === 'open').sort((a, b) => a.due_at.localeCompare(b.due_at)),
                overdue: () => mine.filter((task) => task.status === 'open' && task.due_at < now).sort((a, b) => a.due_at.localeCompare(b.due_at)),
                done: () => mine.filter((task) => task.status !== 'open').sort((a, b) => String(b.acted_at || b.created_at).localeCompare(String(a.acted_at || a.created_at)) || b.id - a.id),
            };
            const page = d.paginate(pick[tab](), filters.page, 15);
            return {
                tab,
                items: page.items.map((task) => {
                    const request = state.requests.find((row) => row.id === task.request_id);
                    return {
                        id: task.id, status: task.status, step: task.step, step_label: stepLabelOf(state, request, task.step),
                        due_at: task.due_at, overdue: core.isOverdue(task, now),
                        age_days: Math.floor((Date.now() - new Date(task.created_at).getTime()) / 86400000),
                        acted_at: task.acted_at, closed_reason: task.closed_reason, created_at: task.created_at,
                        request: {
                            id: request.id, ref_no: request.ref_no, process_label: label(request.process), summary: request.summary,
                            status: request.status, requester: w.userById(state, request.requested_by).name, station: request.station,
                        },
                    };
                }),
                meta: page.meta,
                counts: { open: pick.open().length, overdue: pick.overdue().length, done: pick.done().length },
            };
        },
    });

    // ---------- sample story (database/seeders/data/story.php, replayed like SampleWorkflowSeeder) ----------
    /** [days ago, 'HH:MM'] or { minutes: N } -> a time in the past (local time). */
    function stepTime(at, now) {
        if (!Array.isArray(at)) return new Date(now - at.minutes * 60000);
        const [hour, minute] = at[1].split(':').map(Number);
        const when = new Date(now);
        when.setDate(when.getDate() - at[0]);
        when.setHours(hour, minute, 0, 0);
        return when;
    }

    /**
     * On a fresh demo (nothing saved yet), plays the sample story through the same LocalApi calls the screens use,
     * with the clock set back for each step, so tasks, due dates, dashboards and the log have history. The visitor
     * ends signed out, as before. Reset demo data plays it again.
     */
    async function playStory() {
        const story = (window.ALCEA_DEMO_DATA || {}).story;
        if (!story || window.ALCEA_DEMO_NO_STORY || localStorage.getItem(d.STORE_KEY)) return;
        const RealDate = Date;
        const realNow = RealDate.now();
        const steps = story.steps.map((step, index) => ({ ...step, index, time: stepTime(step.at, realNow).getTime() }))
            .sort((a, b) => a.time - b.time || a.index - b.index);
        const ids = {};
        const session = localStorage.getItem(d.SESSION_KEY);
        // The sample stock, usage history and expiry dates are made on the real clock first; only the story is back-dated.
        d.save(d.load());
        d.setFast(true);
        try {
            for (const step of steps) {
                // Every "now" inside the engine (created_at, due dates, log times) reads this step's time.
                const at = step.time;
                globalThis.Date = class extends RealDate {
                    constructor(...args) { if (args.length) super(...args); else super(at); }
                    static now() { return at; }
                };
                localStorage.setItem(d.SESSION_KEY, JSON.stringify({ email: step.as }));
                const state = d.load();
                const item = step.item && state.items.find((row) => row.name === step.item);
                const asset = step.asset && state.assets.find((row) => row.tag === step.asset);
                const id = ids[step.key];
                const calls = {
                    adjust: () => LocalApi.adjustStock(item.id, step.change, step.reason),
                    count: () => LocalApi.countStock(item.id, step.counted, step.reason),
                    damage: () => LocalApi.reportDamage(asset.id, step.reason),
                    dispose: () => LocalApi.raiseDisposal(asset.id, { method: step.method, reason: step.reason }),
                    act: () => LocalApi.actOnRequest(id, { decision: step.decision, remark: step.remark || '', fields: step.fields || {} }),
                    resubmit: () => LocalApi.resubmitRequest(id, { amount: step.amount, remark: step.remark || '' }),
                    cancel: () => LocalApi.cancelRequest(id, step.remark || ''),
                };
                const result = await calls[step.do]();
                ids[step.key] = result.request.id;
            }
        } catch (error) {
            console.warn('Sample story stopped early:', error);
        } finally {
            globalThis.Date = RealDate;
            d.setFast(false);
            if (session) localStorage.setItem(d.SESSION_KEY, session); else localStorage.removeItem(d.SESSION_KEY);
        }
        return ids;
    }

    // app.js waits for this before it starts the page.
    Alcea.demoReady = playStory();

    Alcea.demoAdmin = { setupOverview, setupDetail, teamIds, visibleUserIds, dashboardCards, playStory };
})(window.Alcea);
