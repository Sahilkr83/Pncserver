# ProxmoxVE — Paymenter Server Extension

Provision and manage **Proxmox VE QEMU virtual machines** directly from Paymenter:
template full-clones, cloud-init, IP pools with anti-spoof firewall, power actions,
usage graphs, noVNC console, vzdump backups, snapshots, firewall rules and one-click
reinstalls — plus an **OVH integration** for failover IPs (virtual MACs, reverse DNS,
import sync, optional auto-purchase).

- Type: `server` extension (`extensions/Servers/ProxmoxVE`)
- Namespace / class / DB `extension` value: `ProxmoxVE`
- Version: 1.2.0 · requires Paymenter on Laravel 12 / PHP 8.3+ · Proxmox VE 8.x–9.x
  (console handoff verified against the PVE 9.2 vncproxy API)

---

## Installation

1. Upload the zip in **Admin → Extensions → Upload**, or copy the folder to
   `extensions/Servers/ProxmoxVE` and run `composer dump-autoload` on production.
2. Migrations run automatically on install (`installed()`), on upgrade (`upgraded()`) and when the
   first Server row is created (`enabled()`) — they create the `ext_proxmoxve_*` tables.
3. **Admin → Proxmox VE → Clusters → New**: enter host, port (8006), API token id + secret
   (see the privilege matrix below). Node sync runs automatically after every save; you can
   also trigger **Sync nodes** manually. Use **Test connection** to verify credentials.
4. **Templates**: use **Discover templates** on the template list (scans the cluster for
   template VMs) or create them by hand — node, template VMID, name, minimum disk.
   Verify the cloud-init flag per template.
5. **IP Pools**: create a pool (bridge/VLAN/gateway/netmask/DNS) and add addresses
   one by one or with **Add range** (IPv4 and IPv6, ≤1024 per batch).
6. **Admin → Servers → New**, pick extension `ProxmoxVE` (no per-instance credentials needed —
   the cluster holds them), then assign it to a product and configure the product's
   **Server tab** (cluster, template, resources, quotas).
7. Make sure a **queue worker is running** (see "Queue & scheduler" below).

## Proxmox side: API token & privileges

Create a dedicated user + API token (Datacenter → Permissions → API Tokens), e.g.
`billing@pve!paymenter` with **privilege separation enabled**, and a role granted on
`/vms` (or a customer pool) plus the datastores used:

| Privilege | Needed for |
|---|---|
| `VM.Allocate` | create / destroy VMs (purge, destroy-unreferenced-disks) |
| `VM.Clone` | clone OS templates |
| `VM.Config.CPU` / `VM.Config.Memory` / `VM.Config.Disk` / `VM.Config.Network` / `VM.Config.HWType` / `VM.Config.Options` / `VM.Config.CDROM` | resource config, upgrades, disk resize, NIC setup |
| `VM.Config.Cloudinit` | ciuser/cipassword/ipconfig, cloud-init regenerate |
| `VM.PowerMgmt` | start/stop/shutdown/reboot/reset (also required to *start* after create/restore since PVE 9.2) |
| `VM.Console` | noVNC vncproxy / vncwebsocket |
| `VM.Audit` | status, config, rrddata graphs, snapshot & firewall reads |
| `VM.GuestAgent.Audit` | guest IP display via qemu-guest-agent |
| `VM.Snapshot` + `VM.Snapshot.Rollback` | snapshot create/delete/rollback |
| `VM.Backup` | vzdump backups + restore |
| `Datastore.AllocateSpace` | disk allocation, full clones, writing backups |
| `Datastore.Audit` | list backup volumes |
| `Datastore.Allocate` | delete backup volumes |
| `SDN.Use` | attach VMs to bridges/vnets |
| `Sys.Audit` (optional) | node status / task logs of other users |

Enter the full token id (`billing@pve!paymenter`) as **Token ID** and the UUID as **Token Secret**
(stored encrypted, only ever sent in the `Authorization` header). Keep **Verify SSL** on unless
the node uses a self-signed cert you cannot trust.

## OVH integration (failover IPs, vMAC, rDNS, auto-purchase)

For Proxmox nodes hosted on **OVH / Kimsufi / So you Start** dedicated servers, the extension
manages OVH failover IPs end to end: it creates the **virtual MAC** each VM NIC needs (injected
into `net0` at provisioning), lets customers set **reverse DNS**, imports failover IPs already
routed to a server, and can optionally **auto-purchase** a new failover IP when a node runs dry.

### 1. Create OVH API credentials

1. Create an **application key + secret** (AK/AS) in the region of your OVH account:
   `https://www.ovh.com/auth/api/createApp` (EU), `https://ca.ovh.com/auth/api/createApp` (CA),
   `https://api.us.ovhcloud.com/createApp/` (US).
2. Generate a **consumer key** (CK) with `POST /auth/credential` (unauthenticated) on your
   regional API root — e.g. `https://eu.api.ovh.com/1.0/auth/credential` — passing the AK and
   this minimal `accessRules` set (covers everything the extension calls; paths use trailing
   wildcards):

   ```json
   [
     { "method": "GET",    "path": "/me" },
     { "method": "GET",    "path": "/me/paymentMean*" },
     { "method": "GET",    "path": "/me/order*" },
     { "method": "GET",    "path": "/dedicated/server/*" },
     { "method": "POST",   "path": "/dedicated/server/*" },
     { "method": "DELETE", "path": "/dedicated/server/*" },
     { "method": "GET",    "path": "/ip*" },
     { "method": "POST",   "path": "/ip*" },
     { "method": "DELETE", "path": "/ip*" },
     { "method": "GET",    "path": "/order/cart*" },
     { "method": "POST",   "path": "/order/cart*" }
   ]
   ```

   The response contains `consumerKey` and a `validationUrl`: open the URL as the OVH account
   owner, log in (2FA supported), review the requested rights, pick a validity period and
   approve — the CK activates immediately. If you will never use auto-purchase, the
   `/me/paymentMean*`, `/me/order*` and `/order/cart*` rules can be left out.

### 2. Wire it up in the admin panel

1. **OVH Accounts → New**: name, endpoint (must match the region/brand the credentials were
   created in), application key, application secret, consumer key. Both secrets are stored
   encrypted and only ever travel inside the `X-Ovh-*` signature headers. Use
   **Test credentials** on the edit page to verify.
2. **Nodes → edit node → OVH section**: pick the OVH account and enter the exact
   **OVH service name** of the dedicated server (OVH manager → server list, e.g.
   `ns123456.ip-51-89-12.eu`). Leave both fields empty on non-OVH nodes.
3. **IP Pools**: create a pool with **Restrict to node** set to that node — it receives
   imported and auto-purchased failover IPs. On an OVH node, provisioning drains node-bound
   pools before cluster-wide ones. **Sync from OVH** (node edit page) imports the failover IPs
   routed to the server — with their vMACs — into that pool, without touching existing local
   rows.

### 3. Reverse DNS (client area)

The Network tab shows an `OVH` badge, the virtual MAC and the current reverse DNS per
OVH-managed address. Customer rDNS set/remove is gated by the cluster feature toggle
**`rdns`, which defaults OFF** — enable it under Cluster → Client area features once the
OVH wiring is verified.

### 4. Auto-purchase (opt-in — spends real money)

When an OVH node has no free IPv4 left, provisioning can order a failover IP automatically
(cart → checkout charging the account's default payment mean → delivery poll → route the IP
to the node → add it to the node-bound pool). It is **off by default**; enable it per OVH
account only after checking:

- **A valid default payment mean must exist** on the OVH account — use **Check payment
  method** on the account edit page. Without one, provisioning fails instead of buying.
- **Order plan code**: usually `ip-failover-ripe` (EU) or `ip-failover-arin` (CA/US).
- **Daily purchase cap** counts *attempts*, failed ones included (a failed order may still
  have consumed OVH-side resources).
- If OVH requires **manual contract acceptance**, the purchase aborts safely and records a
  failed purchase — a human must accept the contract in the OVH manager.
- Every outcome records an **OVH purchase** row (visible on the account page) and emails the
  system admin; failures after an order was placed are flagged for manual reconciliation.

## Features

### Admin panel (navigation group "Proxmox VE")

- **Overview** dashboard: per-cluster reachability, PVE version, node/VM counts and live
  CPU/memory/disk gauges (all provider reads cached; dead clusters degrade to last-synced data).
- **Clusters**: connection (host/port/token, verify-SSL), placement strategy
  (`balance`, `fill-first`, `most-free`, `random`), max VMs per node, CPU/RAM overcommit
  ratios, default + backup storage, console master switch, active flag — and the
  **Client area features** section with per-feature toggles (see below). Node sync runs
  after every save and from a header action.
- **Nodes**: synced inventory (live status badge, CPU/MEM bars, storage JSON editor,
  enable/disable for provisioning), OVH account + service-name binding, **Sync from OVH**
  failover-IP import. Nodes are created by sync, never by hand.
- **Templates**: cluster/node/VMID, min disk, cloud-init flag, sort order, optional icon
  (http(s) image URL shown on the client reinstall page), one-click discovery from the cluster.
- **IP Pools**: bridge/VLAN/MTU/gateway/netmask/DNS, anti-spoof toggle, optional node
  restriction, nested address manager (single add, range add v4+v6 ≤1024/batch, reserve,
  assign/unassign to servers, state filter, MAC/rDNS/OVH columns, bulk delete that skips
  assigned addresses).
- **OVH Accounts**: endpoint region, encrypted AK/AS/CK credentials, test-credentials and
  check-payment-method actions, auto-purchase toggle/plan/daily cap, purchase history with
  per-row status and error.
- **Managed Servers**: live status, uptime, guest agent, CPU/memory/disk usage bars, resources,
  IPs; header actions: power (start/shutdown/reboot/stop), sync status (follows PVE migrations),
  open console, reinstall (queued, emails the new root password), assign/unassign IP,
  edit resources (cores/memory + grow-only disk), terminate (type-the-hostname confirm, queued).
  A tasks relation manager polls and syncs running tasks every 15 s.
- Every mutating action is policy-authorized (`admin.proxmoxve.view|create|update|delete`,
  `admin.proxmoxve.ovhAccounts.*` for the OVH account resource), rate-limited, and destructive
  ones require confirmation. Secrets are encrypted at rest.

### Client area (routes `/proxmoxve/{service}/…`, linked from the service page)

- **Overview**: live status (cached 10 s), CPU/memory/disk usage bars, IP list, recent tasks,
  power actions (start/shutdown/reboot/reset/stop) with confirmation, per-action admin
  gateability, 1-per-10 s throttle. Power actions are fired async and tracked as tasks.
- **Graphs**: RRD metrics (CPU %, memory %, network in/out, disk read/write) over
  hour/day/week/month (ApexCharts via CDN, `?tf=` deep link), cached 60 s.
- **Console**: stock noVNC over `wss://`, per-session single-use tickets minted server-side
  (never stored in component state), PVE 9.2-aware password handling, clipboard send,
  Ctrl+Alt+Del, fullscreen/popup. 6-connects-per-minute throttle.
- **Backups**: quota meter (product setting, 0 = tab hidden + page 404), create
  (snapshot/suspend/stop, zstd/gzip/lzo/none, notes), restore (type RESTORE; stops the VM,
  restarts it automatically), delete; running jobs poll only while the banner is visible.
- **Snapshots**: quota meter, create (RAM-state option), rollback (type the name, optional
  start-after), delete.
- **Network**: assigned addresses (pool, gateway, primary), live NIC config, guest-agent
  interface list, anti-spoof status; OVH-managed addresses additionally show an `OVH` badge,
  the virtual MAC and reverse-DNS controls (feature-gated by `rdns`, default OFF).
- **Firewall**: enable toggle, default policies, full rule CRUD (direction, action,
  macro HTTP/HTTPS/SSH/Ping or proto/ports/source/dest, enable flag, comment), reorder via
  PVE `moveto`.
- **Reinstall**: pick an OS template (cards disabled when the disk is too small), optional
  hostname change, type-the-hostname confirm, queued background job with live progress steps;
  the new root password is emailed AND revealed once in-page (flash-only).
- **Settings**: server info, rename hostname, start-on-boot toggle, danger-zone reinstall link.
- **Tasks**: full task history with live status sync of running tasks.
- Suspended/installing servers get a placeholder screen; every page re-checks ownership
  (404 otherwise) and feature-gated pages 404 when the toggle is off.

### Client-area feature toggles (per cluster)

`power_start`, `power_stop` (gates stop AND shutdown), `power_reboot`, `power_reset`,
`console`, `graphs`, `backups`, `snapshots`, `reinstall`, `firewall`, `network_view`,
`task_log`, `settings_hostname`, `settings_onboot`, `rdns` — all default ON except `rdns`,
which defaults OFF (it calls the OVH API, so it is an explicit per-cluster opt-in).
Backups/snapshots additionally require the product quota to be > 0.

## Product configuration keys

`cluster`, `template`, `allow_template_choice`, `cores`, `sockets`, `cpu` (model),
`cpulimit` (0 = unlimited), `cpuunits`, `memory` (MiB), `balloon`, `disk` (GiB), `nic_model`,
`ratelimit` (MB/s), `ipv4`, `ipv6` (counts), `backups`, `snapshots` (quotas, 0 = disabled),
`autostart` (onboot), `start_after_create`. Checkout fields: `hostname` (+ optional OS choice
when `allow_template_choice` is on).

## Queue & scheduler

- **A queue worker must be running.** The reinstall flow (client AND admin) dispatches
  `ReinstallServerJob` (`tries=1`, `timeout=900`), and the admin terminate action dispatches
  core's `TerminateJob`. Without a worker, reinstalls stay in "queued" forever and the
  password email never sends.
- **Database queue driver:** set `retry_after` in `config/queue.php` to **more than 900 s**
  (e.g. 1000) — otherwise the worker re-queues the reinstall job while it is still running.
- No extra cron entries are required beyond Paymenter's own scheduler.
- Core server jobs are `tries=1, timeout=120`; the provisioning pipeline is bounded accordingly
  (per-step task waits ≤ 300 s). Very large template clones should use fast storage.

## Operational notes & caveats

- **PHP-FPM / web timeouts:** admin power actions, snapshot create/rollback/delete and backup
  restores run synchronously in the web request (PVE task waits up to 60–300 s). Set
  PHP-FPM `max_execution_time` (and any reverse-proxy read timeout) to **≥ 200 s** in
  production, or expect power/restore actions on very slow storage to time out — the PVE task
  itself keeps running and its outcome lands on the tasks page. The client reinstall is the
  only fully queued flow.
- **Console** requires the browser to reach `https://<pve-host>:8006` directly (websocket);
  tickets are short-lived, single-use and minted per session.
- **Backups** live on the cluster's `backup_storage` (per node, discovered by sync);
  restoring stops the VM first and the VM is started again when the restore task succeeds.
- **Reinstall password:** emailed via the core `new_server_created` notification AND held in a
  30-minute cache marker for a one-time in-page reveal. A full `Cache::flush()` mid-reinstall
  degrades the progress UI to the generic placeholder (the email still arrives).
- **OVH auto-purchase bounds:** the delivery poll runs inside the provisioning request
  (≤ 10 min, 15 s interval) — ordering is rare (only when a node is out of stock) but keep
  the PHP-FPM timeout note above in mind on OVH nodes.
- **Debug mode:** Paymenter's HTTP debug log (`settings.debug`) redacts the `Authorization`
  header but records other request/response payloads verbatim — while it is enabled,
  cloud-init passwords and VNC tickets in API traffic are written to the debug log, and the
  OVH `X-Ovh-Consumer` / `X-Ovh-Signature` headers land in `debug_logs` (the application
  secret never does — it is only signed with, never transmitted). Keep it off in production.
- **Security posture:** API secrets encrypted at rest (`encrypted` cast), TLS verification on by
  default, ownership re-checked on every client page (404 on mismatch), every mutating action
  authorized + rate-limited + validated, disk resize grow-only, no secrets in URLs
  (the PVE-required `vncticket` websocket query param excepted).

## Development

- Lint: `vendor/bin/pint --test extensions/Servers/ProxmoxVE` (core pint.json, preset laravel).
- Tests (core harness, MariaDB):
  `DB_HOST=localhost DB_USERNAME=paymenter DB_PASSWORD=paymenter_secret php artisan test tests/Feature/ProxmoxVEClientB2Test.php tests/Feature/ProxmoxVEClientB3Test.php tests/Feature/ProxmoxVEAdminSmokeTest.php tests/Feature/ProxmoxVEOvhBackendTest.php tests/Feature/ProxmoxVEOvhUiTest.php`
  (54 feature + smoke tests: page auth/ownership, feature gates, quotas, backup/snapshot/
  firewall/settings flows, reinstall job end-to-end, admin builder smoke, OVH request signing /
  vMAC / rDNS / order flow / pool binding / sync-from-OVH with a mocked HTTP layer).
