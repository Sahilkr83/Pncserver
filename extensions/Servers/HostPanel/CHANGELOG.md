# Changelog

## 1.9.0 (needs agent 1.9.0)
- Sites tab: WordPress staging copies, updates (core / plugins / themes) with automatic restore points and one-click restore, site migration import.
- Password-protected folders now work with WordPress / front-controller apps (pretty permalinks).
- New product option *WordPress staging copies*; agent option `wpcli_bin`; installer `--with-wpcli`.

## 1.8.0 (needs agent 1.8.0)
- Malware scan with ClamAV (weekly + on demand, quarantine / delete / mark safe), WordPress core checksum check, outdated plugin list and PHP end-of-life notice.
- Mail queue view with retry / delete for the customer's own domains; optional hourly sending limit per mailbox (Postfix policy service).
- Automatic verification of every scheduled backup.
- New product option *E-mails per mailbox per hour*; new alert texts (malware, sending limit).

## 1.7.0 (needs agent 1.7.0)
- SFTP tab: several chrooted SFTP users per account (password and/or SSH keys, one folder each, optional read-only, enable / disable), login activity, connection help.
- Agent: `--setup-sftp`, automatic re-mount at start, SFTP read-only guard when the disk limit is exceeded, suspension disables SFTP logins.
- New product option *SFTP users*; server settings *SFTP host* and *SFTP port*.

## 1.6.0 (needs agent 1.6.0)
- Per-domain web rules: path redirects, security headers, browser caching, extra file types; maintenance mode; wildcard subdomains (HTTP).
- Database size limit per plan (read-only lock) and monthly bandwidth limit with tracking, warnings and a limit page.
- Provisioning retries and detailed provisioning error log; optional automatic domain assignment from a checkout option.
- New product options: size limit per database, monthly bandwidth, checkout domain option.

## 1.5.0 (needs agent 1.5.0)
- phpMyAdmin one-click sign-in (temporary MySQL login limited to the customer's databases, one-time ticket).
- DKIM signing per domain (OpenDKIM), published to the panel's DNS zone when available.
- Mailbox auto-reply (vacation) and filters (move to folder / delete) through Dovecot Sieve.
- E-mail alerts to customers (backup failures, SSL expiry, site down / up, disk almost full) via an alert webhook.
- Agent: `--setup-mail-extras`; new server options `pma_url`, `alert_secret`.

## 1.4.0 (needs agent 1.4.0)
- Node.js and Python app hosting: one systemd service per app with memory / CPU / task limits and a hardened sandbox, install packages, environment variables, log, restart, publish on a domain (nginx reverse proxy), stop on suspension.
- Per-domain PHP values (memory_limit, upload / post size, execution time, input vars).
- Private Git repositories with an access token (also for webhook deployments).
- New product options: Node.js / Python apps, memory per app, CPU per app.

## 1.3.0 (needs agent 1.3.0)
- Apps tab: WordPress one-click installer, Git deployment (clone / update / push-webhook auto-deploy), Composer install / update / dump-autoload.
- Backups are also copied to S3-compatible storage when configured (remote retention, copy back, delete); backup history notes failed remote copies.
- Uptime monitoring per domain (checked every 5 minutes from the server), webhook alerts for down / up.

## 1.2.0 (needs agent 1.2.0)
- Files: multi-file upload with per-plan size limit, copy, move, ZIP compress / extract (zip-slip, symlink and zip-bomb safe), search,
  folder size, trash with 30-day recovery (delete is now recoverable), activity history.
- Domains: aliases, change website folder, DNS check, optional TXT ownership verification, directory listing, hotlink protection, IP allow/block lists.
- DNS zone editor (BIND9, optional), import/export, propagation check, SPF/DMARC helper, change history.
- Databases: extra users with per-database permissions and optional remote host, SQL import (confined user) and export.
- E-mail: forwarders, catch-all, mailbox usage, delivery log. SSL: status dashboard, custom certificates, diagnostics.
- Backups: scheduled, retention, encryption, integrity verification, browse + selective restore, mailbox restore, history, failure alerts / webhook; mail included.
- Security: password-protected folders. Logs & stats: access/error/PHP/cron logs, traffic statistics, per-domain traffic.
- PHP: environment variables, per-plan process limit, PHP error log. Cron/other: activity tab.
- Plan limits: upload size, aliases, forwarders, DB users, PHP processes, inodes; `upgradeServer` pushes new limits; optional kernel quota.
- Web server logs moved to root-owned `/var/log/hostpanel/<account>/` (a customer-writable log path could be abused through symlinks). Run `--migrate` on the agent.
- Backup file names may end in `.enc` (encrypted). Existing backups keep working.

## 1.1.0 (needs agent 1.1.0)
- PHP tab: choose the PHP version (any installed PHP-FPM version) and edit memory_limit, upload_max_filesize,
  post_max_size, max_execution_time and max_input_vars. The new pool is tested before it is switched on and rolled back on failure.
- Cron tab: PHP-script and own-domain URL jobs, schedule presets or custom, pause/resume/delete, minimum interval, run timeout.
- Domains: subdomains (own plan limit), 301/302 redirects, custom 403/404/5xx error pages. nginx changes are rolled back if nginx rejects them.
- New product options: Subdomains, Cron jobs.
- nginx `client_max_body_size` now follows post_max_size (never below 64m).

## 1.0.0
- First release: accounts, file manager, MySQL databases, domains with nginx + PHP-FPM pools, Let's Encrypt SSL,
  e-mail (Postfix/Dovecot), backups (create / restore / download / delete).
