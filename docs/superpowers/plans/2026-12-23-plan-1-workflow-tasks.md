# Plan 1 — Workflow tasks (engine)

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.
> Worked inline, one task at a time (owner's preference: no subagents).

**Goal:** every workflow step creates tasks for all its eligible receivers; the first to act completes it and
the other tasks close; tasks carry a due date; requests are pinned to a workflow version.

**Architecture:** new tables `workflow_versions`, `workflow_tasks`, `users.active`,
`workflow_requests.workflow_version_id`. Shared rules (PHP `App\Workflow\Rules`, JS `workflow-core.js`) gain
receiver resolution and overdue checks, both run against `tests/scenarios/workflow.json`. `WorkflowService`
and the demo engine (`public/js/demo-workflow.js`) create and close tasks the same way. Who may act =
holds an open task on the current step.

**Tech stack:** Laravel 13, PHP 8.5, SQLite, vanilla JS, node --test, PHPUnit.

Spec: `docs/superpowers/specs/2026-12-23-workflow-tasks-logs-dashboards-design.md` §1.

## Global constraints

- PHP engine and JS demo engine give the same results; the scenario file is the referee.
- The static demo must show the feature (localStorage state, key bumped to `alcea-demo-v4`).
- No employer or client code, names or data in this public repo.
- Comment non-obvious code; keep existing UI style (Bootstrap 5.3, `alcea.css`).
- Seed steps in `config/workflows.json` keep `permission`; readers treat it as `receiver: {type: permission}`.

## Files

| File | Change |
|---|---|
| `public/js/core/workflow-core.js`, `app/Workflow/Rules.php` | `receiverOf`, `qualifies` (both receiver types), `receivers`, `dueAt`, `isOverdue` |
| `tests/scenarios/workflow.json` | `receivers` per case; named-user, fallback, no-receiver cases; `overdue` cases |
| `tests/js/workflow-core.test.js`, `tests/Unit/WorkflowScenariosTest.php` | check receivers and overdue |
| `database/migrations/2026_12_23_000003_create_workflow_versions_and_tasks.php` | new tables and columns |
| `app/Models/WorkflowVersion.php`, `app/Models/WorkflowTask.php` | new |
| `app/Workflow/Definitions.php` | published version per process (seeds v1 from config when missing) |
| `app/Models/WorkflowRequest.php` | `version()`, `tasks()`, `steps()` from the pinned version |
| `app/Workflow/WorkflowService.php` | pin version, create / close tasks, act only with an open task |
| `app/Workflow/RequestPresenter.php`, `app/Http/Controllers/RequestController.php`, `DashboardController.php` | tasks in JSON, "waiting for me" from tasks, due / overdue |
| `tests/Feature/WorkflowTasksTest.php` | new |
| `public/js/demo-store.js`, `public/js/demo-workflow.js` | same engine in the demo |
| `public/js/requests.js`, `public/js/dashboard.js`, `resources/views/requests/show.blade.php` | task holders, due, overdue badges |

## Task 1: Shared rules — receivers and overdue (TDD)

**Interfaces (identical names in JS and PHP):**
- `receiverOf(step)` -> `{type: 'permission', permission}` or `{type: 'user', user_id, fallback}`
- `qualifies(step, user, station)` -> bool. Permission type: holds the permission and covers the station when
  `step.station`. User type: is the named user, or holds `fallback` (station rule applies).
- `receivers(step, activeUsers, requester, station)` -> users. User type: `[named]` when the named user is in
  `activeUsers` and `canAct`; otherwise the fallback pool. Pool = active users with `canAct`. Sorted by id.
- `dueAt(fromIso, days)` -> ISO string `days * 86400` s later; `isOverdue(task, nowIso)` -> open and past due.

- [ ] Add to the scenario file: `"receivers": [...]` (user names) on every case that has a pending first step;
  cases "Named user receives the approve step", "Named user inactive: fallback permission receives it",
  "No one can receive: empty receivers"; `"overdue": [{ "status", "due_at", "now", "expected" }]`.
  Cases may carry `"steps"` to override the process steps and `"inactive": [names]`.
- [ ] Extend both runners to check `receivers` and `overdue`; run, see them fail.
- [ ] Implement in JS and PHP; run `node --test tests/js` and `phpunit --filter WorkflowScenarios`, both pass.
- [ ] Commit "Shared rules: task receivers and due dates".

## Task 2: Data — versions, tasks, active users

- [ ] Migration: `workflow_versions(id, process, version, steps json, status, note, created_by, published_by,
  published_at, timestamps, unique(process, version))`; `workflow_tasks(id, workflow_request_id, step nullable,
  user_id, status, due_at, acted_at, closed_reason, timestamps, index(user_id,status), index(workflow_request_id,status))`;
  `workflow_requests.workflow_version_id` nullable FK; `users.active` boolean default true.
- [ ] Models with casts and relations; `Definitions::published(string $process): WorkflowVersion` creates v1 from
  `config('workflows.processes.<p>.steps')` when no published version exists; `Definitions::process($p)` merges
  config meta (label, prefix, raise, subject) with the version's steps.
- [ ] `WorkflowRequest::steps()` reads `version->steps` (falls back to `Definitions::published` for old rows).
- [ ] Commit "Workflow versions and tasks tables".

## Task 3: Engine creates and closes tasks (TDD)

- [ ] `tests/Feature/WorkflowTasksTest.php`: raise gives one open task per receiver with `due_at`; manager acts ->
  their task done, others closed "Done by <name>", next step's tasks open; a user without an open task gets 403;
  return closes step tasks and opens a requester "resubmit" task; resubmit closes it; reject and cancel close all;
  no receiver leaves zero tasks and status pending; request keeps its version after a new version is published.
- [ ] Implement in `WorkflowService` (`assignTasks`, `closeTasks`), `canAct` = open task on current step
  (`step = null` task = resubmit). Run all PHP tests; fix fallout in existing tests only where the rule changed.
- [ ] Commit "Engine: tasks for every receiver, first to act wins".

## Task 4: Requests, dashboard and API shape

- [ ] Request JSON: `tasks: [{user_name, status, due_at, overdue, acted_at, closed_reason}]`, `my_task`
  (`{due_at, overdue}` or null), `no_receiver` (pending with no open task); "waiting for" = open task holders.
- [ ] "Waiting for me" list and counts from open tasks; dashboard tasks list with `age_days` and `overdue`.
- [ ] Commit "Requests and dashboard read tasks".

## Task 5: Demo twin

- [ ] `demo-store.js`: key `alcea-demo-v4`; state `tasks`, `nextTaskId`, `workflowVersions` (v1 per process from
  rules), users `active: true`; seed requests in the demo get tasks.
- [ ] `demo-workflow.js`: same `assignTasks` / `closeTasks` / open-task `canAct`; same JSON fields as Task 4.
- [ ] `php artisan demo:build`; JS syntax check.
- [ ] Commit "Demo: workflow tasks".

## Task 6: Screens

- [ ] Request page: "Tasks" list under Route (holder, status chip open / done / closed, due, overdue red,
  closed reason); "No receiver" warning chip for the Employer.
- [ ] Requests list and dashboard: overdue badge, task age ("2 days").
- [ ] Commit "Screens: task holders, due and overdue".

## Task 7: Verify and ship

- [ ] PHPUnit, node tests, pytest all pass; demo build with forecast.
- [ ] Black-box in Chrome on the local build: raise as barista -> manager and owner tasks; act -> others closed;
  return / resubmit; overdue display (adjust a task's due date in localStorage to the past).
- [ ] Push, watch CI, check live. Report.
