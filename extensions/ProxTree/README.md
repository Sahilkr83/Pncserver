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
| `protocols` | multi-select, required, stored as array | `socks5`, `http` | `socks5` / `socks4` / `http`. |
| `max_conns` | number, min 0 | 0 | Simultaneous connections per instance. 0 = unlimited. |
| `new_conn_rate` | number, min 0 | 0 | New connections/second per instance. 0 = unlimited. |

## Lifecycle mapping

| Paymenter | Control plane |
|---|---|
| First invoice paid / free checkout (`createServer`) | Availability pre-check, then `POST /v1/proxies` with `Idempotency-Key: service-<id>-create-v1` and `external_ref: paymenter-service-<id>`; `duration_seconds` from `service.expires_at` (30 days when unset). Re-running throws `Server already exists`. |
| Suspend | `POST /v1/proxies/{id}/suspend` for every instance (409/404 tolerated). |
| Unsuspend | `POST …/extend` to the current `expires_at` first, then `POST …/resume` (covers renewal-while-suspended; resume past expiry is refused by the CP). |
| Terminate | `DELETE /v1/proxies/{id}` for every instance (404 = success), then all `proxtree_*` service properties are deleted so re-create works. |
| Renewal (`Invoice\Paid` — core never calls the extension on renewal) | `ExtendOnInvoicePaid` listener dispatches `SyncExpiryJob` (unique per service, tries 5, backoff 30 s/2 m/10 m/30 m) which `POST …/extend`s every instance to the new `expires_at`. |

All failures throw — a throw lands in Admin → Failed Jobs with retry, which is
Paymenter's failed-fulfillment surface (`return false` is **not** a failure).

## Service properties (admin-visible, never client-visible)

- `proxtree_instances` — JSON of the full instance array (ids, ip, port,
  protocols, username, password, expires_at, limits). Canonical remote-id store.
- `proxtree_ip`, `proxtree_port`, `proxtree_username`, `proxtree_password`,
  `proxtree_protocols` — flat convenience copies of instance[0].

## `new_server_created` email template keys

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
| `proxtree_dashboard_url` | URL of the client dashboard (route `proxtree.services.index`) |

The stock `new_server_created` template only prints the service name, so on
server-row creation/save the addon appends a one-time, marker-guarded
"Proxy connection details" block to it (`EmailTemplateEnsurer`) that renders
every instance's binding and credentials. If you customized the template and
removed the block, re-save the ProxTree server row or add the keys yourself.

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
- **ProxTree Rotations** (`admin.proxtree.view`) — pending queue with service
  linkage (resolved via stored properties), Accept/Deny/Ignore
  (`POST /v1/rotations/{id}/resolve`), outcome banner (new binding on accept,
  warning on `no_slots`), last-50 resolved table. Mutations require
  `admin.proxtree.manage`.

## Permissions

Registered via both `permissions` and `api.permissions` hooks:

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

`ReconcileJob` (every 10 min, time-budgeted, chunks of 50 services): active
services whose stored instance returns 404 from the CP → `Log::error` drift
(**never** auto-reprovisioned — an admin investigates); expiry drifted > 5 min
from `service.expires_at` → re-extended inline.

## Cron / queue requirements

- Scheduler (`schedule:run` cron) must be active: it dispatches
  `SyncStockJob` (every 5 min) and `ReconcileJob` (every 10 min), both
  `withoutOverlapping`.
- A queue worker (`queue:work`, `default` queue) must run: provisioning,
  lifecycle jobs, and both sync jobs are queued. `SyncExpiryJob` retries with
  backoff and ends in Failed Jobs (with a masked `Log::error`) if the CP stays
  unreachable.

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
