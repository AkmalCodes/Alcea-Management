/*
 * Approval rules shared by the demo (browser) and the tests (node --test).
 * app/Workflow/Rules.php is the same logic in PHP; tests/scenarios/workflow.json
 * is run against both, so the static demo and the Laravel app always agree.
 *
 * A "user" here is { id, permissions: [...], station } (station null = every station).
 * A "process" is one entry of config/workflows.json -> processes.
 */
(function (root, factory) {
    const core = factory();
    if (typeof module === 'object' && module.exports) module.exports = core;
    else root.AlceaWorkflowCore = core;
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    function hasPermission(user, permission) {
        return Boolean(user && (user.permissions || []).includes(permission));
    }

    /** The owner: holds "roles.manage". Their own requests skip the "owner" steps. */
    function isOwner(user) {
        return hasPermission(user, 'roles.manage');
    }

    function coversStation(user, station) {
        return !user.station || user.station === station;
    }

    /**
     * Who a step is for. Seed steps only say `permission`; steps edited in workflow setup say
     * `receiver: { type: 'permission', permission }` or `receiver: { type: 'user', user_id, fallback }`.
     */
    function receiverOf(step) {
        if (step.receiver && step.receiver.type === 'user') {
            return { type: 'user', user_id: Number(step.receiver.user_id), fallback: step.receiver.fallback || null };
        }
        return { type: 'permission', permission: (step.receiver && step.receiver.permission) || step.permission };
    }

    function holdsAtStation(step, user, permission, station) {
        return hasPermission(user, permission) && (!step.station || coversStation(user, station));
    }

    /**
     * May hold this step at all: the permission (at the request's station for station steps), or
     * for a named-user step, that user or anyone holding the fallback permission.
     */
    function qualifies(step, user, station) {
        const receiver = receiverOf(step);
        if (receiver.type === 'user') {
            return user.id === receiver.user_id || Boolean(receiver.fallback && holdsAtStation(step, user, receiver.fallback, station));
        }
        return holdsAtStation(step, user, receiver.permission, station);
    }

    /** The steps this request goes through: "over_limit" steps only when the value is above the limit. */
    function route(process, value, limit) {
        return process.steps.filter((step) => step.when !== 'over_limit' || Number(value) > Number(limit));
    }

    /** Why a step is done without anyone acting, or null when someone has to act on it. */
    function autoReason(step, requester, station) {
        if (step.self === 'skip' && qualifies(step, requester, station)) return "Requester's own authority";
        if (step.self === 'owner' && isOwner(requester)) return "Owner's own request";
        return null;
    }

    /**
     * From step `fromIndex` on, the steps done automatically and the first step someone must act on.
     * pending is -1 when every remaining step is done (the change can be applied).
     */
    function nextPending(steps, fromIndex, requester, station) {
        const auto = [];
        for (let index = fromIndex; index < steps.length; index++) {
            const reason = autoReason(steps[index], requester, station);
            if (!reason) return { pending: index, auto };
            auto.push({ index, code: steps[index].code, reason });
        }
        return { pending: -1, auto };
    }

    /** Whether `user` may act on `step` of a request raised by `requester`. */
    function canAct(step, user, requester, station) {
        if (!step || !qualifies(step, user, station)) return false;
        if (requester && user.id === requester.id) return step.self === 'allow' || step.self === 'skip';
        return true;
    }

    /**
     * The users who get a task for `step`, from the active users only.
     * Named user: just them when they may act; otherwise (inactive, or the requester on a "never" step)
     * everyone holding the fallback permission. Permission step: everyone who may act. Sorted by id.
     */
    function receivers(step, activeUsers, requester, station) {
        if (!step) return [];
        const receiver = receiverOf(step);
        if (receiver.type === 'user') {
            const named = activeUsers.find((user) => user.id === receiver.user_id);
            if (named && canAct(step, named, requester, station)) return [named];
            if (!receiver.fallback) return [];
            const fallbackStep = { ...step, receiver: { type: 'permission', permission: receiver.fallback } };
            return receivers(fallbackStep, activeUsers, requester, station);
        }
        return activeUsers.filter((user) => canAct(step, user, requester, station)).sort((a, b) => a.id - b.id);
    }

    /** ISO time `days` whole days after `fromIso` (same format as PHP: 2026-12-25T08:00:00.000Z). */
    function dueAt(fromIso, days) {
        return new Date(new Date(fromIso).getTime() + Number(days) * 86400000).toISOString();
    }

    /** An open task whose due time has passed. Worked out when read: there is no background job. */
    function isOverdue(task, nowIso) {
        return task.status === 'open' && Boolean(task.due_at) && new Date(task.due_at).getTime() < new Date(nowIso).getTime();
    }

    return { hasPermission, isOwner, coversStation, receiverOf, qualifies, route, autoReason, nextPending, canAct, receivers, dueAt, isOverdue };
});
