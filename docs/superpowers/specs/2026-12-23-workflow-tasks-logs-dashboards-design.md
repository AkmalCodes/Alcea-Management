# Workflow tasks, workflow setup, transaction log, role dashboards, rename

Date: 23/12/2026. Status: approved by the owner of the project (design given in three parts, all approved).

## Goal

Make Alcea a management app whose core is **monitored transactions with proper workflow setup**:

1. Every workflow step creates **tasks** for its receivers automatically (who is next is never guessed by hand).
2. The Employer **sets up workflows** on a screen, with versions.
3. A **transaction log** records everything, and managers see the staff under them.
4. Each role gets a **dashboard tailored to it**.
5. Rename **Alcea Inventory -> Alcea Management** (app, README, portfolio, GitHub repo).

Rules that stay: the PHP engine and the browser demo engine must give the same results (shared scenario file);
the static demo (alcea.akmalcodes.quest) must show every feature; no employer or client code, names or data in
this public repo, only general patterns.

## Decisions (asked and answered)

| Question | Answer |
|---|---|
| Workflow setup | Editable screen, versioned; requests in flight keep their version |
| Who receives a task | Everyone eligible; the first to act completes it, the others' tasks close |
| Due time | "Due in N days" per step (default 2), overdue shown, no automatic action |
| Log content | Everything possible: workflow, tasks, stock, items, assets, roles/team, setup, logins |
| Log access | Employer sees all; others with `logs.view` see themselves and staff under them |
| Staff "under" a manager | `reports_to` field, set by the Employer in an organisation setup |
| Step receiver types | Permission (station-scoped when the step says so) or a named user with a fallback permission |
| Rename | App + GitHub repo |

## 1. Engine and tasks

### Data

- `workflow_versions`: `id, process, version, steps (json), status (draft|published|retired), note,
  created_by, published_by, published_at, timestamps`. One published version per process at a time.
- `workflow_requests.workflow_version_id`: the version a request was raised on (pinned).
- `workflow_tasks`: `id, workflow_request_id, step, user_id, status (open|done|closed), due_at, acted_at,
  closed_reason, timestamps`. Index on `(user_id, status)` and `(workflow_request_id, status)`.
- `config/workflows.json` stays as the **seed**: the first published version of each process. Labels,
  prefixes, `raise` permission, subject and permissions list stay in the config (not editable).

### Step fields (inside `steps` json)

| Field | Values |
|---|---|
| `code` | Unique in the process. Form steps keep fixed codes (below); new steps get `step_<n>` |
| `label` | Shown in the route |
| `receiver` | `{ "type": "permission", "permission": "stock.verify" }` or `{ "type": "user", "user_id": 5, "fallback": "stock.approve" }` |
| `station` | true: only receivers at the request's station (permission receivers) |
| `when` | `always` or `over_limit` |
| `self` | `skip`, `owner`, `never`, `allow` (unchanged meaning) |
| `due_days` | 1-30, default 2 |
| `outcomes` | subset of `approve`, `return`, `reject` (approve always included) |
| `form` | read-only marker for steps with a special form: `assess`, `inspect`, `complete` |

**Form steps** (asset damage `assess`, disposal `inspect` and `complete`) carry the extra fields the
effects read. In the editor they cannot be deleted or renamed in code, only moved (where allowed),
relabelled and given another receiver, due time or self rule. Older seed steps that use `permission` are
read as `receiver: {type: permission}`.

### Behaviour

- Raise / move on: work out the next step that applies (`when`, `self` rules as today), find every
  **active** user who can receive it, create one open task each with `due_at = now + due_days`, log
  `task.assigned` per receiver.
- Named-user receiver: that user if active and allowed by `self`; otherwise everyone with the fallback
  permission (station rule applies).
- One receiver acts: their task -> `done`, the other open tasks of the step -> `closed`
  (`closed_reason = "Done by <name>"`), next step's tasks created.
- Return: the step's open tasks close; the requester gets a task (`step = null`, label "Resubmit").
  Resubmit closes it and starts the route again from the first step.
- Reject / cancel: all open tasks close.
- **No receiver**: the request stays pending with zero open tasks; flagged "No receiver" for the Employer.
- Overdue = open and `due_at` in the past; computed on read, no scheduler (the demo cannot run one).
- Publishing a new version affects new requests only. In-flight requests keep their pinned version.
- Shared rules (PHP `Rules`, JS `workflow-core.js`) gain: `receiverMatches(step, user, requester, station)`,
  `receivers(step, users, requester, station)`, `isOverdue(task, now)`. Scenario file gets cases for each.

## 2. Setup screens and the transaction log

### Workflow setup (menu "Workflows", permission `workflow.manage`, Employer always)

- List: each process with live version, step count, open requests per version.
- Editor works on a draft: add / remove / reorder steps, edit fields, route preview line
  ("Raised -> Verify (Manager, bar) -> Approve (Employer, over RM100) -> Applied").
- Checks on publish: at least one step; each step has a receiver; a named user is active and has a
  fallback; a warning (not a block) when no current user can receive a step.
- Publish = new version; old versions viewable read-only and can be copied into a draft (rollback).
- The approval limit moves here from Team & roles.

### Organisation setup (Team & roles, permission `roles.manage`)

- "Reports to" picker per person; small tree view. No self, no loops.
- Deactivate a user: their open tasks close; named-user steps fall back to their fallback permission;
  a deactivated user cannot log in.

### Transaction log (menu "Logs", permission `logs.view`)

- `audit_logs`: `id, occurred_at, user_id, user_name, role_name, event, group, subject_type, subject_id,
  reference, station, summary, before (json), after (json), ip`. Append-only, no edit or delete.
- Scope: Employer (or anyone holding `roles.manage`) sees all; others see themselves and everyone below
  them in `reports_to`.
- Events: `workflow.*` (raised, approved, returned, resubmitted, rejected, cancelled, applied, auto),
  `task.*` (assigned, done, closed), `stock.moved`, `item.*`, `asset.*`, `role.*`, `user.*`
  (role, station, reports_to, deactivated, activated), `workflow_setup.*` (draft_saved, published,
  copied), `setting.approval_limit`, `auth.*` (login, login_failed, logout).
- Screen: filters (date range, user, group, station, reference search), pager, row click shows the
  before / after diff, CSV export of the filtered rows.

## 3. Role dashboards, menu, rename, testing

### Dashboard cards (by permission, so custom roles work)

| Card | Shown when |
|---|---|
| Quick links (only actions the user may do) | always |
| My tasks (age, overdue) | always (empty state when none) |
| My requests (open, current step) | user may raise anything |
| Station low stock / expiring / forecast reorder | `stock.request` or `stock.verify` |
| Team requests (staff under me, by status) | has staff under them |
| Team overdue tasks | has staff under them |
| Assets waiting for inspection, recent inspections | `asset.inspect` |
| Latest log entries in scope | `logs.view` |
| Totals strip, requests per process this month, no-receiver alerts, slowest to act, setup shortcuts | `roles.manage` |
| People (HR, later) | hidden until the HR module exists |

### Menu

Dashboard, Tasks (inbox: open / done / overdue), Inventory, Reorder, Requests, Assets, Logs, Workflows,
Team. Each shown only when allowed.

### Rename

"Alcea Management" in the title, header, pages, README; sample business stays "alcea coffee". Portfolio
card and job notes updated. GitHub repo `Alcea-Inventory` -> `Alcea-Management`, remote updated, the
custom domain is unchanged.

### Testing

- Scenario file: task creation, closing on another receiver's action, named user + fallback, no
  receiver, overdue, version pinning. PHP and JS must both pass.
- PHPUnit: setup validation, reports-to scope and loops, log scope, CSV export, dashboard cards per role,
  deactivation.
- Black-box round in Chrome on the local build, then on the live site.

### Build order (each pushed and checked live before the next)

1. Engine and tasks  2. Workflow setup screen  3. Organisation + transaction log
4. Dashboards + Tasks page  5. Rename
