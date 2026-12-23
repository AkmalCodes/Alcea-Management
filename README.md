# Alcea Management

Alcea is a management app for a small café: every change goes through an approval workflow with automatic receivers and due dates, every action lands in a transaction log, and each role gets a dashboard made for it. Stock, assets and an ARIMA demand forecast sit on top. The sample business is "alcea coffee".

**Live demo: [alcea.akmalcodes.quest](https://alcea.akmalcodes.quest)**. Pick a person on the home page ("try as") or log in with any sample account below, password `password`. The demo runs fully in your browser, so whatever you change is saved on your device only, and "Reset demo data" puts the sample data back.

![Dashboard](docs/screenshots/dashboard.png)

## Features

- **Roles and permissions**: Employer, Manager, Employee and Inspector, each with its own permissions. The Employer adds roles, picks their permissions and assigns people to a role, a station (bar, kitchen, store) and the person they report to on the Team page. People can be deactivated: they are signed out and their open tasks go to the others.
- **Workflow tasks**: when a request reaches a step, everyone who may act on it gets a task with a due date (2 days by default). The first to act wins and the other tasks close with the reason ("Done by Daniel Lee"). Returns give the requester a task. Overdue tasks and steps nobody can receive are flagged. The Tasks page lists open, overdue and finished tasks.
- **Workflow setup**: the Employer edits each process's steps as a draft (receiver by permission or a named person with a fallback, station, "only over the approval limit", what happens when the requester could act, due days, allowed outcomes) and publishes it as a new version. Requests keep the version they started on; old versions can be copied back (rollback).
- **Transaction log**: every request decision, task, stock move, item and asset change, setup change and sign-in, with before / after values. The owner sees everything; managers see themselves and the people below them. Filters and CSV download.
- **Role dashboards**: cards chosen by permission. A barista gets quick links and their station's stock, a manager also gets their team's requests and overdue tasks, the inspector gets the assets waiting for inspection, and the owner gets totals, requests per process, steps with no receiver and who is slowest to act.
- **Every change is a request**: stock in, stock out, stock counts and item add / edit / delete go through an approval route. The requester raises it, the station manager verifies it, and the Employer approves anything worth more than the approval limit (RM100 by default, changeable). A step the requester already qualifies for is done automatically, so the owner's own small changes apply at once.
- **Request numbers and history**: each request gets a number like `SIN/0001/26` (one counter per type and year), a route showing each step, and a history of who approved, returned or rejected it and why. Returned requests can be fixed and resubmitted; open ones can be cancelled. Every request prints as a signed form.
- **Assets and disposal**: equipment with a tag, cost and station. Damage is reported by anyone and assessed by the station manager (repair or write off). Disposal is inspected by an inspector (never the requester), approved by the Employer, then recorded by the station with the method (sold, donated, scrapped, traded in), the details (sale price and receipt, recipient) and a proof photo.
- **Demand forecast with ARIMA models**: monthly usage per item is forecast three months ahead with ARIMA(1,1,1), the model from my final-year project. The item page charts 12 months of usage next to the forecast; the dashboard lists items whose stock lasts less than a week at the forecast rate.
- **Inventory list and item pages**: search, filters by category, reorder list and expiry, paging, photos, and a stock history with the request number of every change.
- **Fast page changes**: links swap only the page body; the header and menu stay, the next page is fetched when the pointer rests on its link, and Back / Forward work as usual. Anything unusual falls back to a normal page load.
- **Menu**: Dashboard, Tasks (red badge with your open tasks), Inventory (its Reorder list filter replaces a separate page), Requests (badge for requests returned to you), Assets, and a Manage drop-down with the transaction log, workflow setup and team.
- **Light and dark mode**: a sun / moon switch in the header, remembered per browser; the first visit follows the device setting.
- **Works on phones**: the menu slides open from an animated button, and tables turn into cards on small screens.

**Sample history**: a fresh install (`php artisan migrate --seed`) and a fresh demo both replay the same 16 sample requests from the last 20 days (`database/seeders/data/story.php`): approved, returned and fixed, rejected, cancelled, overdue, waiting for the owner and waiting for the inspector, so every task list, dashboard and the log have something to show. Both test suites check that the two end in the same state.

| Account | Role | Station | Can |
|---|---|---|---|
| `owner@alcea.test` | Employer | all | everything, final approval, Team, Workflows, Logs |
| `manager@alcea.test` | Manager | bar | raise and verify bar requests, assess damage, record disposals, read the team's log |
| `kitchen@alcea.test` | Manager | kitchen | the same for the kitchen |
| `barista@alcea.test` | Employee | bar | raise stock requests, report damage |
| `chef@alcea.test` | Employee | kitchen | the same for the kitchen |
| `inspector@alcea.test` | Inspector (custom role) | all | inspect assets before disposal |

| Inventory | Item detail | Phone |
|---|---|---|
| ![Inventory](docs/screenshots/inventory.png) | ![Item](docs/screenshots/item.png) | ![Phone](docs/screenshots/mobile.png) |

## Built with

- **Laravel 13** (PHP 8.3+), Eloquent, form requests, gates, soft deletes, and `laravel/ui` for authentication
- **Blade** pages with plain JavaScript (no build step) and **Bootstrap 5**
- **SQLite** by default (MySQL works too)
- **Python** with **pmdarima** for the ARIMA forecast
- **Tests**: PHPUnit (feature and unit), Node's test runner for the browser rules, pytest for the forecast
- **GitHub Actions**: runs all tests on every push, then builds the demo with a fresh forecast and publishes it to GitHub Pages

## How it is put together

```
config/workflows.json                          stations, permissions, roles and the approval route of every process
app/Workflow/Rules.php                         who may act on a step, which steps are skipped, who receives tasks, setup checks (pure rules)
public/js/core/workflow-core.js                the same rules in JavaScript, for the browser demo
tests/scenarios/workflow.json                  shared cases both versions of the rules must pass
app/Workflow/WorkflowService.php               raise, approve, return, reject, cancel, resubmit; tasks; reference numbers
app/Workflow/Definitions.php                   steps come from the published workflow version (config seeds version 1)
app/Support/Audit.php                          writes the transaction log (append-only)
app/Workflow/Effects.php                       what each process changes once it is approved
app/Http/Controllers/*Controller.php           inventory, requests, tasks, assets, dashboard
app/Http/Controllers/Admin/*.php               team & roles, workflow setup, transaction log
app/Forecasting/Forecaster.php                 monthly usage in, stored forecasts out (php artisan forecast:run)
forecasting/forecast.py                        ARIMA(1,1,1) per item, JSON in / JSON out
app/Console/Commands/BuildDemo.php             php artisan demo:build (static demo)
public/js/api.js                               one data layer: HttpApi (Laravel) ...
public/js/demo-store.js, demo-workflow.js,
  demo-admin.js                                ... or LocalApi (browser storage, for the demo)
public/js/{dashboard,inventory,item,requests,tasks,assets,admin,workflows,logs}.js   one script per screen
database/seeders/data/*.php                    sample team, stock, 18 months of usage and assets
```

The screens never call the server directly. They call `Alcea.api`, which is either `HttpApi` (normal app) or `LocalApi` (static demo). Both return the same JSON, and the approval rules are written once per language and checked against the same scenarios. That is how one set of pages serves both the real Laravel app and the server-free demo.

## Run it locally

You need PHP 8.3 or newer with the `pdo_sqlite` extension, and [Composer](https://getcomposer.org). Python 3.12+ is only needed for the forecast.

```bash
git clone https://github.com/AkmalCodes/Alcea-Management.git
cd Alcea-Management
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # Windows: type nul > database\database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000 and log in with one of the accounts above (password `password`).

For the forecast, install the Python packages and run it (again whenever you want fresh numbers):

```bash
pip install -r forecasting/requirements.txt
php artisan forecast:run              # set ALCEA_PYTHON in .env if your Python is not "python3"
```

To use MySQL instead, set `DB_CONNECTION=mysql` and the `DB_*` values in `.env` before you migrate.

## Tests

```bash
vendor/bin/phpunit                               # PHP: features, roles, requests, assets, forecast
node --test tests/js/workflow-core.test.js       # the browser copy of the approval rules
python -m pytest forecasting                     # the ARIMA script
```

## The static demo

```bash
php artisan demo:build                                  # writes build/demo
php artisan demo:build --forecast                       # plus the ARIMA forecast of the sample usage
php artisan demo:build --cname=alcea.akmalcodes.quest   # plus a CNAME file for GitHub Pages
```

This renders the same Blade pages in demo mode, copies the CSS, JavaScript and images, and writes the sample data (and forecast) as `js/demo-data.js`. Any static host can serve the result. The GitHub Actions workflow does this on every push to `main`.

## Roadmap

- HR: leave, staff claims with limits set per business (for example a yearly medical claim limit), payroll
- Sales tracking, with stock deducted automatically when an item is sold
- Wastage reports

## Development log

Notes from when the project was first built are in [journal.md](journal.md).
