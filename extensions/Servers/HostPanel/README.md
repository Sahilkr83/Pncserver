# HostPanel for Paymenter

A cPanel-style hosting panel inside the Paymenter client area. Customers get, per service:

- **Files** – browse, upload several files at once (limit set per plan), edit, rename, download, copy, move, ZIP / extract,
  search (name, type, text inside files), folder size, **trash with 30-day recovery**
- **Databases** – MySQL databases, **phpMyAdmin one-click sign-in** (temporary login limited to the customer's databases), extra database users with per-database permissions (read / read-write / all),
  optional remote host, SQL **import** and **export**
- **Domains** – web rules (path redirects, security headers, browser caching, extra file types), maintenance mode, wildcard subdomains (HTTP), per-domain PHP values, add domains (nginx vhost + per-account PHP-FPM), **aliases**, subdomains, redirects, error pages, change website folder,
  DNS check, optional ownership verification, directory-listing / hotlink / IP allow-block settings
- **DNS** (optional, BIND9) – zone editor for A, AAAA, CNAME, MX, TXT, SRV, CAA, NS; import / export; propagation check; SPF/DMARC helper; change history
- **SSL** – status dashboard with expiry, free Let's Encrypt, **custom certificate** upload, diagnostics
- **E-mail** – mailboxes with usage, **forwarders**, **catch-all**, **auto-reply and filters** (Dovecot Sieve), **DKIM signing** (OpenDKIM, record added to your DNS zone automatically), delivery log, **e-mail alerts** to customers (Postfix + Dovecot; optional), **mail queue** and an optional **hourly sending limit** per mailbox
- **Backups** – on demand and **scheduled**, retention, optional encryption, **verification**, browse and **selective restore**, mailbox restore, history, failure alerts
- **SFTP** – extra chrooted SFTP users (password and/or SSH keys, one folder each, optional read-only), login activity
- **Security** – password-protected folders, **malware scan** (ClamAV; weekly and on demand; quarantine / delete), **WordPress and PHP check** (core file checksums, outdated plugins, PHP end-of-life)
- **Logs & stats** – access / error / PHP / cron logs (view, filter, download, clear), visitors, bandwidth, status codes, top pages, per-domain traffic
- **Sites** – **WordPress staging copies** (files + database, URLs rewritten incl. serialized data, password-protected), **updates with an automatic restore point** (core, plugins, themes) and one-click restore, **site migration** (unpack an archive + import the database + fix wp-config)
- **Apps** – one-click **WordPress** install, **Git deployment** (public and private repos via deploy token, optional push-webhook auto-deploy), **Composer**, and **Node.js / Python app hosting** (systemd service per app with memory / CPU limits, log, variables, publish on a domain)
- **PHP** – version selector, limits, **environment variables**; **Cron jobs**; **Activity** history of every change; website **uptime** checks

It has two parts:

| Part | Where | What |
|---|---|---|
| **HostPanel/** (this folder) | Paymenter → `extensions/Servers/HostPanel` | Server extension: product limits, create/suspend/unsuspend/terminate, the customer panel |
| **agent/** (separate zip) | Your hosting server (root) | Small Python service that really does the work |

## Install

1. **Hosting server** (fresh Debian 12 / Ubuntu 22.04+): unzip the agent zip and run
   `./install.sh --paymenter-ip <Paymenter server IP> [--with-mail]`. It installs nginx, PHP-FPM,
   MariaDB, certbot (and Postfix/Dovecot with `--with-mail`) and prints the **Agent URL** and **token**.
   Open ports 80/443 to everyone and 8750 to the Paymenter IP only.
2. **Paymenter:** copy this folder to `extensions/Servers/HostPanel` (or upload the zip), enable
   *HostPanel* under Admin → Extensions.
3. Admin → **Servers → Create**: type *HostPanel*, paste Agent URL + token, set *Server IP* (the A-record
   target for customers), press **Test connection**.
4. Create a product: server = that HostPanel server, set disk / databases / domains / subdomains / mailboxes / backups / cron jobs.
   Orders now create an account (`hp<service id>`) automatically; suspend/unsuspend/terminate follow the service.

## How isolation works

- Each service is a Linux user (`hp123`, no shell, home `0750`). Websites run in a **per-account PHP-FPM pool**
  with `open_basedir`, private temp dir and `symlink()` disabled.
- The agent runs the file manager with the account's filesystem uid (`setfsuid`), and every path is resolved
  and checked to stay inside the home folder (symlink escapes are refused).
- The agent only accepts the shared token (and optionally only your Paymenter IP). The account name always comes
  from the service record, never from the browser. All names/domains/passwords are validated against strict patterns;
  no shell is used.

## Upgrading from 1.1.x / 1.2.x (keeps your configuration and API token)

1. On the hosting server (agent zip): `apt-get install -y dnsutils logrotate`, then
   `install -m 0755 hostpanel-agent.py /opt/hostpanel/hostpanel-agent.py`,
   `python3 /opt/hostpanel/hostpanel-agent.py --migrate` (moves web logs out of customers' homes, refreshes PHP pools and nginx
   configs, saves the old nginx config first and rolls back if nginx refuses), then `systemctl restart hostpanel-agent`.
   `/etc/hostpanel/agent.json` and the token are not touched.
2. Paymenter: replace the `HostPanel` folder with this one, run `php artisan optimize:clear`. Nothing to reconfigure.
3. Open each product once and save it (new options: upload size, aliases, forwarders, DB users, PHP processes, inodes).
   Existing accounts get the new limit values the next time limits are synchronised (plan change, if your Paymenter calls
   `upgradeServer`) or use the defaults until then.
4. Paymenter's own PHP / web server upload limits (`upload_max_filesize`, `post_max_size`, `client_max_body_size`) must be at least
   as large as your biggest *Upload size limit*, otherwise uploads fail before they reach the panel.

New agent options (all optional, `/etc/hostpanel/agent.json`) are listed in the agent README. The extension shows a notice and hides
nothing dangerous when it talks to an older agent: tabs that need agent 1.2 say so.

## What is real and what is not (v1.2.0)

Implemented in this version, but **only unit-tested outside a real hosting server** (file operations, zip safety, trash, DNS record
validation and zone rendering, vhost generation, backups incl. encryption / verification / retention, log parsing). Before you sell
these, test them once on your own server, as the checklist in your requirements says: restore a backup, renew an SSL certificate,
send mail to Gmail/Outlook, provision and upgrade an account, create a DNS zone and query it from outside.

Honest limits:

- **App limits:** Node.js / Python apps run in their own systemd cgroup (MemoryMax, CPUQuota, TasksMax, read-only system, only their own home visible). **PHP websites still have no CPU/RAM/IO limit** beyond the pool's process count; that would need one PHP-FPM service per account.
- **Database size and bandwidth limits:** a database above its limit becomes read-only (deleting or dropping data still works) until it is under 95 % of the limit; when the monthly bandwidth (counted from the web access logs, checked hourly, so slightly delayed) is used up, the account's websites answer with a limit page (HTTP 509) until next month or a plan change. These are soft locks, not account suspension: billing-based suspension stays with Paymenter.
- **Disk/inode limits** are enforced by the panel for uploads/edits and, if you set `quota_enabled` (filesystem with user quota), by the kernel.
  **CPU, RAM, I/O and IOPS limits are not implemented for PHP sites.** PHP workers are limited per plan (`processes`), open files and core dumps are limited per pool.
- **Backups** are stored on the server and, if you configure `s3_*` in agent.json, also copied to S3-compatible storage (single upload, 5 GB per backup; restore = copy back, then restore). Enable `backup_encryption_key` when using remote storage. Encryption uses one server-wide key (`backup_encryption_key`);
  lose it and encrypted backups cannot be restored. Database restore still replays the dump as the database administrator (as in 1.1).
- **DNS** needs BIND on your server (`install.sh --with-dns`), open port 53 and glue records at your registrar. No DNSSEC, no secondary servers.
- **E-mail:** forwarders, catch-all, usage, delivery log, auto-reply / filters, DKIM. Not included: spam filtering, queue view, sending limits, bundled webmail.
  External forwarding can hurt deliverability (SPF). Auto-reply, filters and DKIM need `--setup-mail-extras` on the hosting server and have not been tested against a live Postfix / Dovecot here.
- **SSL:** no wildcard certificates. Custom certificates are not renewed and not monitored by a notification mail (the panel shows expiry; set `alert_webhook` for admin alerts).
- **Remote database access** only for single IPv4 addresses and only if you enable `db_remote_allowed` and open the MySQL port yourself.
- **Not implemented at all:** FTP/SFTP/SSH and terminal, other one-click apps than WordPress,
  PHP extension management, 2FA / WAF / malware scanning (use Paymenter's account security and a host firewall), reseller hosting,
  multi-server admin dashboard, custom panel URL / themes / languages, staging and migration tools.
- Product limits are pushed to the server on create and, when Paymenter calls `upgradeServer`, on plan changes. That hook name is based on Paymenter's server
  extension interface; verify on your version that a plan change reaches it.
- Customers cannot see other customers' data, but this is Linux-user isolation, not CageFS. Keep untrusted workloads in mind.

## Security checklist before selling

Test on a throw-away server first; put the agent port behind a firewall rule for the Paymenter IP; keep the OS
updated; consider CloudLinux/CageFS-style hardening if you host untrusted customers at scale.

## Notes for 1.3 features

- **WordPress / Git / Composer** need `git` and `composer` on the hosting server (`apt-get install -y git unzip composer`; the installer does it). They run as the customer's Linux user, niced, two at a time server-wide. Git only clones public `https://` repositories from hosts you allow (`git_hosts`), without hooks and with symlinks disabled. Composer runs without scripts and plugins. I could test the logic here, but not a real clone, a real WordPress install or a real S3 service: try each once on your server.
- **Webhook URL** `https://<your-paymenter>/hostpanel/hooks/<service>/<repo>/<secret>` is public by design (the secret is stored hashed), rate-limited, and answers the same way for every failure.
- **Uptime** is measured from inside the server every 5 minutes (nginx + PHP answering for the domain). It cannot see DNS or network outages. Set `alert_webhook` to be told when a site goes down or up again.
- **Remote backups** need `s3_bucket`, `s3_access_key`, `s3_secret_key` (+ `s3_endpoint` for non-AWS, `s3_region`, `s3_prefix`, `s3_keep`) in agent.json. Use a bucket and key that can only write to your backup prefix.

## Notes for 1.4 features

- **App hosting** needs `--with-apps` (or `apt-get install -y nodejs npm python3-venv python3-pip`), `apps`, `app_memory_mb` and `app_cpu_pct` set in the product, and the agent's local ports (default 20000-29999) closed to the internet in your firewall: apps get `HOST=127.0.0.1` and `PORT` but an app can still bind to all addresses. Each app is a systemd unit (`hp-app-<account>-<id>`), started on boot, logging to the journal (shown in the panel). Package installs (`npm ci` / `pip install`) run as the customer, niced, with the customer's own disk quota; npm/pip install scripts can run code as that user, same as the app itself. Limit changes in the product are applied on plan change (`upgradeServer`) by rewriting the units and restarting the apps.
- **Per-domain PHP values** are sent to PHP-FPM as `PHP_ADMIN_VALUE` by nginx and are capped by the same server-wide maximums as the account settings. Please check once with `phpinfo()` on a test domain that your PHP-FPM version lets them override the account's pool values.
- **Private Git repositories** use a read-only access token that the agent keeps in a root-only file and passes to git through its environment (never on the command line or in the repository config). Use a fine-grained / deploy token that can only read that repository.

## Notes for 1.5 features

- **phpMyAdmin sign-in:** follow `pma/README.md` in the agent package, set `pma_enabled` in agent.json and fill *phpMyAdmin URL* in the server settings. The sign-on script and its PHP could not be run here; test it once with a real account.
- **DKIM / auto-reply / filters:** run `python3 /opt/hostpanel/hostpanel-agent.py --setup-mail-extras` once on the hosting server (installs `dovecot-sieve`, `opendkim`, wires Postfix + Dovecot; your previous `/etc/opendkim.conf` is saved as `.hostpanel-backup`). New servers: `install.sh --with-mail --with-mail-extras`. Send a test mail to a Gmail address and check “Show original” for `dkim=pass` before you promise DKIM to customers. DKIM records are added to the DNS zone automatically when the domain's zone is hosted by the panel; otherwise customers see the TXT record to copy.
- **E-mail alerts:** fill *Alert e-mail secret* in the server settings and set `alert_webhook` in agent.json to `https://YOUR-PAYMENTER/hostpanel/alerts/<server id>/<secret>`. Customers then get mail (through Paymenter's mail settings) for failed backups, expiring SSL, sites going down / back up and disks at 90 %. At most one mail per event and account every 6 hours.

## Notes for 1.6 features

- **Web rules:** only structured options are offered (redirects for exact paths, four security headers, caching days, extra file types). A free-text nginx editor is deliberately not included: one customer's `root`, `alias` or `include` line could expose other customers' files. There is no server-side page cache to clear: static files are cached in the visitor's browser (the caching rule); PHP applications should use their own cache plugin.
- **Maintenance mode** answers 503 with `Retry-After`; the listed IP addresses still see the real site, and SSL renewals keep working while it is on.
- **Wildcard subdomains** work over plain HTTP only (no certificate covers `*.domain` without DNS validation). The customer must add a `*` A record.
- **Provisioning:** create / suspend / unsuspend / limit changes / terminate retry up to 3 times on connection errors and 502-504 answers (the agent treats repeats as success), and every failure is written to `storage/logs/laravel.log` as “HostPanel provisioning failed” with the service id, action and the agent's message. If you fill *Checkout option that holds the domain* on a product, that domain is added to the new account automatically (a failure there is logged but does not fail provisioning). Check once that Paymenter passes your option in `$properties` under exactly that name.
- New alert events for `alert_webhook`: `bandwidth.high`, `bandwidth.exceeded`, `db.over_limit` (the customer mail text for these three is generic: add wording to `AlertController::EVENTS` if you want your own).

## Notes for 1.7 features (SFTP)

- **Setup (once, on the hosting server, as root):** `python3 /opt/hostpanel/hostpanel-agent.py --setup-sftp` (new servers: `install.sh --with-sftp`). It creates the group `hpsftp`, `/srv/hpsftp` and a drop-in `/etc/ssh/sshd_config.d/99-hostpanel-sftp.conf` (`Match Group hpsftp`: chroot, `internal-sftp`, no shell, no forwarding), checks it with `sshd -t` and only then reloads SSH; if the check fails the drop-in is removed again. Your main `sshd_config` is not edited, but it must contain `Include /etc/ssh/sshd_config.d/*.conf` (default on Debian 12 / Ubuntu 22.04+). If you use `AllowUsers` / `AllowGroups`, add the group `hpsftp`. Keep a second SSH session open while you do this.
- **How the isolation works:** each SFTP user is a Linux login with the same numeric user id as the hosting account (so uploaded files belong to the account and count against its quota) but `nologin` as shell, and a root-owned jail `/srv/hpsftp/<user>/files` that is a bind mount of exactly one folder of the account. The mounts are re-created whenever the agent starts. Deleting an SFTP user unmounts first and only ever uses `rmdir`, never a recursive delete.
- Set the plan option *SFTP users* and, in agent.json, `sftp_port` (shown to customers) and `sftp_password_auth` (`false` = SSH keys only). Install fail2ban (`--with-sftp` does it) and add your own IP to `ignoreip` so you cannot lock yourself out.
- **Disk space:** the panel cannot check space for SFTP uploads. With `quota_enabled` the kernel enforces it; without it the agent switches the account's SFTP folders to read-only while the account is more than 5 % over its disk limit (checked every 15 minutes) and back when it is under the limit again.
- **Not included:** FTP / FTPS (plain FTP is unencrypted; FTPS needs a separate server such as pure-ftpd with certificates), an interactive SSH shell and a browser terminal (a shell on a shared server needs real containers or CageFS). SFTP could only be tested here without a real sshd: do a full test (password login, key login, wrong password, jail escape attempt with `cd /`, read-only user, reboot) before offering it.

## Notes for 1.8 features

- **Malware scan:** install ClamAV (`install.sh --with-clamav`, or `apt-get install -y clamav clamav-daemon clamav-freshclam`). The agent uses `clamdscan` (daemon, about 1-1.5 GB RAM resident) and falls back to `clamscan` (loads the signatures for every scan, slower, also about 1 GB). One scan runs at a time on the server, niced; every account is scanned about once a week (started by the nightly housekeeping) or when the customer presses *Scan now*. ClamAV finds known malware only: it is a net, not a guarantee. Quarantine moves a file to `.quarantine` in the customer's home and removes all permissions; delete is permanent. Findings send the `malware.found` alert.
- **WordPress / PHP check:** needs outbound HTTPS from the hosting server to `api.wordpress.org`. It compares core files with the official MD5 checksums (files of `wp-content` are not compared), lists unknown files inside `wp-admin` / `wp-includes` and compares plugin versions with wordpress.org (premium or private plugins cannot be checked; vulnerability databases are not queried). The PHP end-of-life table is built in (7.4, 8.0, 8.1 end of life; 8.2 security fixes only until end of 2026) — update `PHP_STATUS` in the agent when php.net changes it.
- **Mail queue:** customers see and can retry or delete only messages whose sender or recipient is in their own domains (a message to a customer from another customer's domain is shown to both).
- **Sending limit:** set `mail_rate_enabled: true` in agent.json, run `--setup-mail-extras` once (it adds `check_policy_service inet:127.0.0.1:10031` in front of `smtpd_recipient_restrictions`), restart the agent, and set *E-mails per mailbox per hour* in the product. It counts recipients of authenticated sending per mailbox over a rolling hour (in memory: a restart resets the counters); above the limit the server answers with a temporary error (450) and sends the `mail.limit` alert once a day. If the agent is down, mail is not blocked (the policy fails open). Not included: spam filtering of incoming mail (Rspamd) — still planned.
- **Backups:** every automatic (scheduled) backup is now verified right after it is created, and a failure raises the `backup.verify_failed` alert.

## Notes for 1.9 features (Sites)

- **Staging:** needs the plan option *WordPress staging copies* (> 0). The copy is made on a sub-folder of one of the customer's domains (`https://domain/staging`), so no DNS or SSL work is needed. It copies the folder with `cp -a`, dumps the database, rewrites the site address in the dump (PHP-serialized strings get their lengths corrected; a nested serialized value inside another serialized string is not handled), imports it into a new database with a temporary user that can only touch that database, points the copy's `wp-config.php` at the new database, sets `WP_ENVIRONMENT_TYPE=staging`, switches search-engine visibility off and (by default) puts the folder behind a password. There is no “push to live”.
- **Updates:** use WP-CLI as the customer's user (`install.sh --with-wpcli`, or download `wp-cli.phar` to `/usr/local/bin/wp` and verify its checksum; needs `php-cli php-mysql php-curl php-xml php-mbstring`). A restore point (site files without `wp-content/uploads`, caches, plus the database) is created before every update and the newest two are kept in the account's backup folder (outside the customer's disk quota). Restoring removes `wp-admin`, `wp-includes`, the plugins and the themes folder and unpacks the restore point over the site, then reloads the database; uploads are never touched. Plugin / theme updates run third-party code as the customer, which is the same trust as the site itself.
- **Migration:** unpacks `.zip`, `.tar.gz`, `.tgz` or `.tar` (no links or devices, nothing outside the target folder, size and file-count limits), lifts a single top folder up when it holds the site, creates a database, imports the SQL (optionally rewriting an old address to a new one) and, if a `wp-config.php` is present, updates its database settings. It never overwrites a non-empty folder.
- **Protected folders** (Security tab) now hand missing pages to the folder's own `index.php`, so WordPress pretty permalinks work inside a protected folder.
- **Still missing:** Joomla / PrestaShop installers (only WordPress), push-to-live, WordPress multisite awareness, vulnerability databases.
