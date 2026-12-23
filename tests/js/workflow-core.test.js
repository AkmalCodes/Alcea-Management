// Runs the shared approval scenarios against the demo's JavaScript rules: node --test tests/js
const test = require('node:test');
const assert = require('node:assert/strict');
const core = require('../../public/js/core/workflow-core.js');
const config = require('../../config/workflows.json');
const scenarios = require('../scenarios/workflow.json');

function userFor(name) {
    const base = scenarios.users[name];
    const role = config.roles[base.role];
    const permissions = role.permissions === '*' ? Object.keys(config.permissions) : role.permissions;
    return { id: base.id, station: base.station, permissions };
}

function nameOf(user) {
    return Object.keys(scenarios.users).find((name) => scenarios.users[name].id === user.id);
}

for (const scenario of scenarios.cases) {
    test(scenario.name, () => {
        // A case may bring its own steps (e.g. a named-user receiver) instead of the process's seed steps.
        const process = { ...config.processes[scenario.process], ...(scenario.steps ? { steps: scenario.steps } : {}) };
        const requester = userFor(scenario.requester);
        const steps = core.route(process, scenario.value, scenarios.limit);
        assert.deepEqual(steps.map((step) => step.code), scenario.route, 'route');

        const first = core.nextPending(steps, 0, requester, scenario.station);
        assert.deepEqual(first.auto.map((step) => step.code), scenario.auto, 'automatic steps');

        // Walk the chain: who must act after raising, then after each approval.
        const chain = [];
        let result = first;
        while (true) {
            chain.push(result.pending === -1 ? null : steps[result.pending].code);
            if (result.pending === -1) break;
            result = core.nextPending(steps, result.pending + 1, requester, scenario.station);
        }
        assert.deepEqual(chain, scenario.chain, 'chain');

        const pendingStep = first.pending === -1 ? null : steps[first.pending];
        for (const [name, expected] of Object.entries(scenario.canAct || {})) {
            assert.equal(core.canAct(pendingStep, userFor(name), requester, scenario.station), expected, `canAct ${name}`);
        }

        if (scenario.receivers) {
            const inactive = scenario.inactive || [];
            const active = Object.keys(scenarios.users).filter((name) => !inactive.includes(name)).map(userFor);
            const got = core.receivers(pendingStep, active, requester, scenario.station).map(nameOf);
            assert.deepEqual(got, scenario.receivers, 'receivers');
        }
    });
}

for (const due of scenarios.due) {
    test(`dueAt ${due.from} + ${due.days} days`, () => {
        assert.equal(core.dueAt(due.from, due.days), due.expected);
    });
}

for (const item of scenarios.overdue) {
    test(`overdue: ${item.name}`, () => {
        assert.equal(core.isOverdue({ status: item.status, due_at: item.due_at }, item.now), item.expected);
    });
}

for (const item of scenarios.setup) {
    test(`setup: ${item.name}`, () => {
        const inactive = item.inactive || [];
        const users = Object.keys(scenarios.users).map((name) => ({ ...userFor(name), active: !inactive.includes(name) }));
        const result = core.validateSetup(item.steps, {
            required: item.required, permissions: Object.keys(config.permissions), users, stations: config.stations,
        });
        assert.deepEqual(result.errors, item.errors, 'errors');
        assert.deepEqual(result.warnings, item.warnings, 'warnings');
    });
}
