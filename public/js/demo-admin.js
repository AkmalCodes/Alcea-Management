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

    Alcea.demoAdmin = { setupOverview, setupDetail };
})(window.Alcea);
