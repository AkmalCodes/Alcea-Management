# Roles, approval workflow, asset disposal and demand forecasting — design

Date: 23/12/2026. Approved by the owner in chat the same day ("okay this is good for now, proceed with implementation").

## Goal

Turn Alcea from a single-user stock list into a small multi-role café system:

1. **Roles and permissions** – Employee, Manager, Employer to start; the Employer can add roles, tick their
   permissions and assign users (and their station).
2. **Approval workflow** – every stock and item change is a request that moves through steps
   (raise → verify → approve). Stock only changes at the final approval.
3. **Assets and disposal** – asset register, damage report, disposal with inspection, approval and completion.
4. **Demand forecasting** – the final-year-project ARIMA(1,1,1) model, run as a script instead of a Colab + ngrok API.
5. One repo: the 2025 `forecast` branch is merged into `main`.

The browser-only demo (GitHub Pages) must keep working for all of it.

## 1. Roles and permissions

- Permission list is fixed in `config/workflows.json` (`permissions`). A role is a name plus a list of permissions.
- System roles: **Employer** (all permissions, cannot be deleted, the last Employer user cannot be moved to another
  role), **Manager**, **Employee**. Seeded example of a custom role: **Inspector** (`asset.inspect`).
- Users have one role and an optional **station** (`bar`, `kitchen`, `store`). No station = all stations.
- New registrations get the Employee role and no station; the Employer assigns them.
- Workflow steps check permissions, never role names, so new roles work in every process.

## 2. Approval workflow

Config-driven (`config/workflows.json` → `processes`), read by the PHP engine and by the JavaScript engine of the demo.

Request fields: reference number, process, status, station, subject (item or asset), payload (the proposed change),
value in RM, resolved route (list of steps), current step, requester, timestamps. Every action is logged with user,
role, remarks and time.

- **Reference number** at submit: `PREFIX/0001/YY`, one counter per prefix and year, taken in a locked transaction.
- **Route** is resolved at submit: a step with `when: over_limit` is only included when the value is above the approval
  limit (setting, default RM100, set by the Employer).
- **Who may act** on a step: holds the step's permission, and for `station` steps the user's station equals the
  request's station (or the user has no station).
- **Requester rules per step** (`self`):
  - `skip` – if the requester could act on this step, the step is done automatically ("requester's own authority").
  - `owner` – the requester may not act; but if the requester holds `roles.manage` (the owner), the step is done
    automatically ("owner's own request").
  - `never` – the requester may never act; someone else must.
  - `allow` – the requester may act.
- Actions: **approve** (next step; after the last step the change is applied), **reject** (closed), **return**
  (sent back to the requester, who edits and resubmits; route restarts), **cancel** (requester, while pending).
- Stock changes and item edits are checked again when applied (e.g. stock out cannot go below zero at that moment).
- "My tasks": pending requests where the user may act on the current step. "My requests": what the user raised,
  with a notice when it is decided.

Processes (prefix): stock in `SIN`, stock out / wastage `SOUT`, stock count `CNT`, new item `ITM`, edit item `EDT`,
delete item `DEL`, register asset `AST`, damage report `DMG`, disposal `DSP`.

## 3. Assets and disposal

Asset: tag `AST/0001/YY` (its register request number), name, type, station, purchase date, cost, supplier, notes,
status `active` → `damaged` → `disposal_pending` → `disposed`.

- **Damage report**: raised by anyone with `asset.damage.report`; assessed by `asset.assess` (station): decision
  *repair* (back to active) or *write off* (stays damaged, ready for disposal).
- **Disposal**: raised by `asset.assess`; steps **inspect** (`asset.inspect`, never the requester), **approve**
  (`asset.approve`, owner rule), **complete** (`asset.dispose.complete`, station): method `sell` needs sale price and
  receipt number, `donate` needs recipient, `scrap` / `trade_in` need a remark; proof photo required.
  Status `disposal_pending` while open, back to the previous status if rejected or cancelled, `disposed` when complete.
- Printable disposal form (print stylesheet; "Save as PDF" in the browser).

## 4. Forecasting

`forecasting/forecast.py` keeps the FYP logic: monthly totals of stock-outs per item, skip items with fewer than
6 months, `pmdarima` ARIMA(1,1,1), 3 months ahead, negatives set to 0. Input and output are JSON files.

- App: `php artisan forecast:run` exports history, runs the script, stores results in `forecasts`.
- Demo: GitHub Actions runs the same script on the demo history; the result ships in `demo-data.js`.
- Dashboard: next 3 months per item; "reorder suggested" when the forecast for the next month is above stock.

## 5. Out of scope now

HR (leave, per-company claim categories and limits, payroll) — planned later for Alcea and KawanKecil, reusing
this permission and workflow engine.
