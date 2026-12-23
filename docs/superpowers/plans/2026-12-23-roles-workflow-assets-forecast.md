# Roles, workflow, assets and forecasting — implementation plan

> Executed inline in one session, one task at a time, each task tested and committed before the next
> (owner's preference: no subagents). Spec: `docs/superpowers/specs/2026-12-23-roles-workflow-assets-forecast-design.md`.

**Goal:** multi-role café system with approvals, asset disposal and ARIMA forecasting, in the Laravel app and the static demo.

**Architecture:** one shared rule file (`config/workflows.json`) read by two small engines: PHP (`app/Workflow`) for the
app and plain JavaScript (`public/js/core/workflow-core.js`) for the demo. One shared scenario file
(`tests/scenarios/workflow.json`) is run by PHPUnit and by `node --test`, so both engines are proven to behave the same.

**Tech stack:** Laravel 13, PHP 8.3+, SQLite / MySQL, vanilla JS, Bootstrap 5, Python 3 + pmdarima.

## Global constraints

- Keep the original look: alcea green `rgb(7, 92, 62)`, "alcea coffee ©", sheets over a blurred page.
- No employer or client code, names or data in this public repo; only general patterns.
- Every screen must work in both modes (HttpApi and LocalApi) with the same JSON shapes.
- PHP ≥ 8.3, no new Composer packages. Python only for the forecast script.

## File map

| Area | Files |
|---|---|
| Rules | `config/workflows.json`, `config/alcea.php` (stations, default limit) |
| Roles | `app/Models/Role.php`, `app/Models/User.php`, `app/Support/Permissions.php`, `app/Http/Controllers/Admin/RoleController.php`, `Admin/UserController.php`, `Admin/SettingsController.php`, `resources/views/admin/*.blade.php`, `public/js/admin.js` |
| Workflow | `app/Workflow/WorkflowEngine.php`, `app/Workflow/ReferenceNumber.php`, `app/Workflow/Processes/*.php`, `app/Models/WorkflowRequest.php`, `WorkflowAction.php`, `Setting.php`, `app/Http/Controllers/RequestController.php`, `resources/views/requests/*.blade.php`, `public/js/requests.js` |
| Demo engine | `public/js/core/workflow-core.js`, `public/js/demo-store.js` |
| Assets | `app/Models/Asset.php`, `app/Http/Controllers/AssetController.php`, `resources/views/assets/*.blade.php`, `public/js/assets.js`, print CSS |
| Forecast | `forecasting/forecast.py`, `forecasting/requirements.txt`, `forecasting/test_forecast.py`, `app/Console/Commands/RunForecast.php`, `app/Models/Forecast.php`, `database/seeders/data/history.php` |
| Tests | `tests/Feature/RolesTest.php`, `WorkflowTest.php`, `AssetTest.php`, `ForecastTest.php`, `tests/scenarios/workflow.json`, `tests/js/workflow.test.mjs` |

## Tasks

1. **Merge `forecast` into `main`.** `git merge origin/forecast`, resolve every conflict in favour of the rebuilt code,
   keep the FYP commits in history. Test: phpunit still 30/30.
2. **Roles, permissions, stations, admin screens.** Migration: roles get `description`, `permissions` (json),
   `is_system`; users get `station`. Seed 4 roles + 7 demo users. `User::can()` via `Permissions`. Admin pages: roles
   (create / edit / delete custom), users (role + station), approval limit. Guards: Employer role fixed, last Employer
   cannot be moved, non-admins get 403. Demo: same in LocalApi + one-click "try as" logins. Tests: RolesTest.
3. **Workflow engine + stock processes.** Tables `workflow_requests`, `workflow_actions`, `reference_counters`,
   `settings`; inventory gets `station`, `unit_cost`. Engine: resolve route, who may act, approve / reject / return /
   cancel, apply at the end. Old direct endpoints (store / update / adjust / destroy) now raise requests. Screens:
   My tasks, My requests, request detail with timeline. Shared scenarios + node test. Tests: WorkflowTest.
4. **Assets and disposal.** `assets` table, register / damage / disposal processes, asset list + detail, printable
   disposal form. Tests: AssetTest + scenarios.
5. **Forecasting.** Port the FYP script, 18 months of demo history, `forecast:run`, `forecasts` table, dashboard card,
   GitHub Actions step. Tests: ForecastTest (fake script output), `test_forecast.py`.
6. **Demo, README, portfolio.** Rebuild demo, click through every role in Chrome, screenshots, README sections,
   portfolio card text.
