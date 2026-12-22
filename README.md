# Alcea - Inventory

Alcea helps chefs, baristas and kitchen managers keep track of their stock: what is on the shelves, what needs reordering, what expires this week, and who moved what.

**Live demo: [alcea.akmalcodes.quest](https://alcea.akmalcodes.quest)**. Log in with `demo@alcea.test` / `password`. The demo runs fully in your browser, so whatever you change is saved on your device only, and "Reset demo data" puts the sample stock back.

![Dashboard](docs/screenshots/dashboard.png)

## Features

- **Dashboard**: item count, a reorder list, items expiring within 7 days, stock by category, and the last week of stock movements.
- **Inventory list**: search by item, supplier or storage location. Filter by dry, wet or frozen, or by low stock and expiring. Results are paged.
- **Quick stock in / out**: the `+` and `−` buttons log a delivery, usage or wastage with a reason. Stock can never go below zero.
- **Add and edit items**: with an optional photo, a reorder level, a storage location, an expiry date and supplier details.
- **Stock history per item**: every change records who made it, how much changed, and why. Deleted items keep their history.
- **Accounts**: register and log in through pop-ups on the home page. Every inventory screen and endpoint needs a login.
- **Works on phones**: the table turns into cards on small screens.

| Inventory | Item detail | Phone |
|---|---|---|
| ![Inventory](docs/screenshots/inventory.png) | ![Item](docs/screenshots/item.png) | ![Phone](docs/screenshots/mobile.png) |

## Built with

- **Laravel 13** (PHP 8.3+), Eloquent, form requests, soft deletes, and `laravel/ui` for authentication
- **Blade** pages with plain JavaScript (no build step) and **Bootstrap 5**
- **SQLite** by default (MySQL works too)
- **PHPUnit** feature tests (30 tests)
- **GitHub Actions**: runs the tests on every push, then builds and publishes the demo to GitHub Pages

## How it is put together

```
app/Http/Controllers/InventoryController.php   list (JSON), add, edit, stock in/out, delete
app/Http/Controllers/DashboardController.php   dashboard numbers and recent activity
app/Http/Requests/InventoryRequest.php         validation shared by add and edit
app/Models/Inventory.php                       low stock / expiring rules, image URL
app/Console/Commands/BuildDemo.php             php artisan demo:build (static demo)
public/js/api.js                               one data layer: HttpApi (Laravel) ...
public/js/demo-store.js                        ... or LocalApi (browser storage, for the demo)
public/js/app.js                               pop-ups, toast, forms shared by every page
public/js/{dashboard,inventory,item}.js        one script per screen
database/seeders/data/*.php                    sample stock, used by the seeder and the demo
```

The screens never call the server directly. They call `Alcea.api`, which is either `HttpApi` (normal app) or `LocalApi` (static demo). Both return the same JSON. That is how one set of pages serves both the real Laravel app and the server-free demo.

## Run it locally

You need PHP 8.3 or newer with the `pdo_sqlite` extension, and [Composer](https://getcomposer.org).

```bash
git clone https://github.com/AkmalCodes/Alcea-Inventory.git
cd Alcea-Inventory
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # Windows: type nul > database\database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000 and log in with `demo@alcea.test` / `password`.

To use MySQL instead, set `DB_CONNECTION=mysql` and the `DB_*` values in `.env` before you migrate.

## Tests

```bash
vendor/bin/phpunit
```

The tests cover login and register, guest access, add / edit / delete with validation, photo upload and replacement, stock in / out (including "not below zero"), search and filters, paging, the dashboard figures, the seeder, and the demo build.

## The static demo

```bash
php artisan demo:build                                  # writes build/demo
php artisan demo:build --cname=alcea.akmalcodes.quest   # plus a CNAME file for GitHub Pages
```

This renders the same Blade pages in demo mode, copies the CSS, JavaScript and images, and writes the sample data as `js/demo-data.js`. Any static host can serve the result. The GitHub Actions workflow does this on every push to `main`.

## Roadmap

- Sales tracking, with stock deducted automatically when an item is sold
- Wastage reports
- Roles: managers edit items, staff only move stock (the `roles` table is already there)

## Development log

Notes from when the project was first built are in [journal.md](journal.md).
