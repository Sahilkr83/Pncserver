# ControlX for Paymenter

**Your VPS. One Control Panel.** Monitor CPU, RAM, disk and network of Ubuntu VPS servers from the Paymenter
admin area, view 1 h / 24 h / 7 d graphs and restart a server. No extra monitoring server: Paymenter hosts the
API, the dashboard and the metrics database.

Version 1.1.2 &middot; Agent 1.1.2 (adds password change and user access)

## 1. Supported versions

| | |
|---|---|
| Paymenter | **1.5.x** (built against 1.5.9: Laravel 12, Filament 4, PHP 8.3). Other versions are untested. |
| Monitored servers | Ubuntu **22.04 LTS** and **24.04 LTS**, x86_64 or aarch64, systemd |
| Database | the one Paymenter already uses (MySQL / MariaDB) |

## 2. Requirements

* PHP 8.3 with the extensions Paymenter already needs (nothing extra). No composer packages are added.
* The Paymenter cron (`* * * * * php /var/www/paymenter/artisan schedule:run`). ControlX uses it for retention
  cleanup and for timing out restart requests.
* A public **HTTPS** address for Paymenter with a certificate trusted by Ubuntu (e.g. Let's Encrypt).
* Chart.js 4.4.7 (MIT) is bundled in `resources/assets/`; no CDN is used.

## 3. Install the extension

```bash
cd /var/www/paymenter/extensions/Others
unzip /path/to/ControlX-Paymenter-Extension.zip        # creates ControlX/
chown -R www-data:www-data ControlX                     # use your web user
```

Nothing in Paymenter core or `vendor/` is modified.

## 4. Enable / register

Admin panel -> **Extensions** -> **ControlX** -> install/enable (the same way as your other extensions).
Then open **ControlX** in the admin sidebar.

## 5. Migrations and caches

Migrations run automatically when the extension is installed/enabled. If a table is missing, run:

```bash
cd /var/www/paymenter
php artisan migrate --path=extensions/Others/ControlX/database/migrations --force
php artisan optimize:clear
```

Tables: `controlx_vps`, `controlx_metrics`, `controlx_commands`, `controlx_audit_logs`.

## 6. Configure the API base URL and HTTPS

Agents connect to `APP_URL` (in `.env`) unless you set **Public base URL** in the extension settings. It **must
start with https://**. Without it, generating an install command is refused with an explanation.

Behind a reverse proxy / Cloudflare, make sure Paymenter trusts the proxy so client IPs are recorded correctly.
Do not put a bot challenge or WAF rule in front of `/api/controlx/` and `/controlx/dl/`: agents are not browsers.

**Permissions** (Admin -> Roles): `admin.controlx.view`, `admin.controlx.manage`, `admin.controlx.restart`.
Every page, action and endpoint re-checks them on the server.

## 7. Generate an installation command

ControlX page -> **Add VPS** (name it) -> a command appears **once**. For an existing entry use **Install command**.

* The token inside is single-use, expires (default 15 min) and belongs to exactly this registration.
* The command first checks the SHA-256 of the installer, which in turn checks the SHA-256 of the agent package.
* The token is passed as an environment variable (not visible in `ps`); the command starts with a space so
  Ubuntu's default shell history ignores it.

## 8. Install the agent (Ubuntu 22.04 / 24.04)

Paste the command into the server terminal (user with sudo, or root). It validates the OS and CPU architecture,
installs python3/curl/sudo only if missing, verifies the package, creates the unprivileged `controlx` user,
registers, writes `/etc/controlx/agent.json` (`root:controlx`, `0640`), adds the single sudo rule
`controlx ALL=(root) NOPASSWD: /usr/bin/systemctl reboot` and starts `controlx-agent.service`.
The VPS appears in ControlX within seconds.

## 9. Troubleshooting

| Symptom | Check |
|---|---|
| Command refused: "must use HTTPS" | set `APP_URL=https://...` or the extension's Public base URL; `php artisan optimize:clear` |
| `curl: (60)` / certificate errors on the VPS | `curl -v https://YOUR-DOMAIN/controlx/dl/install.sh`; fix the certificate chain (use the full chain, not only the leaf); check the VPS date/time |
| `sha256sum: WARNING ... did NOT match` | something altered the response (proxy/WAF rewriting). Do not continue; fix the proxy and generate a new command |
| "token is invalid, expired or was already used" | generate a new command (they are single-use) |
| Agent log `clock_skew` | enable NTP on the VPS (`timedatectl set-ntp true`); max difference is 5 minutes |
| VPS shows Offline | `journalctl -u controlx-agent -n 50` on the VPS; offline = no heartbeat for 90 s (configurable) |
| HTTP 429 in the agent log | rate limit hit; the agent backs off automatically |
| No graphs | browser console / network tab: `/controlx/admin/vps/ID/series` must return JSON |
| Restart stays "Pending" | agent offline, or Paymenter cron not running (`schedule:run`) |
| Restart fails: "no new privileges flag is set" | agent 1.0.0 unit file bug, fixed in 1.0.1. On the VPS: `sudo systemctl show controlx-agent -p NoNewPrivileges` must say `no`. See "Updating" below |
| Restart "Failed: ... sudo ..." | `/etc/sudoers.d/controlx-agent` was removed/changed; reinstall the agent |

Server-side errors: `storage/logs/laravel.log`. Every security-relevant event is also in the ControlX audit log.

## 10. Revoke credentials, uninstall

* **Disconnect**: ControlX -> VPS -> *Disconnect*. The agent loses access immediately and stops itself; the
  server itself keeps running. A new install command re-connects it (new credential; the old one stays dead).
* **A connected VPS stays connected.** Only the one-time install command expires; the agent's own credential
  has no expiry and is cut only by *Disconnect* (or *Remove*).
* **Remove**: deletes the registration and its metrics.
* **Uninstall the agent** on the server: `sudo /opt/controlx-agent/uninstall.sh` (removes only the ControlX
  service, `/opt/controlx-agent`, `/etc/controlx`, `/var/lib/controlx`, its sudoers file and the `controlx` user).
* **Remove ControlX completely** (deletes all monitoring data):
  ```bash
  php artisan migrate:rollback --path=extensions/Others/ControlX/database/migrations --force
  rm -rf /var/www/paymenter/extensions/Others/ControlX
  ```
  Uninstalling the extension in the admin panel alone keeps the tables on purpose.

## 11. Data retention and backups

Extension settings: metrics retention (default 8 days, minimum 7), audit/restart-history retention (default
180 days). Cleanup runs hourly through the Paymenter scheduler and deletes in small batches.

Sizing: one VPS at a 10 s interval stores about 8,640 rows/day (~70k with the default retention).

Backup:
```bash
mysqldump paymenter controlx_vps controlx_commands controlx_audit_logs > controlx-config.sql   # small, important
mysqldump paymenter controlx_metrics | gzip > controlx-metrics.sql.gz                           # optional, can be large
```
Your normal full-database backup already covers all of it.

## Security summary

Per-agent credentials (only a SHA-256 hash is stored) &middot; single-use expiring pairing tokens &middot; timestamp +
one-time nonce on every agent request &middot; rate limits on pairing / agent / download routes &middot; payload validation
and size limits &middot; the only command type that exists is `reboot` (allow-list on server and agent, no arguments)
&middot; agent runs as an unprivileged user and may only run `systemctl reboot` via sudo &middot; no inbound port on the VPS
&middot; admin actions are permission-checked on the server and CSRF-protected by Filament/Livewire &middot; audit log.

## Layout

```
ControlX/
  ControlX.php  routes/web.php  database/migrations/
  Admin/Pages/ (dashboard + VPS detail)  Admin/Concerns/ManagesVps.php
  Http/Controllers/  Http/Middleware/AuthenticateAgent.php  Models/  Services/  Support/
  resources/views/admin/  resources/installer/install.sh.tpl  resources/assets/chart.umd.js
  agent/dist/controlx-agent-1.0.0.tar.gz  (+ SHA256SUMS)
```


## Updating

Extension (no migration needed for 1.0.0 -> 1.0.1):
```bash
cd /var/www/paymenter/extensions/Others
unzip -o /root/ControlX-Paymenter-Extension.zip && chown -R www-data:www-data ControlX
cd /var/www/paymenter && php artisan optimize:clear
```
Agents already installed from 1.0.0 do not need a reinstall; only fix the unit file (restart bug):
```bash
sudo sed -i '/^ProtectKernelModules=/d;/^ProtectControlGroups=/d;/^RestrictRealtime=/d;/^LockPersonality=/d' /etc/systemd/system/controlx-agent.service
grep -q '^NoNewPrivileges=no' /etc/systemd/system/controlx-agent.service || sudo sed -i 's/^PrivateTmp=true/NoNewPrivileges=no\nPrivateTmp=true/' /etc/systemd/system/controlx-agent.service
sudo systemctl daemon-reload && sudo systemctl restart controlx-agent
systemctl show controlx-agent -p NoNewPrivileges      # -> NoNewPrivileges=no
```

## Changelog

* **1.0.1** - Fix: restart failed with "no new privileges flag is set" (systemd hardening options silently enabled
  it; the unit now sets `NoNewPrivileges=no` and drops them). "Revoke" is now called **Disconnect**. New, clearer
  dashboard (status cards, gauges, empty-state guide) and detail page; the install-command card updates itself
  when the VPS connects.
* **1.0.0** - First release.

## Password change and user access (1.1.0)

* **Change password:** detail page -> *Change password*. Needs permission `admin.controlx.password` and **agent 1.1.0** on the
  server (run a new install command once; it adds the `chpasswd` sudo rule and makes `/etc` writable for the service).
* **User access:** detail page -> *Give access*. Needs permission `admin.controlx.access`. The user opens
  `https://YOUR-SITE/controlx/my` after logging in. Per user: view (always), restart, change password.
* The password is stored encrypted only until the agent fetched it, then wiped. It is never written to the audit log.
* New table `controlx_access` and column `controlx_commands.secret` are created automatically on the first request.
* Not included: VNC / graphical console. That needs the hypervisor (VirtFusion, Proxmox, ...); a guest agent cannot provide it.

## Customer home page

When an administrator gives a user access to a VPS, that VPS is shown in a "Your servers" section on the Paymenter home page and on the client dashboard (`/dashboard`) for that user (via the `pages.home`, `pages.home1` and `pages.dashboard` theme hooks). Users without access, and guests, see nothing extra.
