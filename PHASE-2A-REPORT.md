# Phase 2A development safety and security

2026-12-02 · Native WSL workspace · Verification pending in Docker Desktop

## Outcome

Local and testing execution now rejects real payment and service provider operations. The local app uses a fixed loopback URL and Mailpit. Testing uses an inert mail transport. The runtime diagnostics, isolated test project and Git exclusions are in place. Docker Desktop denied access to the daemon in this session, so live verification and the PHPUnit run remain open.

## Changes and findings addressed

| Changed file | Scope |
| --- | --- |
| `app/Support/LocalIntegrations.php` | Shared fail-closed decision for local/testing, fixed settings and an explicit blocked-operation error. |
| `app/Helpers/ExtensionHelper.php` | Blocks gateway payment/charge and agreement paths, server lifecycle/actions, and integration instance access. Hides external payment options and remote-dependent metadata. Configuration tests return a blocked result. Reviewed local schema metadata remains available. |
| `app/Providers/AppServiceProvider.php`, `app/Providers/Filament/AdminPanelProvider.php` | Shared extension allowlist applies to boot and Filament discovery. Citadel Editor's reviewed boot is available when enabled. Local/testing reject stale config, route and event caches and block Laravel HTTP requests without stubs. Scheduled and worker entry points, extension install/upgrade and app upgrades are guarded. |
| `app/Providers/SettingsProvider.php`, `app/Events/Setting/Saved.php` | Prevent database-backed URL/mail overrides at startup and when settings are saved. Fix the generated URL, select approved mail transport, disable database-controlled proxy trust, debug logging, CAPTCHA and social OAuth in restricted environments. |
| `app/Http/Controllers/SocialLoginController.php`, `app/Livewire/Client/Notifications.php`, `app/Listeners/NotificationCreatedListener.php` | Block direct social OAuth callbacks and web push paths that use clients outside the Laravel HTTP facade. |
| `app/Admin/Pages/Extension.php`, `app/Services/Extensions/UploadExtensionService.php`, `routes/console.php` | Block extension installation from the marketplace/upload paths, and skip schedule registration locally and in tests. |
| `compose.dev.yml` | Set `APP_ENV=local` for the Docker PHP app. The guard also checks the process environment so a stale cached environment cannot select production behavior in this Compose app. |
| `docker/dev/verify-runtime.sh`, `docker/dev/verify-runtime.php` | Docker topology and process diagnostics with redacted output. Authenticate only against the verified local MariaDB service before querying counts. Check effective settings and read and compare OAuth keys as the FPM user. No key text is emitted. |
| `.gitignore`, `.dockerignore` | Exclude common credentials, tool configuration, database exports, backups, dependencies, generated builds, customer uploads, logs, framework state and cache files. Keep sanitized examples and Git placeholders. Include Citadel source in Git. Existing artifacts remain on disk. |
| `compose.test.yml`, `phpunit.xml`, `tests/container.env`, `tests/bootstrap.php`, `tests/TestCase.php`, `tests/Feature/DevelopmentSafetyTest.php` | Separate MariaDB and test project, verified database identity before migrations, masked local dotenv file, read-only source and existing vendor volume, temporary runtime state, fake transports, and initial PHPUnit coverage. |
| `README-LOCAL.md`, `PHASE-2A-REPORT.md` | Native WSL commands, test setup, remaining checks, and recovery plans. |

Audit H1/H2 and M2 have application safeguards in place. H6 has improved baseline rules and a candidate scan. H3 and M1 still apply to the provider implementations and H7 remains a patch proposal. The guard leaves production dispatch and extension selection on their existing path. It deliberately suppresses optional local enable/update callbacks while keeping configuration metadata available. A blocked operation reports failure and does not claim provisioning or payment success.

The framework method names and transport behavior were checked against the locked Laravel version and Filament's panel cache implementation. [Laravel application cache methods](https://raw.githubusercontent.com/laravel/framework/v12.65.0/src/Illuminate/Foundation/Application.php) · [Laravel HTTP pending request](https://raw.githubusercontent.com/laravel/framework/v12.65.0/src/Illuminate/Http/Client/PendingRequest.php) · [Laravel mail manager](https://raw.githubusercontent.com/laravel/framework/12.x/src/Illuminate/Mail/MailManager.php) · [Filament component cache](https://raw.githubusercontent.com/filamentphp/filament/5.x/packages/panels/src/Panel/Concerns/HasComponents.php)

## Verification and commands to run in WSL

| Check | Actual result |
| --- | --- |
| Development Compose model | `docker compose -f compose.dev.yml config --quiet` passed. |
| Test Compose model | `TEST_APP_KEY=validation-only TEST_DB_PASSWORD=validation-only TEST_DB_ROOT_PASSWORD=validation-only docker compose --env-file tests/container.env -f compose.test.yml config --quiet` passed. The command only validates the model and uses dummy strings. |
| Diagnostic scripts and PHPUnit configuration | `bash -n docker/dev/verify-runtime.sh` passed. Python parsed `phpunit.xml` and confirmed its bootstrap and two suites. |
| Runtime diagnostic | Attempted. Docker returned permission denied for `unix:///var/run/docker.sock`. This sandbox does not support approval for unsandboxed Docker access. No permissions or Docker configuration were changed. |
| OAuth and filesystem | OpenSSL parsed the public key without displaying it. The private key was not readable by the workspace process. FPM readability and key-pair matching remain pending. Host modes are below. |
| Candidate file scan | Ran against the ignore-filtered candidate tree in a temporary bare Git directory. Checked text for exact local credential copies, token signatures, credential-bearing URLs and suspicious literals. Candidate inclusion and exclusion assertions passed. Results below. |
| PHP lint and PHPUnit | Unrun. There is no host PHP and the visible vendor directory is empty. Docker denial prevents access to container PHP and populated dependencies. |
| Performance | Before was approximately 94 ms warm per the prior user measurement. After is unavailable pending verified runtime access. |

From the WSL project root, apply the Compose app environment and capture the safe comparison output. The runtime checker expects the existing development stack and reports counts for effective database, integration records/settings, associations and billing agreements, plus network, worker, mail, Redis and key checks.

```bash
docker compose -f compose.dev.yml up -d app nginx database redis mailpit
bash docker/dev/verify-runtime.sh
```

After creating the private test env file as described in [README-LOCAL.md](README-LOCAL.md), run lint and then the isolated suite:

```bash
docker compose --env-file .env.phase2a-testing -f compose.test.yml run --rm --no-deps --entrypoint sh tests -ec '
for file in app/Support/LocalIntegrations.php app/Helpers/ExtensionHelper.php     app/Providers/SettingsProvider.php app/Events/Setting/Saved.php app/Providers/AppServiceProvider.php     app/Providers/Filament/AdminPanelProvider.php app/Http/Controllers/SocialLoginController.php     app/Livewire/Client/Notifications.php app/Listeners/NotificationCreatedListener.php     app/Admin/Pages/Extension.php app/Services/Extensions/UploadExtensionService.php routes/console.php     docker/dev/verify-runtime.php tests/bootstrap.php tests/TestCase.php tests/Feature/DevelopmentSafetyTest.php
do
    php -l "$file"
done'
docker compose --env-file .env.phase2a-testing -f compose.test.yml run --rm tests
docker compose --env-file .env.phase2a-testing -f compose.test.yml down
```

Once the runtime checks confirm isolation, use the same local homepage and warm sample size as the baseline for a performance comparison. The command below discards one warmup request and prints a ten-request mean time to first byte.

```bash
set -o pipefail
curl -fsS --max-time 10 -o /dev/null http://127.0.0.1:8080/
(for i in {1..10}; do
    curl -fsS --max-time 10 -o /dev/null -w '%{time_starttransfer}\n' http://127.0.0.1:8080/ || exit 1
done) | awk 'NF { sum += $1; n++ } END { if (n == 10) printf "warm_ttfb_ms=%.1f\n", 1000*sum/n; else exit 1 }'
```

## Filesystem and OAuth

| Path | Observed host metadata | Proposed minimum |
| --- | --- | --- |
| `.env` | `0600`, WSL developer owned | Keep 0600 and developer owned. Compose supplies environment variables to PHP. |
| `storage`, `storage/framework`, `bootstrap/cache` | `0777`, host maps owner/group to `nobody:nogroup` | Use FPM-owned 0750 directories and 0640 generated files where developer read access is required. Allow developer write selectively through a shared group or ACL for paths that both users must edit. |
| `storage/app/private` | `0777`, same mapped ownership | FPM-owned 0700 and 0600 files unless a named local operator needs explicit access. |
| `public` | `0777`, developer owned | Developer-owned 0755 directories and 0644 static files. PHP and Nginx need read/traverse. Keep writes in approved runtime storage. |
| OAuth private/public key files | `0600` / `0644`, mapped owner/group | FPM-readable 0600 private key and 0644 public key. Verify actual container UID/GID and privilege boundaries before changing host modes. |

Compose currently resets ownership of runtime paths on startup. Confirm what Docker Desktop maps before changing host permissions. The report proposes permissions only. No modes, keys or ownership changed. The public storage link was absent and was left absent. Before creating one, review uploads for customer data and ensure Nginx cannot execute uploaded PHP. Passport's existing internal key permission check is disabled and remains a follow-up after FPM verification.

## H7 minimal patch proposal

`CreateServer.php:22–42` currently persists submitted values before calling the extension and omits `encrypted` and the declared type. `EditServer.php:32–51` reads the server option definitions and passes both fields. `Setting.php:20–45` exposes the flag and audit redaction. `app/Events/Setting/Saving.php:19–34` encrypts based on the flag, and `Retrieved.php:19–35` restores and casts the value.

For a separately approved patch, load the same option definitions in CreateServer that EditServer uses. Iterate declared submitted options, skip absent and null creation values as before, and persist `type`, serialized `value` and `encrypted` in the same model save. Use the same present-value normalization in EditServer, preserving the ability to clear an editable value and avoiding re-saving masked fields. If an encrypted field can explicitly be cleared, specify null semantics and verify the event handles null without encrypting it. Cover a synthetic declared secret on create and edit with assertions for the raw stored value, the flag, its cast type and decrypted reload. Verify an ordinary setting retains its behavior. Existing records require a separate approved conversion and audit. For now, avoid entering actual provider credentials in local forms. The optional ProxTree credential re-persistence hook is disabled in local/testing along with other provider hooks.

## Credential rotation plan

1. Confirm the current schema and container identity. Stop local application writers. Make a local, access-restricted backup of the local schema, private files and key material, and verify restore viability using a separate disposable target. Keep backups outside tracked and Docker build paths. Do not include real customer data.
2. Rotate MariaDB credentials through a verified local admin connection with secret entry kept out of arguments and history. For a reversible application switch, create a new local application account restricted to the existing schema with the required grants. Update the protected dotenv file and recreate the PHP app to reload it. Verify health and the safe diagnostic before revoking the old account. Schedule the local root password change separately, update the Compose env value and verify it. Changing MariaDB init variables alone does not rotate credentials inside an initialized volume.
3. Inventory APP_KEY dependencies using paths and counts only. They include encrypted `settings.value` rows, 2FA secrets, push subscription keys, VirtPanel and ProxmoxVE cluster and OVH credentials, sealed ProxTree properties, private encrypted KYC files, and ControlX encrypted command data. Cookies, encrypted sessions and signed links also depend on the key. PNCFreeTrial has an explicit HMAC fallback to the app key when no signal-specific secret is configured. Password hashes and Passport RSA key files use separate mechanisms.
4. Generate a replacement local-only key privately. Since the old key was exposed, prefer a short maintenance window to re-encrypt persisted data on a verified copy and then the local database. Laravel's `APP_PREVIOUS_KEYS` support in `config/app.php:143–148` can be temporary decryption compatibility during the migration. While the old key is configured, old cookies and signatures may still be accepted. Keep the app isolated, rotate/re-encrypt using explicit old/new key handling, and validate all custom ciphertext paths. Support for an old cryptographic key does not preserve explicit HMAC values based on the new app key.
5. Remove the previous key after verifying decryption with the new key alone. Invalidate old local sessions and signed links and expect users to sign in again. Avoid global Redis clears; use an isolated app/session namespace or a reviewed targeted invalidation. Recreate the PHP service, verify OAuth pair readability without rotating it, and run the safe diagnostics. Keep the previous protected snapshot only for the defined rollback period.

No credential rotation or database change was executed in this session.

## Remaining risks and rollback

- Runtime verification, PHP lint, PHPUnit, and post-change performance remain pending. Composer warnings and both ProxTree trees remain as found. No dependency updates were made.
- The command and application guards cover the inspected entry points. Keep the internal network as the boundary for raw SDKs/sockets and direct development scripts. A web browser can still make its own requests for externally hosted assets. Audit approved Citadel resources and any embeds before using sensitive data. Keep the opt-in dependency containers off during runtime.
- The scan is for candidate text in the visible checkout. It does not inspect any masked Git history, excluded runtime files, or binary and encoded artifacts. Complete any history scan before staging. No files were staged.
- To roll back, restore just the listed Phase 2A changes from a trusted pre-phase copy. Preserve unrelated edits, the existing theme builds, both ProxTree trees and the local env and database volumes. If the development Compose environment was applied, recreate the PHP app from restored configuration only after confirming the original isolation and disabling external integrations. Stop the isolated test project with plain `down` to retain its separate volume.

## Candidate secret scan matches

2310 candidate paths checked. 73 matches, including 0 exact local credential copies. A literal match is a review category.

```text
app/Http/Requests/Api/Admin/Users/CreateUserRequest.php:23:review-credential-literal
app/Http/Requests/Api/Admin/Users/UpdateUserRequest.php:23:review-credential-literal
app/Livewire/Cart/Register.php:38:review-credential-literal
app/Livewire/Client/Security.php:40:review-credential-literal
app/Livewire/Client/Security.php:41:review-credential-literal
app/Models/User.php:63:review-credential-literal
app/Models/User.php:64:review-credential-literal
docker-compose.example.yml:6:review-credential-literal
extensions/Others/ControlX/Models/VpsAccess.php:15:review-credential-literal
extensions/Others/ControlX/Services/CommandService.php:20:review-credential-literal
extensions/Others/ControlX/Services/CommandService.php:190:review-credential-literal
extensions/Others/ControlX/resources/views/admin/vps.blade.php:164:review-credential-literal
extensions/Servers/HostPanel/resources/views/livewire/service/tabs/ssl.blade.php:58:private-key-marker
extensions/Servers/ProxTree/Services/ControlPlaneClient.php:216:review-credential-literal
extensions/Servers/ProxmoxVE/Models/Cluster.php:69:review-credential-literal
extensions/Servers/ProxmoxVE/Models/OvhAccount.php:32:review-credential-literal
extensions/Servers/VirtPanel/Models/Cluster.php:77:review-credential-literal
extensions/Servers/VirtPanel/Models/OvhAccount.php:32:review-credential-literal
lang/bn/auth.php:35:review-credential-literal
lang/bn/general.php:30:review-credential-literal
lang/da/auth.php:35:review-credential-literal
lang/da/general.php:29:review-credential-literal
lang/de/auth.php:35:review-credential-literal
lang/de/general.php:29:review-credential-literal
lang/en/auth.php:35:review-credential-literal
lang/en/general.php:29:review-credential-literal
lang/es/auth.php:35:review-credential-literal
lang/es/general.php:29:review-credential-literal
lang/fi/auth.php:35:review-credential-literal
lang/fi/general.php:29:review-credential-literal
lang/he/auth.php:35:review-credential-literal
lang/he/general.php:29:review-credential-literal
lang/hi/auth.php:35:review-credential-literal
lang/hi/general.php:29:review-credential-literal
lang/hu/auth.php:35:review-credential-literal
lang/hu/general.php:29:review-credential-literal
lang/it/auth.php:35:review-credential-literal
lang/it/general.php:29:review-credential-literal
lang/ko/auth.php:35:review-credential-literal
lang/ko/general.php:30:review-credential-literal
lang/lv/auth.php:35:review-credential-literal
lang/lv/general.php:30:review-credential-literal
lang/nl/auth.php:35:review-credential-literal
lang/nl/general.php:29:review-credential-literal
lang/no/auth.php:35:review-credential-literal
lang/no/general.php:29:review-credential-literal
lang/pl/auth.php:35:review-credential-literal
lang/pl/general.php:29:review-credential-literal
lang/pt/auth.php:35:review-credential-literal
lang/pt/general.php:29:review-credential-literal
lang/sr/auth.php:35:review-credential-literal
lang/sr/general.php:29:review-credential-literal
lang/sv/auth.php:35:review-credential-literal
lang/sv/general.php:29:review-credential-literal
lang/tr/auth.php:35:review-credential-literal
lang/tr/general.php:29:review-credential-literal
lang/uk/auth.php:35:review-credential-literal
lang/uk/general.php:29:review-credential-literal
lang/zh/account.php:9:review-credential-literal
lang/zh/account.php:19:review-credential-literal
lang/zh/account.php:27:review-credential-literal
lang/zh/account.php:29:review-credential-literal
lang/zh/account.php:31:review-credential-literal
lang/zh/auth.php:17:review-credential-literal
lang/zh/auth.php:23:review-credential-literal
lang/zh/auth.php:35:review-credential-literal
lang/zh/auth.php:43:review-credential-literal
lang/zh/general.php:29:review-credential-literal
lang/zh/passwords.php:8:review-credential-literal
lang/zh/validation.php:37:review-credential-literal
public/js/filament/forms/components/markdown-editor.js:32:review-credential-literal
public/js/filament/forms/components/markdown-editor.js:34:review-credential-literal
themes/citadel/lang/zh/citadel.php:14:review-credential-literal
```
