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

for (const scenario of scenarios.cases) {
    test(scenario.name, () => {
        const process = config.processes[scenario.process];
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
    });
}
