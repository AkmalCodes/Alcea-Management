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

    /** Holds the step's permission and, for station steps, works at the request's station. */
    function qualifies(step, user, station) {
        return hasPermission(user, step.permission) && (!step.station || coversStation(user, station));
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

    return { hasPermission, isOwner, coversStation, qualifies, route, autoReason, nextPending, canAct };
});
