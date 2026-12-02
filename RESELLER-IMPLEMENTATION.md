# PNC Servers reseller application implementation

ResellerCore is a first-party Paymenter subsystem. It uses an authenticated Livewire customer page, the existing Citadel navigation helper, and the platform Filament panel. It does not require an extension boot exception under Phase 2A.

The source implementation is ready for isolated runtime verification. The new feature suite, PHP lint, asset builds, and browser verification are pending because this session cannot access the Docker daemon and has no host PHP. The 21 tests and 73 assertions supplied by the user describe the pre-feature Phase 2A baseline.

## Customer and admin functionality

| Audience | Route | Purpose |
| --- | --- | --- |
| Customer | `GET /reseller`, `reseller.show` | Program, eligibility, funding, legal terms, latest application, and history |
| Customer | `GET /reseller/{reference}`, `reseller.show` | Owned application details, public timeline, responses and withdrawal |
| Platform admin | `/admin/reseller/overview` | Grouped live counts and recent application activity |
| Platform admin | `/admin/reseller-applications`, `/admin/reseller-applications/{record}` | Search, filter, review and decide applications |
| Platform admin | `/admin/reseller-accounts`, `/admin/reseller-accounts/{record}` | Approved identities, original funding requirement, suspension and reinstatement |
| Platform admin | `/admin/reseller/form-builder` | Draft, preview, publish and restore application forms |
| Platform admin | `/admin/reseller/settings` | Program copy, eligible products, terms, reapplication, funding and notification settings |
| Platform admin | `/admin/reseller/activity-logs` | Read-only activity and safe metadata |

Citadel resolves the item label from the latest application or account status. The shared helper adds the item at render time if an older saved menu lacks it. It supports existing desktop, floating, mobile and sidebar consumers without rewriting their saved configuration. The Citadel Editor exposes the item for reordering with the rest of the menu.

The form builder supports text, textarea, email, phone, number, URL, dropdown, radio, checkbox, multi-select, date, heading and help text. It has enabled and required settings, labels, placeholders, help, applicable bounds and options. Native repeater operations support creating, cloning, removing and ordering draft fields. The preview uses the same escaped renderer as the customer form. The saved draft is the publishing input. Publishing appends a new immutable version and selects it under one row lock. Restoring copies historical fields into a new draft.

## Eligibility and unresolved decisions

An eligible record must be a customer-owned active Paymenter service with an active assigned VirtPanel allocation, a positive VM ID and a product explicitly allowed in Reseller Settings. Ownership and allocation come from `services.user_id` and `ext_virtpanel_servers.service_id`. Approval and submission recheck the service, product, server adapter and allocation under transaction locks. Product selections start empty. Each unsupported provider and missing allocation table is ineligible by default. Confirm whether any other providers should qualify and supply their approved allocation rules before enabling them.

Confirm the final program terms and choose the actual platform staff recipients in Settings. The default funding is **500,000 INR minor units (₹5,000)**. The accepted requirement and legal text are captured on each application and approval carries the captured amount forward. The customer sees a pending activation page with information about future wallet activation. No route accepts funding or grants active reseller permissions in this phase.

## Workflow and controls

- Submission starts `pending`. Starting review moves `pending → under_review`. A request moves `pending` or `under_review → needs_information`. A customer response returns the application to `under_review` and appends the response without replacing historical answers.
- A valid pending or under-review application can be approved. Rejection and customer withdrawal are available for open applications. Reapplication after rejection requires the enabled policy and the waiting period. Withdrawal releases the open slot.
- Approval creates one `pending_activation` identity in the same transaction as the status change and approval event. Suspension works for pending or active accounts. Reinstatement restores `pending_activation` unless prior activation is recorded. No reseller action writes a platform role.
- Customer lookups are scoped to the authenticated user and server-side eligibility is independent of browser-supplied IDs. Livewire form versions and administrative revision inputs are locked. The server allowlists form types, rules and option values, rejects unknown answer IDs and requires legal acceptance. Stale form, terms or settings revisions require a reload. Views escape form labels, answers, terms and messages.
- User locks serialize submission, withdrawal, customer response and approval. A nullable unique open-slot column prevents concurrent duplicate open applications. Each user and application can belong to at most one reseller account. Database status enums and explicit transitions prevent unsupported states through normal application writes.
- Customer history selects public events only. Internal notes have no customer visibility. Administrator review actions record the actor and timestamp. Application records, published form versions and audit events have no destructive admin actions. History records prevent ordinary hard deletion of linked customers while those records remain.
- Notifications are emitted after commit and use Laravel Notifications with the existing Paymenter mail configuration. Staff recipients must be configured and still have application-view permission at delivery. Generic emails link to the application interface and keep review text in the app. A mail delivery failure is reported independently of the database transition.

## Permission definitions

| Permission | Effect |
| --- | --- |
| `admin.reseller.applications.view` | Open applications and overview |
| `admin.reseller.applications.review` | Start review, request information, add private notes |
| `admin.reseller.applications.decide` | Approve or reject |
| `admin.reseller.accounts.manage` | View, suspend and reinstate reseller accounts |
| `admin.reseller.forms.manage` | Edit, preview and restore drafts |
| `admin.reseller.forms.publish` | Publish saved drafts |
| `admin.reseller.settings.manage` | Change program settings and notification recipients |
| `admin.reseller.audit.view` | View application audit history |

Review and decision permissions also require application viewing. Permissions follow the existing Paymenter role editor and wildcard-admin behavior.

## Migration

`database/migrations/2026_12_02_120000_create_reseller_core_tables.php` creates five tables.

| Table | Data |
| --- | --- |
| `reseller_form_versions` | Immutable published schemas with actor and publication time |
| `reseller_settings` | Singleton configuration, active version, draft and revision counters |
| `reseller_applications` | Customer, owned machine reference, exact form version, submitted answers, terms and funding snapshots |
| `resellers` | Unique approved identities, activation requirement and independent status |
| `reseller_events` | Append-only application history, private notes and program audit events |

The migration seeds the default form, terms, settings and initial publication event. It references existing users and services with foreign keys. It does not change existing tables or provision any machine. Immutable submission answers are stored on the application; additional information is appended to the event history.

## Verification and local commands

Both Compose configurations parsed successfully. The isolated test command was attempted and denied by the Docker socket. None of the new tests or existing regressions ran in this session. The new test file covers guest and customer access, saved menu integration, eligibility and forged ownership, dynamic validation, changes to published schemas and legal terms, duplicate and concurrent submissions/approvals, authorization, lifecycle transitions, rollback, safe account status, XSS, private notes and after-commit delivery.

Run the full isolated suite from WSL using the existing Phase 2A test env file.

```bash
docker compose --env-file .env.phase2a-testing -f compose.test.yml run --rm tests
```

After the suite passes, verify the local runtime. Apply only the new migration to the verified local schema and build both themes using the existing locked dependencies.

```bash
bash docker/dev/verify-runtime.sh &&
docker compose -f compose.dev.yml exec -T app php artisan migrate --path=database/migrations/2026_12_02_120000_create_reseller_core_tables.php

docker compose -f compose.dev.yml run --rm node run build
docker compose -f compose.dev.yml run --rm node run build -- citadel
```

### Browser verification

1. In the platform admin panel, grant the appropriate permissions to a synthetic role. Verify a second unprivileged user cannot open the pages.
2. In Reseller Settings, choose a synthetic VirtPanel product with a verified local allocation. Enable reapplication or notification recipients only as needed for the scenario. All notifications in local mode should land in Mailpit.
3. In Form Builder, reorder and duplicate a field, preview it, save and publish. Restore a prior version as a draft. Confirm reordering preserves IDs and cloning makes a new ID.
4. In a synthetic customer's Citadel account, verify the dropdown, floating header, mobile menu and account sidebar. Verify an ineligible customer sees the explanation. Submit with an eligible machine, check history, and open a previous application's reference as a different customer to confirm denial.
5. Request information, respond, create an internal note, and verify the note never appears for the customer. Approve with confirmation. Check the captured ₹5,000 requirement, pending activation, suspension and return to pending activation on reinstatement.
6. Confirm the customer sees no payment button, the activity entries have actors and timestamps, and an earlier form or terms change leaves historical answers and text readable.

### Rollback

Restore the changed source selectively from a trusted pre-feature copy and rebuild the themes when rolling back the interface. This keeps reseller records intact. If the new tables must also be removed, take a verified local backup, obtain destructive-change approval and check migration status first. When the reseller migration is the latest applied migration, its down method can be invoked with the following command before removing the migration file. This step drops reseller records and history.

```bash
docker compose -f compose.dev.yml exec -T app php artisan migrate:rollback --step=1 --path=database/migrations/2026_12_02_120000_create_reseller_core_tables.php
```

## Files

### Created

- `RESELLER-IMPLEMENTATION.md`
- `app/Admin/Pages/Reseller/ActivityLogs.php`
- `app/Admin/Pages/Reseller/FormBuilder.php`
- `app/Admin/Pages/Reseller/Overview.php`
- `app/Admin/Pages/Reseller/ProgramSettings.php`
- `app/Admin/Resources/ResellerAccountResource.php`
- `app/Admin/Resources/ResellerAccountResource/Pages/ListAccounts.php`
- `app/Admin/Resources/ResellerAccountResource/Pages/ViewAccount.php`
- `app/Admin/Resources/ResellerApplicationResource.php`
- `app/Admin/Resources/ResellerApplicationResource/Pages/ListApplications.php`
- `app/Admin/Resources/ResellerApplicationResource/Pages/ViewApplication.php`
- `app/Livewire/Client/ResellerApplication.php`
- `app/ResellerCore/Account.php`
- `app/ResellerCore/Activity.php`
- `app/ResellerCore/Application.php`
- `app/ResellerCore/Eligibility.php`
- `app/ResellerCore/FormSchema.php`
- `app/ResellerCore/FormVersion.php`
- `app/ResellerCore/Permissions.php`
- `app/ResellerCore/Policies/AccountPolicy.php`
- `app/ResellerCore/Policies/ApplicationPolicy.php`
- `app/ResellerCore/ProfileMenu.php`
- `app/ResellerCore/Settings.php`
- `app/ResellerCore/StatusNotification.php`
- `app/ResellerCore/Workflow.php`
- `config/reseller.php`
- `database/migrations/2026_12_02_120000_create_reseller_core_tables.php`
- `lang/en/reseller.php`
- `resources/views/admin/reseller/account-details.blade.php`
- `resources/views/admin/reseller/activity-logs.blade.php`
- `resources/views/admin/reseller/application-details.blade.php`
- `resources/views/admin/reseller/form-builder.blade.php`
- `resources/views/admin/reseller/history.blade.php`
- `resources/views/admin/reseller/overview.blade.php`
- `resources/views/admin/reseller/settings.blade.php`
- `resources/views/reseller/answers.blade.php`
- `resources/views/reseller/application.blade.php`
- `resources/views/reseller/fields.blade.php`
- `tests/Feature/ResellerApplicationTest.php`
- `tests/Support/reseller-race.php`

### Modified

- `app/Providers/AppServiceProvider.php`
- `app/Providers/Filament/AdminPanelProvider.php`
- `extensions/Others/CitadelEditor/Admin/Pages/CitadelEditorPage.php`
- `routes/web.php`
- `themes/citadel/bootstrap.php`
- `themes/citadel/css/app.css`
- `themes/default/css/app.css`

