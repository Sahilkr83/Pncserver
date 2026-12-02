# PNC Free Trial (Paymenter extension)

Status: **v0.2.0, Phase 3a (backend request flow, no screens yet).** Adds `TrialService` (submit, approve, reject,
request info, paid-trial invoice, payment verification) and `ProvisionTrialJob`. Expiry/deletion jobs, notifications
and the admin and customer screens come next. Not tested yet, see "Testing status".

Built against the installed Paymenter **1.5.9** (Laravel 12, Livewire 4, Filament 5, PHP 8.3, MariaDB, Redis queue).

## What is in this version
- 8 tables, all prefixed `pnc_trial_`, created by one migration: settings, products, requests, trials, logs,
  notifications, signals, exceptions. History rows are kept when users, products or services are deleted
  (foreign keys use `nullOnDelete` / `restrictOnDelete`, plus snapshot columns).
- `Support/Settings` and `Support/Audit` (append-only audit log, secrets redacted).
- Adapter layer: `VirtPanelAdapter`, `ProxTreeAdapter`, `ManualAdapter`, `AdapterRegistry`.
- `EligibilityService`: limits, cooldown, verification, duplicate verified email/phone, history, risk scoring.
- `TrialService` + `ProvisionTrialJob` + `HandleInvoicePaid` listener (see "Request flow").
- Admin permissions registered under Admin -> Roles (`admin.pnc-free-trial.*`).

## Install (no core, theme or other-extension files are touched)
1. Upload `PNCFreeTrial-0.1.0.zip` in Admin -> Extensions (or unzip into `/var/www/paymenter/extensions/Others/`).
2. Enable it. The migration runs automatically (`installed()`).
3. `cd /var/www/paymenter && php artisan optimize:clear`

## Request flow (v0.2.0)
1. `submit()` creates a **Pending** request after the eligibility checks (row-locked per user, so simultaneous
   submits cannot both pass). Price and duration come from admin settings, never from the customer.
2. `approve()` (admin, permission `admin.pnc-free-trial.approve`, optional price/duration/plan overrides):
   - free: request becomes Approved and `ProvisionTrialJob` is queued;
   - paid: request becomes Awaiting Payment and exactly one Paymenter invoice is created (reused if called again).
3. Customer pays with any configured gateway. On Paymenter's `Invoice\Paid` event the listener re-checks, from
   Paymenter's own records, that the invoice belongs to the request, is `paid`, in the same currency, with
   succeeded transactions covering the price. Only then `paid_at` is set and provisioning is queued.
   A duplicate event/webhook finds `paid_at` and does nothing.
4. `ProvisionTrialJob` creates one Order + Service (price 0) and calls the adapter. On success the trial becomes
   Active and the clock starts. On failure the trial becomes Provisioning Failed with the error message; it is not
   retried automatically.

## Design rules this code follows
- A trial is never marked **Deleted** without provider confirmation. `verifyDeleted()` returns `true` only
  on a positive answer (VirtPanel: Proxmox says the VMID does not exist; ProxTree: control plane answers 404).
  `null` ("could not verify") keeps the trial in Deletion Pending / Deletion Failed.
- Every destructive call is guarded by `Trial::ownsService()` (same service, user and product).
- Adapters call only the providers' own entry points (`ExtensionHelper::createServer/suspendServer/terminateServer`);
  they do not write provider tables.
- Trial expiry is stored in `pnc_trials.expires_at` (datetime, UTC), because `services.expires_at` is date-only.
- Paid trials: the invoice item references the trial request (not a Service), so core `ProcessPaidInvoiceService`
  ignores it and provisioning stays under this extension's control (Phase 3).

## Provisioning adapters
| Adapter | Create | Suspend | Delete | Verify deletion |
|---|---|---|---|---|
| VirtPanel | yes | yes | yes (`terminateServer`) | yes (Proxmox, uncached) |
| ProxTree | yes | yes | yes (`terminateServer`) | yes (control plane 404) |
| Manual | no | no | no | no (admin confirms) |

Products on other server extensions use the Manual adapter until a dedicated adapter is written.
Add one with `AdapterRegistry::register('key', MyAdapter::class)`; implement `TrialAdapter`.

## Settings you should know
- `signal_secret` is generated at install. Do not change it later: it keys the hashed email/phone/IP signals,
  so changing it would make old trial history unmatchable.
- Phone verification reads the Paymenter user property named in `phone_property_key` (default `phone`).
  Paymenter's `users` table has no phone column. Confirm the property key you use for phone numbers.

## Uninstall / rollback
Uninstalling does NOT delete tables (history is kept). To remove everything on purpose:
1. Make sure no trial service is still live (check Active/Deletion Pending trials).
2. Back up the database.
3. Delete the extension in Admin -> Extensions.
4. Drop the tables in this order: `pnc_trial_exceptions, pnc_trial_signals, pnc_trial_notifications, pnc_trial_logs, pnc_trials, pnc_trial_requests, pnc_trial_products, pnc_trial_settings`.

## Testing status
Written without PHP available in the build environment: **nothing here has been executed yet** (a `php -l` syntax check on your server is the first step).
Before enabling on production: run `php -l` on every file, install on a staging copy first, and run the tests
that arrive with Phase 3. Do not run deletion tests against real customer services.
