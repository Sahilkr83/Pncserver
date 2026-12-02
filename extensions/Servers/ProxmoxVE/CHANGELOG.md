# Changelog

## 1.3.9 — Settings & Requests page 500 hotfix

**Fixed**

- **Proxmox VE Settings page 500** — replaced the non-existent `x-filament-panels::form` blade component with the standard `{{ $this->form }}` rendering used by Paymenter's own settings page.
- **IP rotation Requests page 500** — fixed the `BulkAction` class import (`Filament\Tables\Actions\BulkAction` → `Filament\Actions\BulkAction`).

## 1.3.8 — Orphan VM discovery/transfer, admin console privacy, bulk IP/MAC ops

**Added**

- **Orphan VM discovery** — new **Discover orphans** action on Proxmox VE → Managed Servers scans every active cluster for QEMU VMs not tracked by the extension and imports them.
- **Assigned / Orphan tabs** — Managed Servers list now has tabs separating owned services from orphan VMs.
- **Ownership transfer** — orphan servers get a **Transfer ownership** row action that creates a Service for a selected customer + product.
- **Admin console privacy toggle** — customers can block admins from opening their server console/VNC from the admin panel (Settings page privacy card).
- **Admin chromeless console** — new `/admin/proxmoxve-servers/{server}/console` route opens noVNC for admins, respecting the privacy toggle.
- **Bulk IP/MAC operations** — IP pool address manager now supports bulk Set MAC, Clear MAC, Reserve, and Unreserve.

**Changed**

- `ext_proxmoxve_servers.service_id` is now nullable to support orphan servers.
- Locked `service` and `server` Livewire properties on the client base component.
- Active tab text is forced white in dark mode.

## 1.3.7 — Configurable rate limits & Proxmox VE Settings tab

**Added**

- **Proxmox VE Settings admin page** — new tab under the Proxmox VE group (navigates to `/admin/proxmoxve-settings`) where admins can customize rate limits.
- **Settings storage** — new `ext_proxmoxve_settings` key/value table with defaults seeded on install/upgrade.
- **Configurable rate limits** — all customer-facing mutating actions now read their per-action max-attempts and decay seconds from settings. Defaults are preserved until an admin changes them.
  - General actions
  - Console
  - IP rotation request / cancel
  - Settings hostname / onboot

**Changed**

- `ThrottlesActions` now resolves limits from `Setting::get()` with sensible fallbacks.

## 1.3.6 — Admin dashboard widgets, bulk rotation picker & hardening

**Added**

- **Admin overview widgets** — Proxmox VE admin overview now shows a second row with:
  - **IP pool usage** per cluster (free/total bars).
  - **Recent tasks** list with status chips and server links.
- **Per-request replacement IP picker** — bulk IP rotation approval now asks for a source pool and then shows one searchable select per requested IP, preventing duplicate or missing selections.

**Changed / hardened**

- Admin bulk actions for rotation requests now use the proper `BulkAction` class.
- Base Livewire client component locks `service` and `server` properties so the frontend cannot swap the managed service/server during a session.
- Minor UI spacing and color consistency tweaks on the admin overview page.

## 1.3.5 — IP rotation link fix & console popup fallback

**Fixed**

- **Multi-IP rotation deep-link** — the overview "Rotate selected" button can now carry more than one IP through to the Settings page.
- **Console "Open in window"** — changed to a real anchor link so right-click / middle-click / popup-blocker fallback opens the chromeless console popup route instead of the full page.

## 1.3.4 — IP rotation requests, dark-mode UI polish & admin approvals

**Added**

- **IP rotation requests** — customers can request a new IP for one or more assigned addresses from the server Settings page; each request is tracked per-IP with `pending` / `approved` / `denied` / `cancelled` status.
- **Admin approval workflow** — new **Requests** tab in the Proxmox VE admin group lists all rotation requests; approve a request by picking a source pool and a free replacement IP, or deny it with an optional note. Bulk approve/deny is supported, with same-cluster and free-IP guards.
- **Overview rotate shortcut** — the IP address list on the server overview shows checkboxes and a **Rotate selected** button that jumps to Settings with the chosen IPs pre-selected.
- **Withdraw request** — customers can cancel a pending rotation request from the Settings history list.

**Changed**

- **Dark-mode text contrast** — action buttons, tabs, card titles and status text now keep readable white text in dark mode instead of inheriting low-contrast shades.
- **Resource usage bars** — CPU, memory and disk now show colored progress bars: green under 60%, yellow 60–85%, red above 85%.
- **Specifications density** — tighter grid with more details including total vCPU with socket count, CPU model and NIC rate.
- **Icon spacing** — card and list icons no longer sit edge-to-edge.

## 1.3.3 — audit, access & stability

**Fixed**

- **Staff access to client area** — Livewire client pages now respect `ServicePolicy::view`,
  so admins/staff with `admin.services.view` can open a customer's server management pages
  without hitting a 404.
- **File ownership** — root-owned files created during earlier installs are normalized back
  to the runtime user so future updates and uploads don't fail.

**Security / hardening**

- **Backend audit** — reviewed `VmService`, `ProvisioningService`, `IpPoolMigrationService`,
  `OvhApiClient`, `OvhOrderService`, `OvhVmacService`, `OvhIpSyncService`, `FirewallService`,
  `SnapshotService`, `BackupService`, `ClusterService`, `MetricsService`, `ConsoleService`,
  `ProxmoxApiClient` and the auth/policy layer. No unauthenticated paths or raw user input
  in API endpoints were found; all actions use bounded polling, idempotent guards, and
  rate-limited Filament/Livewire handlers.

**Verified**

- IPv6 pools, per-IP MAC addresses, pool migration UI, product node pinning, IP-availability
  gate, and native Proxmox snapshots are all present and wired end-to-end.

## 1.3.2 — UI refinement, console flow & admin redirect

**Fixed**

- **Admin overview URL** — `/admin/proxmoxve` now 301-redirects to the real Filament page at `/admin/proxmox-overview`.
- **Console tab navigation** — the Console tab now navigates in-page like every other tab; the in-page console still offers an "Open in window" popup.
- **Console popup rendering** — ensured the `/console/popup` route renders the dedicated chromeless shell after cache reloads.

**Changed**

- **Sleeker cards** — removed heavy outer borders, softened shadows, and added subtle gradients for a cleaner dark/light look.
- **Solid power buttons** — Start/Shutdown/Reboot/Reset/Stop now use filled, shadowed state colors instead of outline styles.
- **Resource bars** — thinner, smoother bars with a subtle gradient highlight.
- **Copy/spec fields** — flatter, hover-aware surfaces without hard outlines.

## 1.2.0 — IP management, product controls & UI polish

**Added**

- **IP pool subnet validation** — single-address and range adds now reject IPs outside the
  pool's subnet (derived from gateway + netmask, or first existing address).
- **Optional MAC per IP** — admins can store a virtual MAC on any pool address; it is
  normalized to `AA:BB:CC:DD:EE:FF` and injected into `net0` during provisioning.
- **Pool-to-pool migration** — move all assigned addresses from one pool to another in the
  same cluster. Preserves MAC/rDNS/notes, updates `server->ips`, and pushes new cloud-init
  `net0`/`ipconfig0` to Proxmox so guests pick up the new network on next boot/reinstall.
- **Product node pinning** — a product can now force provisioning onto a specific node
  instead of using the cluster placement strategy.
- **IP availability gate** — new product toggle `prevent_purchase_if_no_ips` (default OFF).
  When ON, checkout/provisioning fails early with a customer-readable error if the pools
  don't have enough free IPv4/IPv6 left.
- **Admin bulk actions** — bulk power (start/shutdown/reboot/stop) and bulk terminate on
  the Managed Servers list, with confirmation and per-server error reporting.
- **Test all clusters** — header action on the Proxmox VE Overview dashboard that pings
  every active cluster and reports reachability/version.
- **Client quick-copy cards** — SSH command, primary IP, and hostname one-click copy on
  the Overview page.
- **Usage sparklines** — tiny 24h CPU + memory sparklines inline on the Overview usage
  bars (cached RRD data, ApexCharts).

**Changed**

- **Theme-aware UI** — introduced `pve-card`, `pve-icon-badge`, `pve-section-header`,
  `pve-fade-up`, `pve-stagger`, `pve-pulse`, `pve-progress-fill`, `pve-shimmer`,
  `pve-skeleton` classes. All colors derive from Paymenter's CSS variables so custom
  themes still work.
- **Softer borders** — replaced harsh `border-neutral`/`ring-neutral` with subtle
  `border-base/5` and `border-base/10` across the client area.
- **Console popup** — the Console tab and header button now open a standalone noVNC page
  in a new tab instead of an inline iframe.
- **Policy compatibility** — `update()`/`delete()` model argument made optional and
  `updateAny()` added so Filament bulk actions authorize correctly.

**Fixed**

- **Missing Remix icons** — `flash-line` and `list-checks-line` replaced with valid icons.
- **Console shell component** — moved to `resources/views/components/` so
  `<x-proxmoxve::console-shell>` resolves.
- **Console ticket exception flow** — `connect()` now returns after a ticket failure
  instead of dispatching with an undefined session.
- **Extension upload** — core `UploadExtensionService` now uses `File::moveDirectory()`
  instead of `rename()`, fixing cross-filesystem uploads.

**Tests**: 54 extension tests passing (448 assertions).

## 1.1.0 — OVH integration

**Added**

- **OVH accounts** (`OvhAccount` model + admin resource, own permission keys
  `admin.proxmoxve.ovhAccounts.*`): regional endpoint (OVH/Kimsufi/So you Start, EU/CA/US),
  encrypted application key/secret + consumer key, test-credentials and check-payment-method
  actions, purchase history relation manager.
- **OVH API client** (`OvhApiClient`): signed requests (AK/AS/CK, server-time drift
  correction), bounded task polling, `OvhApiException` with HTTP status / error class /
  query id.
- **Node OVH binding**: OVH account + exact dedicated-server service name per node;
  **Sync from OVH** imports routed failover IPs (with their vMACs) into the node-bound pool.
- **Node-bound IP pools**: a pool can be restricted to one node; OVH nodes drain node-bound
  pools before cluster-wide ones, and other nodes never allocate from them.
- **Virtual MAC management** (`OvhVmacService`): vMAC created/adopted per assigned IPv4 and
  injected into `net0` at provisioning; released on unassign/terminate (best-effort, never
  blocks teardown).
- **Reverse DNS**: customers set/remove rDNS on OVH-managed addresses from the Network tab,
  gated by the new per-cluster `rdns` feature toggle — **default OFF** (explicit opt-in).
- **Auto-purchase** (`OvhOrderService`, opt-in per account): when an OVH node runs out of
  IPv4, provisioning orders a failover IP through the order cart flow (cart → assign → offer
  → item → checkout with the default payment mean → delivery poll → move to node), records an
  `OvhPurchase` row and emails the admin on every outcome. Hard guards: daily cap (failed
  attempts included), valid default payment mean required, manual-contract orders abort
  safely, post-order failures flagged for manual reconciliation.

**Schema**: migrations 000009–000013 (`ext_proxmoxve_ovh_accounts`, `ext_proxmoxve_ovh_purchases`,
`nodes.ovh_account_id`/`ovh_service_name`, `ip_pools.node_id`, `ip_addresses.mac`/`rdns`/`ovh_managed`).

**Tests**: 23 new (OVH backend + OVH UI) — 54 extension tests total, full project suite at 111.

## 1.0.0 — initial release

Proxmox VE QEMU provisioning (template full-clones, cloud-init, IP pools with anti-spoof),
admin resources (clusters/nodes/templates/pools/servers), client area (overview, graphs,
console, backups, snapshots, network, firewall, reinstall, settings, tasks), per-cluster
client-area feature toggles.
