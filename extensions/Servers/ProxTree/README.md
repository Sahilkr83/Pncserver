# ProxTree — Paymenter Server Extension

Connects Paymenter to a ProxTree control plane (`control-planed`): sells proxy
plans as products, provisions instances on first payment, keeps stock and
expiry in sync, and gives customers a self-service dashboard (credentials,
live stats, IP rotation requests) plus an admin node/IP manager and rotation
queue.

Built against **Paymenter v1.5.7** (commit `f8a884e`; Laravel 12.63, Filament
5.6.8, Livewire 4.3.3, PHP 8.3+). Filament 5 / Livewire 4 APIs only.

## Install

1. Copy this directory to `extensions/Servers/ProxTree/` (the main class must be
   `extensions/Servers/ProxTree/ProxTree.php`).
2. Run `composer dump-autoload` from the Paymenter root.
3. Admin → Servers → Add Server → extension **ProxTree**, fill in the settings
   below, then save once more (the first save re-persists the token encrypted —
   this covers a core create-path quirk where secrets are stored plaintext until
   the first edit).
4. Point products at the server (product → Server tab) and set the plan fields.

## Server config keys

| Key | Type | Notes |
|---|---|---|
| `url` | text, required, must be a URL | Base URL of the control plane, e.g. `http://10.0.0.1:8080` |
| `api_token` | password, required, **encrypted at rest** | **Admin-role** token (`ptx_…`). One admin token is used for everything: node/IP management and rotation resolution are admin-only on the control plane, and the admin role can also perform all billing actions. Issue via `POST /v1/tokens` (`role: "admin"`) or use the bootstrap token printed on first control-plane start. |

| `pool_prefix_v4` | number 8–32, default 24 | IPv4 addresses are grouped into pools (series) of this prefix length. |
| `pool_prefix_v6` | number 16–128, default 64 | Same for IPv6. |
| `alert_email` | text, optional | Comma-separated addresses for operational alerts (see *Alerts*). |
| `alert_webhook_url` | text, optional, URL | Discord / Slack incoming-webhook for the same alerts. |
| `low_stock_threshold` | number, min 0 | Alert when a plan has this many sellable units or fewer. 0 = off. |

"Test Connection" performs one authenticated `GET /v1/nodes`.

## Product (plan) fields

Defined by `getProductConfig()` — descriptor-driven, no secrets here:

| Key | Type | Default | Notes |
|---|---|---|---|
| `location` | select (live) | — (any) | Options = distinct node locations of this server, cached 60 s (`proxtree_locations_*`). On control-plane failure a warning placeholder is shown and the last known list is reused — the product page never 500s. |
| `ip_count` | number, min 1 | 1 | Number of **distinct IPs** the plan provisions. |
| `instances_per_ip` | number, 1–100 | 1 | Proxy instances (**ports**) bound on *each* of those IPs. `ip_count=1, instances_per_ip=3` = three proxies sharing one IP on three ports. Total instances = `ip_count x instances_per_ip`. |
| `ip_mode` | select | `any` | **IP type.** `any` = shared capacity is used first and a dedicated IP only when shared is full (keeps exclusive IPs free for plans that require them). `dedicated` = every customer gets an exclusive IP, one instance per IP, never shared. `oversell` = shared IPs only, never consuming a dedicated one. |
| `protocol_socks5` / `protocol_socks4` / `protocol_http` | checkbox | socks5 + http | Protocols enabled on every instance. |
| `allow_ip_choice` | checkbox | off | **Customer chooses the IP at checkout** (2.6.3). Lists free IPs on the order form (IP Count must be 1; honours location, IP Pool and IP Type). Requested as `ip_pool` `<ip>/32`, so it only appears when the control plane honours the `ip_pool` filter. Falls back to automatic selection (plus an admin alert) if the IP was taken in the meantime. |
| `allow_node_choice` | checkbox | off | **Customer chooses the node at checkout** (2.6.4). Lists online nodes that still have free IPs (with the free count) on the order form (IP Count must be 1; honours location, IP Pool and IP Type). A random free IP on the chosen node is requested as `ip_pool` `<ip>/32` when the control plane honours the `ip_pool` filter; without that filter (2.6.11) the node is requested through its location, so only nodes that are alone in their location are listed. Falls back to automatic selection (plus an admin alert) if the node has no free IP left. Node display names: ProxTree → Nodes → Rename. |
| `ip_pool` | select (live from the control plane) | any | Sell only IPs from this series (CIDR). See *IP pools*. |
| `rotation_policy` | select | `manual` | `manual` = admin approves each request; `auto` = a customer request is accepted immediately; `disabled` = the rotation button is hidden and requests are refused. |
| `rotation_cooldown_hours` | number, min 0 | 0 | Minimum hours between two rotation requests for the same proxy. 0 = none. |
| `rotation_monthly_limit` | number, min 0 | 0 | Max rotation requests per proxy in any rolling 30 days. 0 = unlimited. |
| `protocols` | legacy | — | Plans saved before 1.0.4 stored a JSON array here; it is still honoured when no `protocol_*` checkbox is set. |
| `max_conns` | number, min 0 | 0 | Simultaneous connections per instance. 0 = unlimited. |
| `new_conn_rate` | number, min 0 | 0 | New connections/second per instance. 0 = unlimited. |

## Lifecycle mapping

| Paymenter | Control plane |
|---|---|
| First invoice paid / free checkout (`createServer`) | Availability pre-check, then `POST /v1/proxies` with `Idempotency-Key: service-<id>-create-<nonce>` (a per-attempt ULID stored on the service, so retries dedupe but a re-create after terminate does not collide) and `external_ref: paymenter-service-<id>`; absolute `expires_at` from `service.expires_at` (`duration_seconds` = 30 days when unset; `ReconcileJob` then keeps such instances alive). Re-running throws `Server already exists`; orphans left by a half-finished attempt are adopted. |
| Suspend | `POST /v1/proxies/{id}/suspend` for every instance (409/404 tolerated). No-op (logged) when nothing is stored. Every suspend/resume/delete call carries a fresh idempotency key, so a later suspend after a resume is never deduplicated away. |
| Unsuspend | `POST …/extend` to the current `expires_at` first, then `POST …/resume` (covers renewal-while-suspended; resume past expiry is refused by the CP). |
| Terminate | `DELETE /v1/proxies/{id}` for every instance (404 = success), then all `proxtree_*` service properties are deleted so re-create works. With nothing stored (never provisioned / failed half-way) it deletes any orphans filed under the service's `external_ref` and cleans up instead of failing. |
| Renewal (`Invoice\Paid` — core never calls the extension on renewal) | `ExtendOnInvoicePaid` listener dispatches `SyncExpiryJob` (unique per service, tries 5, backoff 30 s/2 m/10 m/30 m) which `POST …/extend`s every instance to the new `expires_at`. |

All failures throw — a throw lands in Admin → Failed Jobs with retry, which is
Paymenter's failed-fulfillment surface (`return false` is **not** a failure).

## Service properties (admin-visible, never client-visible)

- `proxtree_instances` — the full instance array (ids, ip, port, protocols,
  username, password, expires_at, limits), **encrypted at rest** (`enc:` prefix,
  Laravel `Crypt`, i.e. tied to `APP_KEY`). Canonical remote-id store.
- `proxtree_ip`, `proxtree_port`, `proxtree_username`, `proxtree_password`
  (encrypted), `proxtree_protocols` — flat convenience copies of instance[0].
- `proxtree_ref_<instance-id>` — one row per instance pointing at its service,
  the indexed lookup used by the rotations page and `MonitorJob`.
- `proxtree_rotation_log` — rotation request timestamps (cooldown / limit).

## `new_server_created` email template keys

Server setting **E-mail proxy credentials** (`email_credentials`, default on): when
off, the mail lists only `ip:port` and the dashboard link; username/password are
not sent (template data `proxtree_show_credentials` = false).

`createServer` returns (merged into the notification template data). All keys
are `proxtree_`-prefixed so they cannot collide with another extension's
template data:

| Key | Content |
|---|---|
| `proxtree_ip` / `proxtree_port` | First instance binding |
| `proxtree_ports` | All ports, comma-separated |
| `proxtree_username` / `proxtree_password` | First instance credentials (plaintext — the CP only returns them at creation/reset) |
| `proxtree_protocols` | e.g. `socks5, http` |
| `proxtree_expires_at` | RFC 3339 expiry of the first instance |
| `proxtree_instances` | Full instance array (per-instance `ip`, `port`, `username`, `password`, …) |
| `proxtree_show_credentials` | `true` unless credentials are disabled by the server setting |
| `proxtree_dashboard_url` | URL of the client dashboard (route `proxtree.services.index`) |

The stock `new_server_created` template only prints the service name, so on
server-row creation/save the addon appends a one-time, marker-guarded
"Proxy connection details" block to it (`EmailTemplateEnsurer`) that renders
every instance's binding and credentials. The block carries a version marker; on upgrade the addon replaces an older
block in place. If you customized the template and removed the block, re-save
the ProxTree server row or add the keys yourself.

## Client dashboard

Route `GET /proxtree/services/{service}` (name `proxtree.services.index`,
`web`+`auth`, ownership re-checked in `mount` — others' services render 404).
Linked from the native service page via a "Manage Proxy" button
(`getActions()`, active services only).

- Per instance: `ip:port` with copy, protocol badges that copy ready-to-use
  URIs (`socks5://user:pass@ip:port`), username/password with reveal/copy,
  live uptime/connections/bandwidth (`GET /v1/proxies/{id}/status`, cached
  15 s, `wire:poll.15s` with skipRender discipline, graceful "status
  unavailable" chip when the agent is offline), expiry.
- Actions reflect only confirmed CP responses (no optimistic updates; buttons
  disabled while in flight): **Reset credentials** (confirm dialog; old login
  dies the moment the CP returns 200) and **Request IP rotation** (optional
  reason; 409 → "already pending" toast; pending chip + poll; when the request
  resolves, the stored binding is re-synced from the CP and the card shows the
  new IP — or a "closed without IP change" notice).

## Admin pages

Discovered automatically under `Admin/Pages` (navigation group **Extensions**):

- **ProxTree Nodes** (`admin.proxtree.view`) — server selector when multiple
  ProxTree servers exist; node cards with live status/last heartbeat; add-node
  form (token shown once in a dismissible banner + heartbeat hint); per-node
  expandable IP manager (add address/CIDR, dedicated/oversell, max_instances,
  edit mode/cap, delete). Mutations require `admin.proxtree.manage`
  (`Gate::authorize('has-permission', …)`); every mutation re-fetches from the
  CP; 409 in-use errors surface as notifications.
- **ProxTree Proxies** (`admin.proxtree.view`) — every proxy with state, owning
  service and expiry; search + running/stopped filter; Start / Stop / Restart per
  proxy (`admin.proxtree.manage`). Stop = suspend, Start = resume, Restart = both.
  Customers get the same three buttons on their dashboard while the service is active.
- **ProxTree Rotations** (`admin.proxtree.view`) — pending queue with service
  linkage (resolved via stored properties), Accept/Deny/Ignore
  (`POST /v1/rotations/{id}/resolve`), outcome banner (new binding on accept,
  warning on `no_slots`), last-50 resolved table. Mutations require
  `admin.proxtree.manage`. **Assign IP…** (1.7.1) lets the admin pick any free IP on any node as the new binding (replacement is created on that exact IP, old one deleted; credentials regenerate; requires `ip_pool` support on the control plane).

## Permissions

Registered via both `permissions` and `api.permissions` hooks:

- **Customers & expiry/price** (2.6.6): ProxTree → Dashboard → Customers. Tap a customer to see their plans (price, expiry, proxies) and use **Edit expiry & price** (quick extend, expiry date, renewal price of that one service). Needs `admin.proxtree.manage`.
- **ProxTree Settings** (2.6.9, `admin.proxtree.view` to open, `admin.proxtree.manage` to save) — per ProxTree server: *Default expiry time* (HH:MM a new expiry starts at in Edit expiry & price), *"Expires soon" warning days*, *customers listed before "Show more"*, and the checkout pickers: show the free IP count next to each node, hide nodes with fewer free IPs than N, most IPs listed in the IP picker. Stored in table `proxtree_settings` (migration `2026_11_15_000002`); every missing value falls back to its default.
- `admin.proxtree.view` — view nodes and rotations pages.
- `admin.proxtree.manage` — create/delete nodes, add/edit/delete IPs, resolve rotations.

Permission denials render 404 by design (core `denyAsNotFound` doctrine).

## Stock gating & sync

- `CartItem\Creating` (add-to-cart): availability check per unique plan config,
  cached 30 s (`proxtree_avail_*`); out of stock → error toast. **Fails open**
  on CP network errors (warning logged).
- `Order\Creating` (inside the checkout DB transaction): same check,
  authoritative — **fails closed**: CP unreachable → `DisplayException`
  ("Proxy service temporarily unavailable…") rolls the transaction back.
- `SyncStockJob` (every 5 min): sellable units = `floor(best_node_free_slots /
  ip_count)` per product → `product->stock`, computed from the control plane's
  shaped capacity (`best_node_free_bundles`) so a plan needing 3 ports on one IP
  is not counted against a node that only has 3 slots spread over 3 IPs. This drives storefront badges,
  hides add-to-cart at 0, and arms the native `lockForUpdate` checkout check.
  Only drift is logged.

## Reconciliation

`ReconcileJob` (every 10 min, time-budgeted, chunks of 50 services): one list
call per service (`GET /v1/proxies?external_ref=…`). A stored instance missing
from the answer → `Log::error` + admin alert (**never** auto-reprovisioned — an
admin investigates); expiry drifted > 5 min from `service.expires_at` →
re-extended inline; a service with **no** expiry in Paymenter (one-time plan) is
extended by 30 days whenever its instance has less than 7 days left. The job is
resumable: when the time budget runs out the next run continues after the last
service handled, so a slow control plane cannot starve the end of the list.

## Cron / queue requirements

- Scheduler (`schedule:run` cron) must be active: it dispatches
  `SyncStockJob` (every 5 min), `MonitorJob` (every 5 min) and `ReconcileJob`
  (every 10 min), all `withoutOverlapping`.
- A queue worker (`queue:work`, `default` queue) must run: provisioning,
  lifecycle jobs, and both sync jobs are queued. `SyncExpiryJob` retries with
  backoff and ends in Failed Jobs (with a masked `Log::error`) if the CP stays
  unreachable.

## Concurrency and resilience

- Credential resets and dashboard syncs re-read the stored instances **under a
  per-service cache lock** before writing, so a reset can no longer be overwritten
  by a stale sync (needs a cache store with lock support: file, redis, database,
  memcached; without one it degrades to unlocked).
- Storefront availability checks use a 4 s timeout and a 20 s circuit breaker
  after a transport failure; reads retry once on a dropped connection; connect
  timeout 3 s.
- Customers are limited to 5 credential resets and 10 rotation requests per 10
  minutes per service.
- The node page warns when the control plane URL is plain `http://` to a public
  address (the admin token would travel unencrypted).

## Storefront debounce design (compatibility note)

60 s locations cache on the product form · 30 s availability cache for gating ·
5-min stock sync · 15 s dashboard status poll · all CP calls `timeout(10)` over
the `Http` facade with Bearer auth; exception messages carry the CP error
code/message only — never the token or credential-bearing bodies.


## IP mode and capacity (read this before selling "dedicated IP" plans)

- **Dedicated = exclusive.** One instance per IP. A dedicated plan is never
  served by a shared IP, and a shared plan never consumes a dedicated IP.
- **One dedicated sale consumes one whole IP.** To sell N dedicated plans at
  once you need N real IPs on the node. With a single IP you can sell either
  one dedicated plan *or* many shared plans — not both.
- `any` prefers shared capacity, so dedicated IPs stay available for the plans
  that explicitly ask for them.

### "Registered but not on the server" IPs are never sold

Every heartbeat the agent reports which IPs exist on its interfaces. A
registered IP that is missing from that report is **excluded from stock** — a
proxy bound to an address the host does not own can never send traffic, so
selling it would hand the customer a dead proxy.

- The admin **ProxTree Nodes** page warns when a node has such IPs and marks the
  offending rows ("not on server").
- `POST /v1/availability/check` returns them in `detail.unreported_ips`, plus a
  `detail.hint` explaining a negative answer, and the storefront's
  out-of-stock message says so too.

To make such an IP sellable it must be configured on the host (an interface
alias), after which the agent reports it on the next heartbeat. Network
interfaces are the source of truth, so the platform never guesses.


## Export proxy list (client dashboard)

Above the instance cards the customer can download **all** proxies of the
service (active services only; read fresh from the database on the server):

| Button | Format |
|---|---|
| ip:port:user:pass (.txt) | one `ip:port:username:password` per line |
| URI list (.txt) | `socks5://user:pass@ip:port` (first of socks5 / http / socks4 the instance supports; credentials URL-encoded, IPv6 bracketed) |
| CSV | `ip,port,username,password,protocols,expires_at` |

## Alerts (admin)

Configured on the ProxTree server row (`alert_email`, `alert_webhook_url`,
`low_stock_threshold`). Every alert is de-duplicated with a cache key, so a
standing condition does not re-alert on every scheduler tick. Delivery is
best-effort and can never fail a job.

| Alert | Source | Repeat |
|---|---|---|
| Node not `online` / node recovered | `MonitorJob` (5 min) | every 6 h while down; once on recovery |
| New pending IP-rotation request | `MonitorJob` | once per request |
| Instance missing on the control plane (drift) | `ReconcileJob` (10 min) | every 24 h per instance |
| Low stock / out of stock | `SyncStockJob` (5 min) | every 12 h per plan and state |

If neither an e-mail nor a webhook is configured the alert is only written to
the log.

## IP rotation policy and customer e-mails

Per plan: `rotation_policy` (`manual` / `auto` / `disabled`),
`rotation_cooldown_hours`, `rotation_monthly_limit` (rolling 30 days, counted
per proxy from a `proxtree_rotation_log` service property). The dashboard hides
the button on `disabled` plans and shows the reason (cooldown / limit) instead
of the button when a request is not allowed.

- `auto`: the request is filed and accepted in the same click; the card shows
  the new IP at once. If the accept fails the request stays pending and
  `MonitorJob` retries it, then alerts an admin.
- When any rotation is resolved (accepted, denied, "no free IP"), the customer
  gets a plain-text e-mail once (`MonitorJob`). On its first run the job only
  marks existing history as seen, so enabling this never mails customers about
  old requests.

## Not included in 1.4.0 (needs control-plane or core support)

Bandwidth quotas / speed limits, IP-whitelist authentication, usage-history
graphs, control-plane webhooks, per-node stock summing, plan upgrades and
customer-selectable checkout options all need new control-plane endpoints or
Paymenter core hooks that this addon cannot assume.


## Upgrading to 1.4.1

Copy the new files over the old ones and run `composer dump-autoload`. Stored
credentials are encrypted automatically — by the `upgraded()` hook on a zip
upgrade, or by `MonitorJob` on its first run after a file copy — and the e-mail
template block is refreshed. Nothing to do manually. Keep `APP_KEY` safe: the
stored credentials can only be decrypted with it.


## IP pools (series)

An IP's **pool** is the network it falls in at the configured prefix: `/24` for
IPv4 and `/64` for IPv6 by default (server settings `pool_prefix_v4` /
`pool_prefix_v6`), e.g. `103.21.4.0/24`.

**Admin → ProxTree Nodes (IP manager).** IPs are sorted numerically
(`10.0.0.9` before `10.0.0.10`; IPv4 before IPv6) and grouped under a header per
pool showing the number of IPs and how many are oversell / dedicated. The
control plane does not report per-IP usage, so no free/used count is shown.

**Customer choice.** Each plan has an **IP Pool (series)** field (dropdown filled
live from the control plane, one entry per pool with its locations and IP count).
Create one product per pool and the customer picks the pool by picking the
product; the product page then offers exactly that pool's stock. A true
"choose a pool at checkout" selector needs a Paymenter core checkout hook and is
not part of this addon.

**Control-plane contract.** For a plan with a pool, the addon adds
`"ip_pool": "<CIDR>"` to `POST /v1/availability/check` and `POST /v1/proxies`.
The control plane must implement that filter. As a safeguard the addon verifies
every IP returned by `POST /v1/proxies` against the CIDR; if any is outside it
deletes what was just created, resets the create nonce, and fails the order with
an explicit message and an admin alert — a customer is never given an IP from a
different series. Leave the pool on *any* until your control plane supports it.

Customers' proxy lists (dashboard and exports) are sorted by IP, then port.


## Upgrading to 1.7.0 from 1.6.2

1. Copy the new `ProxTree/` over `extensions/Servers/ProxTree/` (nothing is removed), run `composer dump-autoload`.
2. Create the tables (also attempted automatically by the zip-upgrade hook):
   `php artisan migrate --path=extensions/Servers/ProxTree/database/migrations --force`
   The migration is additive and skips tables that exist. Until it has run, the audit/health/error features silently do nothing and the new pages show a notice; all 1.6.2 behaviour continues.
3. Re-save the ProxTree server row to see the new settings `node_failure_threshold` and `maintenance_mode` (defaults apply otherwise).
4. Scheduler and queue worker requirements are unchanged; no new scheduled job was added.

New admin pages (Extensions menu): ProxTree Dashboard, ProxTree IP Import (needs `admin.proxtree.manage`), ProxTree Audit & Errors.

Rollback: restore the 1.6.2 files. The 3 new tables are inert for 1.6.2 and may be left in place, or dropped with `php artisan migrate:rollback --path=extensions/Servers/ProxTree/database/migrations --realpath --force` (deletes the audit history).

### Requires control-plane / node-agent / Paymenter-core work (not implemented)

IP health probes and per-IP states (the API exposes no health or free/reserved data), CPU/RAM/disk, bandwidth and latency history, node failover (no move-IP API), scheduled rotation (needs an approved policy on top of `/v1/rotations`), customer-selectable series at checkout (core hook).


### 1.7.0 new settings and requirements (second batch)

Server settings: `webhook_urls`, `webhook_secret`, `report_frequency` (off by default), `expiry_reminders` (off by default), `node_failure_threshold`, `maintenance_mode`. Re-save the ProxTree server row to see them.
Scheduler: two new daily jobs (HealthReportJob, ExpiryReminderJob) use the existing `schedule:run` cron and queue worker; nothing else to configure.
Webhook verification: compute `sha256=` + HMAC-SHA256(secret, timestamp + "." + raw body) and compare with `X-ProxTree-Signature`; reject old `X-ProxTree-Timestamp` values.
New admin page: ProxTree Orphans (view = `admin.proxtree.view`, delete = `admin.proxtree.manage`).
