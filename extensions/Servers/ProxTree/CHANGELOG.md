# Changelog

## 3.9.2 — Status details shows the control plane's own stock check (UNTESTED: built without a PHP runtime / browser)

Added
- Nodes > Status details now asks the control plane (read-only, same call as checkout) whether 1 / 2 / 5 / 10 / 20 dedicated IPs are available in the node's location, so you can see how many IPs it really thinks are free when the panel says Free but checkout says out of stock.

## 3.9.1 — Fix false "Some live proxies could not be matched to an IP" warning (UNTESTED: built without a PHP runtime / browser)

Fixed
- The warning compared the control plane's own node counter (e.g. 134) with the proxies matched to IPs (e.g. 108). That counter can be stale (it also counts expired proxies that are not deleted yet), so the warning showed even though the proxy list was complete. The warning now appears only when the proxy list itself has live proxies on this node that match none of its IPs, or proxies without any IP. The node counter is still shown in Status details.

## 3.9.0 — Proxy deletion follows Paymenter: expiry = suspend, delete after the grace days (UNTESTED: built without a PHP runtime / browser)

Changed
- The control plane used to get the service's expiry date as the proxy's own expiry, so it deleted the proxy and freed the IP on the due date while Paymenter only suspended the service and cancelled it days later. It now gets the expiry date PLUS the new setting "Keep proxy after expiry (days)" (Settings → Expiry & price, default 2 = your Paymenter "cancel after suspension" days). Applies to new proxies, renewals / extends, Edit expiry & price, and the start / restart paths. Existing proxies pick the new date up on their next renewal or the next time you save Edit expiry & price for them.
- Edit expiry & price syncs to the control plane whenever the proxy expiry (date + grace days) is still in the future.
- 0 days = the old behaviour (delete at the expiry date).

## 3.8.3 — Expired proxies free their IP in the panel too (UNTESTED: built without a PHP runtime / browser)

Fixed
- When a proxy reaches its expiry date the control plane frees its IP (and may sell it again), but the proxy record can stay in the list as "expired" and the Paymenter service stays "suspended" until it is cancelled (e.g. 2 days later). The panel kept counting that IP as Active / sold. A proxy now holds its IP only while it is not deleted / failed / expired and its expires_at is still in the future. Applies to Manage IPs (Free / Active, filter, tiles), the Dashboard free-IP list and the checkout "IPs free" picker, and to the sold-services count (a suspended service whose proxy has expired no longer blocks its IP). Suspended or stopped proxies that are not expired still hold their IP.

## 3.8.2 — Free / Active: live proxies decide, not the IP counter (UNTESTED: built without a PHP runtime / browser)

Fixed
- Manage IPs and the checkout "IPs free" picker took the control plane's per-IP counter (active_instances …) before the proxy list. If that counter is stale the control plane still hands the IP out while the panel shows it as Active. The live proxy list now decides whenever its proxies can be matched to IPs; the counter is only a fallback.
- Status details lists the IPs where the counter and the live proxies disagree.

## 3.8.1 — Free / Active counts follow the control plane (UNTESTED: built without a PHP runtime / browser)

Fixed
- An IP stayed "Active" (and missing from the Free count, the dashboard free list and the checkout "IPs free" picker) when a Paymenter service still stored a proxy that no longer exists on the control plane (deleted, expired or failed there), even though the control plane itself treated the IP as free and sold it. Stored proxies whose id is not live on the control plane are now ignored when counting sold IPs. Services whose stored proxy has no id, or an empty / unreachable control plane list, count as before.
- Manage IPs > Status details has a new line "Ignored as sold" listing those IPs and the service ids behind them, so stale services can be cleaned up.

## 3.8.0 — Reserve system removed (UNTESTED: built without a PHP runtime / browser)

Removed
- The whole IP reserve / unreserve system of 3.6.0 – 3.7.1 (Reserve and Unreserve buttons, bulk Reserve / Unreserve, the Reserved pill, the hold-proxy and parking methods). The All / Active / Free filter and the bulk Make dedicated / Make oversell / Delete stay.
- The table `proxtree_reserved_ips` is no longer used; it is left in the database (empty if you never reserved anything) and can be dropped by hand.
- If you reserved an IP with 3.7.1: unreserve it BEFORE updating, or switch it back to its old mode by hand (Make dedicated / Make oversell), and delete any proxy whose reference starts with `proxtree-reserved-` on the control plane.

## 3.7.1 — Reserve works without ip_pool support (UNTESTED: built without a PHP runtime / browser)

Changed
- When the control plane has no ip_pool filter, Reserve no longer refuses: it "parks" the IP in the IP mode that none of your plans sell (all plans dedicated -> the IP is switched to oversell with max 1, and the reverse), so the control plane's allocator never hands it out. Unreserve switches it back to its original mode. This needs every plan of the server to have a fixed IP Type (not "any") and all the same; otherwise Reserve says so and changes nothing.
- With ip_pool support the placeholder-proxy method of 3.6.0 is still used.
- The Dashboard "Oversell / Dedicated" counts include parked IPs under the parked mode.

## 3.7.0 — Manage IPs: bulk select and actions (UNTESTED: built without a PHP runtime / browser)

Added
- Every IP row has a checkbox. "Select all shown" ticks every IP the current search / All-Active-Free filter shows; "Clear" unticks.
- With IPs ticked a bar appears: Reserve, Unreserve, Make dedicated, Make oversell, Delete (each asks to confirm). IPs an action does not fit are skipped and counted (reserved ones for mode / delete, sold ones for Reserve, IPs already in that mode); nothing is forced. Oversell uses the Max instances value of the Add IPs form (10 if empty). Max 50 IPs per run, the rest stay ticked. A summary shows done / skipped / failed.
- Audit log: ip.bulk.<action>.

## 3.6.1 — Manage IPs: All / Active / Free filter (UNTESTED: built without a PHP runtime / browser)

Added
- Nodes > Manage IPs: three buttons next to Refresh. All = every IP, Active = sold IPs, Free = unsold IPs. They combine with the search box. Reserved IPs show under All only, and the Free tile no longer counts them. If usage of the IPs is unknown (error banner), the filter has no effect.

## 3.6.0 — Reserve (lock) IPs so they are not sold (UNTESTED: built without a PHP runtime / browser)

Added
- Nodes > Manage IPs: every FREE IP has a **Reserve** button (optional note). A reserved IP shows a "Reserved" pill and is never sold. The **Unreserve** button puts it back on sale. Sold IPs cannot be reserved; reserved IPs cannot be deleted until unreserved.
- How it works: the control plane has no reserved flag, so Reserve switches the IP to dedicated and creates one suspended placeholder ("hold") proxy on exactly that IP (external_ref `proxtree-reserved-<ip id>`, 10-year expiry). Unreserve deletes the hold and restores the IP's old mode / max instances. Needs a control plane that supports the ip_pool filter; otherwise Reserve refuses.
- Hold proxies are hidden from the proxy list, orphans and counts. Reserved IPs are left out of the checkout IP picker, Assign IP candidates and the Dashboard free-IP list.
- New table `proxtree_reserved_ips` (created by the addon migration; additive).
- Audit log: ip.reserve / ip.unreserve.

## 3.5.1 — Nodes > Manage IPs: "Add IPs" opens with an arrow (UNTESTED: built without a PHP runtime / browser)

Changed
- The "Add IPs" section now starts closed: its title is on the left and an arrow button on the right; the arrow opens the form (tabs, label, mode, max instances, Add button), same as the IP rows.

## 3.5.0 — Nodes > Manage IPs: compact IP list, Add IPs on top (UNTESTED: built without a PHP runtime / browser)

Changed
- Manage IPs now lists each IP as a small row: the IP on the left, its status (Active / Free) on the right and an arrow button. Tapping the arrow opens that IP's details (mode, max instances, label) and its action buttons (Make dedicated / Make oversell, Delete). Rows start closed.
- The "Add IPs" section moved above the IP list, so you no longer have to scroll down past all the IPs to add new ones.

## 3.0.3 — admin Dashboard: proxies missing under the customer's email for new series orders (UNTESTED: built without a PHP runtime / browser)

Fixed
- In Dashboard > Customers a customer's email showed but no proxies (IP:port) for orders on a newly added series / node. The list only used the control plane's live proxy list linked by instance reference; when that link or list entry was missing the service stayed empty. It now falls back to the proxies stored on the Paymenter service itself, so the row always shows its IP:port. The state comes from the live proxy when found, otherwise from the service status.

## 3.0.2 — wrong free IP count in the checkout picker (UNTESTED: built without a PHP runtime / browser)

Fixed
- The free IP count in "Choose your IP Series" (and the IP list) still showed too many IPs: IPs already sold in Paymenter were counted as free whenever the control plane did not report usage for them. Sold proxies from the Paymenter database now count as used, the same rule the admin dashboard uses for its free IPs, so both numbers agree. This also applies to the rotation IP list.

## 3.0.1 — "Choose your IP Series" shown as selectable options (UNTESTED: built without a PHP runtime / browser)

Changed
- The order-form field "Choose your IP Series" is now shown as selectable options (radio) instead of a dropdown. "Automatic (best available)" stays the default.

## 3.0.0 — node picker for multi-IP plans (D5, D10, D25 ...) (UNTESTED: built without a PHP runtime / browser)

Fixed
- **Choose your node at checkout** was hidden on every plan with IP Count above 1 (\"no picker: IP Count is 5 (must be 1)\" in the Checkout picker check). The node picker now works for those plans too: only nodes with at least *IP Count* free IPs are listed, and the node is requested through its location / `node_id` (an exact /32 pool cannot hold several IPs, so this path is used even when the control plane honours `ip_pool`). The IP picker still needs IP Count 1.
- *Checkout picker check* reports the new rule per product.
- The order-form field label \"Choose your node\" is now \"Choose your IP Series\".
- The free IP count shown next to a node was too high: it counted every IP record on the node, including IPs the control plane will not assign. Where a node is alone in its location, the number is now capped by the control plane's own free count for the plan (`best_node_free_bundles` / `best_node_free_slots`). Nodes that share a location keep the raw count.

## 2.6.12 — node picker still missing: read plan settings from the product, new "Checkout picker check" (UNTESTED: built without a PHP runtime / browser)

Fixed
- The checkout picker now reads *Customer chooses the node / IP* from the product itself (Paymenter may hand the settings over as rows instead of a key => value list, which made the option look OFF), talks to the **product's own server**, and uses plain validation rules (no closures, which Livewire cannot serialise).

Added
- **ProxTree → Settings → Checkout picker check** (button *Run check*): shows whether the control plane honours `ip_pool`, which nodes are online with free IPs, which can be chosen, and for every product of the server why the picker is or is not shown.

## 2.6.11 — fix: node picker did not show at checkout (UNTESTED: built without a PHP runtime / browser)

Fixed
- **Choose your node at checkout** was hidden whenever the control plane did not honour the `ip_pool` filter (control plane 1.3.1 does not), so the order form never showed it. The node picker now also works on such a control plane: the node is requested through its **location**. Because of that, a node is listed only when it is the **only node with free IPs in its location** (give each node its own location under ProxTree → Nodes). Nodes that share a location are not listed in this mode; a customer who still ends up on a shared-location node (e.g. the other one filled up meanwhile) gets automatic selection and you get an alert.
- With `ip_pool` support nothing changes: the node picker still pins a free IP on the node. The **IP picker** still needs `ip_pool` support and stays hidden without it.
- Checklist if the picker is still missing: product → Server tab → *Customer chooses the node at checkout* on, *IP Count* = 1, *Customer chooses the IP* off, the node online with free IPs and its own location.

## 2.6.10 — fix: Settings could not be saved with a single ProxTree server (UNTESTED: built without a PHP runtime / browser)

Fixed
- **ProxTree → Settings → Save** failed with "No ProxTree server selected." when there is only one ProxTree server: the server selector is hidden then, and a hidden field is not part of the form state. The page now remembers the server itself (a locked property), so saving works with one or many servers.

## 2.6.9 — ProxTree → Settings page (UNTESTED: built without a PHP runtime / browser)

Added
- New admin page **ProxTree → Settings** (permission `admin.proxtree.view` to open, `admin.proxtree.manage` to save; a server selector appears when there is more than one ProxTree server). Settings are kept per server in the new table `proxtree_settings` (migration `2026_11_15_000002`, additive; created automatically on the first save if you do not run migrations). Saves are audited as `settings.update`.
  - **Default expiry time** (moved here from the server row, where 2.6.8 had it; a value saved there is still used until this page saves one).
  - **"Expires soon" warning (days)** — the Dashboard's "expires in N d" mark was fixed at 7 days.
  - **Customers listed before "Show more"** — was fixed at 25.
  - **Checkout pickers:** show the free IP count next to each node (on by default), hide a node with fewer free IPs than N (default 1), most IPs listed in the IP picker (default 300).

Changed
- The *Default expiry time* field no longer appears on the ProxTree server row.

## 2.6.8 — default expiry time setting (UNTESTED: built without a PHP runtime / browser)

Added
- New server setting **Default expiry time** (24 h, `HH:MM`, empty = none; re-save the ProxTree server row to see it). In ProxTree → Dashboard → *Edit expiry & price* it is the time of day a **new** expiry starts at: a service that had no expiry (when you pick its first date) and a service whose expiry already passed and is extended with *Quick extend*. An expiry that already exists keeps its own time. The window's help text shows the default and the time zone.

## 2.6.7 — expiry date & time in "Edit expiry & price" (UNTESTED: built without a PHP runtime / browser)

Fixed
- The Dashboard window now sets the expiry **date and time** (it used a date only and stored it as 00:00, so even a price-only edit dropped the time of day and moved the expiry earlier, and the earlier time was pushed to the control plane). When the expiry is left unchanged (same minute) the stored value is not touched and nothing is re-synced. Quick extend keeps the time of day (from now when the expiry has already passed). The plan cards show the expiry with its time. The time zone is the application's (`app.timezone`).

## 2.6.6 — Dashboard: customers → plans → edit expiry & price (UNTESTED: built without a PHP runtime / browser)

Changed
- The **Expiry & price** button moved from ProxTree → Proxies (2.6.5) to **ProxTree → Dashboard**. The Proxies page is back to how it was in 2.6.2.
- The Dashboard's "Proxies by customer" is now **Customers**. Each customer row shows plans, proxies (running / stopped) and an "expires in N d" warning (7 days or less). **Tap a customer** to see their plans: plan name, service #, status, renewal price, expiry date (with days left), the proxies on it, **Edit expiry & price** (permission `admin.proxtree.manage`, audited as `service.billing`) and **Open service**.
- Plans are read from Paymenter, so a plan with no live proxy is listed and editable too; cancelled services are left out. Proxies that belong to no service stay under "(not linked to a service)". Search also finds plan names and service numbers.
- The edit window is the VirtPanel one: Quick extend (+7 days … +1 year), expiry date, renewal price. Only that service changes (not the catalog plan, not existing invoices); a new future expiry is pushed to the control plane in the background (`SyncExpiryJob`).

## 2.6.5 — edit expiry & price from the Proxies page (moved to the Dashboard in 2.6.6) (UNTESTED: built without a PHP runtime / browser)

Added
- **ProxTree → Proxies → Expiry & price** (permission `admin.proxtree.manage`, audited as `service.billing`), the same window as in VirtPanel: *Quick extend* (+7 days … +1 year), the expiry date and the **renewal price** of that customer's service. Only that service changes; the plan in the catalog and invoices that already exist are not touched. A new future expiry is pushed to the control plane in the background (`SyncExpiryJob`).
- New **Price** column on the Proxies page (the service's renewal price with its currency).

## 2.6.4 — customer chooses the node at checkout, rename nodes (UNTESTED: built without a PHP runtime / browser)

Added
- **Choose your node at checkout.** New plan setting **Customer chooses the node at checkout** (off by default). The order form lists the online nodes that still have free IPs for the plan, each with its free IP count (`Mumbai-1 · Mumbai · 37 IPs free`), plus *Automatic (best available)*. Respects the plan's Location, IP Pool and IP Type; only for plans with IP Count 1. At provisioning a free IP on the chosen node is picked at random (so orders spread over its IPs) and requested as an exact `ip_pool` (`<ip>/32`), so it only appears when the control plane honours the `ip_pool` filter (same safe probe as the IP picker). If the node has no free IP any more, another IP is assigned by the plan's normal rules and the operator gets an alert. If **Customer chooses the IP** is also on, the IP list is shown instead.
- **Rename nodes.** ProxTree → Nodes → **Rename** (permission `admin.proxtree.manage`, audited as `node.rename`). The control plane has no rename endpoint, so the display name is stored in Paymenter (new table `proxtree_node_names`, created by the addon's migrations) and shown on the Nodes and Dashboard pages, in *Assign IP…* and at checkout. The control plane — and the alert / health e-mails built from it — keep the original name. Empty name = back to the control-plane name.

## 2.6.3 — customer chooses the IP at checkout (UNTESTED: built without a PHP runtime / browser)

Added
- **Choose your IP at checkout.** New plan setting **Customer chooses the IP at checkout** (off by default). The order form then shows a list of free IPs (with their location) plus *Automatic (best available)*, which is preselected. The list respects the plan's **Location**, **IP Pool** and **IP Type** and is cached for 30 s (max 300 entries). Only offered when the plan's **IP Count** is 1.
- The chosen IP is requested as an exact pool (`ip_pool` = `<ip>/32`, `/128` for IPv6), the same mechanism as the admin's *Assign IP…* on rotations. It is stored on the service as `proxtree_ip`.
- **Safe by default:** the picker is hidden unless the control plane honours the `ip_pool` filter (probe against 192.0.2.1/32, cached 10 min when supported, 2 min otherwise). Control plane 1.3.1 did not support it (see 1.9.5), so with that version nothing changes on the order form.
- If the chosen IP is taken before provisioning, the order is **not** failed: another IP is assigned by the plan's normal rules and the operator gets an alert. If the control plane still returns a different IP, the order is rolled back as for plan-level pools and the stored choice is cleared so a retry uses automatic selection.

## 2.6.2 — dashboard: Free IPs list behind a button (UNTESTED: built without a PHP runtime / browser)

Changed
- **Dashboard → Free IPs**: only the number of free IPs is shown at first. The list (with its search) appears when you press **Show IPs** and hides again with **Hide IPs**.

## 2.6.1 — node restore feature removed again

Removed
- The 2.6.0 "restore a deleted node" feature (restore points, *Recently deleted nodes*, `NodeBackup`, its migration) is gone; Delete / Force delete work as in 2.5.0.
- If 2.6.0 was installed, the table `proxtree_node_backups` may exist; it is unused now and can be dropped: `DROP TABLE proxtree_node_backups;`

## 2.5.0 — IP status = sold or not (UNTESTED: built without a PHP runtime / browser)

Changed
- **Active / Free** now follows what was sold: an IP is **Active** when a Paymenter service that is not cancelled holds a proxy on it (read from the services' stored instances, so it does not depend on the control plane's proxy list); it is also Active when the control plane lists a live proxy on it. Every other IP is **Free**. Oversell IPs show used / max slots.
- If the live proxy list cannot be loaded, the Nodes page still shows Active / Free from sold services and says so in a warning (before, status was unavailable).
- Dashboard: Free IPs, IP series (pools) and the Free tile use the same rule.
- Tiles renamed *Active (sold)* and *Free (unsold)*; **Status details** shows how many sold proxies Paymenter has (total and on this node's IPs).

## 2.4.2 — fix: sold IPs shown as Free / too few Active (UNTESTED: built without a PHP runtime / browser)

Fixed
- The proxy list was read from the control plane in one request, so a long list could be cut off at the API's page size and most sold IPs looked free. New `ControlPlaneClient::allProxies()` follows cursor / offset / page pagination (max 30 requests, de-duplicated by id, stops when nothing new arrives). It is now used by the Nodes, Dashboard, Proxies, Orphans, rotation and monitoring code.
- Dashboard → Restart proxies matches a node's proxies by the instance's `node_id` when it has one (IP match as fallback).

Added
- Nodes → IP manager: **Live proxies** tile (as reported by the control plane for the node), a warning when more live proxies are reported than could be matched to IPs, and a collapsed **Status details** block (source, counts and the field names of IP / proxy records — no values) to see exactly why an IP shows Free.

## 2.4.1 — fix: "Manage IPs" showed "Error while loading page" (UNTESTED: built without a PHP runtime / browser)

Fixed
- Nodes page: the "IP status could not be loaded" banner added in 2.4.0 read `$usage` before it was defined, so opening a node failed with an undefined-variable error. The banner now uses the value computed at the top of the node block.

## 2.4.0 — dashboard: node restart, customers redesign, plan stock removed; clearer IP status (UNTESTED: built without a PHP runtime / browser)

Added
- **Dashboard → Nodes → Restart proxies**: per node, with a confirmation. Restarts every *running* proxy on that node (stop, then start, expiry aligned with the service). Stopped and admin-suspended proxies are skipped; one run at a time per server (shared with the Proxies bulk actions), 50 s budget (run again for the rest). Needs the `admin.proxtree.manage` permission. Written to Audit & Errors as `node.restart_proxies`. The node server itself is not rebooted: the control-plane API has no such call.

Changed
- **Proxies by customer** redesigned: one card per customer (initial, e-mail, name, total / running / stopped pills); tap to expand the list of proxies with state pills; 25 customers at a time with *Show more*; search expands matches.
- **Nodes → IP status**: Active / Free / Unknown are now clear pills (Active shows used / max slots for oversell IPs). If the status cannot be loaded, a warning with the reason is shown instead of silent dashes. The proxy→IP match also tries `ip_address`, `public_ip`, `address`, `bind_ip` and the IP id when `ip` is missing.

Removed
- **Plan stock** section from the dashboard.

## 2.3.0 — mobile-friendly admin area (UNTESTED: built without a PHP runtime / browser)

Changed
- All ProxTree admin pages (Dashboard, Proxies, Nodes, Rotations, IP Import, Orphans, Audit & Errors) now work on phones. A shared stylesheet (`resources/views/admin/partials/styles.blade.php`) is included by every page; it does not depend on the panel's Tailwind build, so alert boxes, tiles and cards now render correctly in light and dark mode (before, many custom colours were missing and boxes showed with a plain white border).
- Tables turn into stacked cards on screens narrower than 768 px: the main value (address / node / proxy) on top, every other column as a small labelled field, action buttons in a full-width row at the bottom. Desktop tables look as before.
- Nodes: node name, status, location and buttons wrap cleanly; buttons share the row width on phones. IP manager summary tiles, search, pool headers and the Add IPs card (tabs, fields, mode buttons) are single-column on phones.
- Dashboard: summary tiles are 2 per row on phones; customer list, free IPs, pools and plan stock use the card layout.
- Toolbars (search, filters, bulk buttons, audit filters) wrap and use the full width on phones.

## 2.2.1 — fix: "Manage IPs" showed "Error while loading page" (UNTESTED: built without a PHP runtime / browser)

Fixed
- Nodes page: 2.2.0 mixed inline `@php(...)` with `@php … @endphp` blocks in the same Blade file; Blade then treated everything between them as PHP and the page failed to render when a node's IPs were opened. All inline `@php(...)` in the Nodes view are now block form.

## 2.2.0 — separate Single / Range / CIDR add options, cleaner IP manager (UNTESTED: built without a PHP runtime / browser)

Changed
- **ProxTree → Nodes → Manage IPs → Add IPs** is now a card with three tabs instead of one mixed field:
  - **Single IPs** — one or many single addresses, one per line (max 200). Ranges / CIDR typed here are rejected with a hint, nothing is added.
  - **Range (first – last)** — separate *First IP* and *Last IP* fields (last may be just the last octet, e.g. `50`). A live preview shows how many IPs will be added (first → last) or what is wrong, and the button asks for confirmation with the exact count.
  - **CIDR block** — as before, one request, the control plane expands the block.
- Label, **Mode** (Oversell / Dedicated buttons) and Max instances are shared by all tabs. After a successful add the address boxes are cleared but the tab and options stay.
- IP manager: summary tiles (Total, Free, Active, Oversell / Dedicated, Free slots) and a search box (IP, label or mode).
- Audit & Errors: `ip.add` (single IPs / CIDR) and `ip.add_range` (range).

## 2.1.1 — IP Reputation removed (UNTESTED: built without a PHP runtime / browser)

Removed
- **ProxTree → IP Reputation** page, the background DNS-blocklist job (every 2 hours), its admin alerts, and the server settings *Check IP reputation* and *DNS blocklist zones*. The reputation table migration was removed too.
- The table `proxtree_ip_reputation` is not dropped automatically (no data is deleted). It is unused now; to remove it: `DROP TABLE proxtree_ip_reputation;`

## 2.1.0 — IP ranges: enter only the first and last IP (UNTESTED: built without a PHP runtime / browser)

Added
- **ProxTree → Nodes → Add IP(s)**: the *Address or CIDR* field now also accepts a range. Enter only the first and last IP (`203.0.113.10-203.0.113.50`, `203.0.113.10 - 203.0.113.50`, `203.0.113.10 to 203.0.113.50` or shorthand `203.0.113.10-50`) and every address in between is registered on the node with the chosen label / mode / max instances. Already-registered IPs are skipped and counted; a connection failure stops the run. Result is shown as "N of M IP(s) added…" and written to **Audit & Errors** (`ip.add_range`).
- **ProxTree → IP Import**: a line may be a `first-last` range; it is expanded to one row per address in the preview.
- Limits: IPv4 only, max 1024 addresses per range on the Nodes page (2000 rows per import). For IPv6 or bigger blocks use CIDR.

## 2.0.1 — fix: force delete was not reaching the control plane (UNTESTED: built without a PHP runtime / browser)

Fixed
- Force delete of a node failed with `409 node_in_use … re-issue with ?force=true`: the extension sent `force=true` in the body of the DELETE request, and the control plane only reads it from the URL query. It is now sent as `?force=true` in the URL, for nodes and for proxies.

## 2.0.0 — force delete for nodes and proxies (UNTESTED: built without a PHP runtime / browser)

Added
- **ProxTree → Nodes → "Force delete"** (next to the normal Delete): deletes the node together with all of its IPs and every proxy running on it, even while customers are using them. The normal Delete still refuses while proxies are running. Proxies that the control plane no longer has afterwards are also removed from the customers' services.
- **ProxTree → Proxies → "Force delete"** on every row, and a **Force delete** button for the ticked proxies (max 100 per run). The proxy is deleted on the control plane even if running, then removed from the customer's service (stored list, instance reference, admin-suspend lock), which frees the IP slot. A proxy the control plane already lost (404) is still cleaned from the service.
- Every force delete asks for confirmation, needs the `admin.proxtree.manage` permission and is written to **Audit & Errors** (`node.force_delete`, `proxy.force_delete`, `proxy.bulk_force_delete`).

Notes
- Force delete sends `force=true` to the control plane (`DELETE /v1/nodes/{id}?force=true`, `DELETE /v1/proxies/{id}?force=true`). If your control plane version ignores or rejects `force`, you get its error message and nothing is removed locally.
- Version numbering restarts the major line: 2.0.0 follows 1.11.0; all 1.x features are unchanged.

## 1.11.0 — simple professional client dashboard, proxy-down e-mails (UNTESTED: built without a PHP runtime / browser)

Changed
- **Client dashboard rebuilt to be simple and clean**: one calm card per proxy — status dot and address with copy, protocol chips (click to copy the URI), username/password fields, a single meta line (uptime, connections, in/out traffic, expiry), and one action row (Start/Restart/Stop, Test, Copy all). Less-used actions (Reset credentials, Rotate / Request rotation) moved into a "⋮" menu. Plain bordered summary tiles on top. Works in light and dark themes without custom colours. Every action, confirmation, bulk operation, poll, rate limit and the Test button behave exactly as before; only the layout and CSS changed.

Added
- **Proxy-down e-mails** (new server setting **E-mail customers when a proxy is down**, off by default): every 10 minutes each running proxy is checked; after 2 failed checks in a row the customer receives one e-mail (max one per service per hour) and a short "back online" e-mail afterwards. Read-only; if the cache is unavailable nothing is sent.

Not built (needs backend support or more design): bandwidth-limit alerts (plans have no bandwidth cap), usage graphs (no history is stored yet), abuse auto-suspend, node migration, one-click IP replacement.

## 1.10.0 — customer proxy tester, admin IP reputation (UNTESTED: built without a PHP runtime / browser)

Added
- **Customer "Test" button** on every proxy card: checks the port (latency) and fetches a test page *through the customer's own proxy* with their credentials, then shows whether it works and which IP the traffic exits from, or the likely reason (stopped, wrong login, wrong protocol). Read-only, 12 tests per 10 minutes per service. The test URL is fixed by the admin (server setting **Proxy test URL**, default `https://api.ipify.org`); the customer cannot choose it. Credentials and HTTP-client error text are never returned or logged.
- **ProxTree → IP Reputation** (admin): DNS blocklist status of every IPv4 address registered on the nodes, with the service using it, filters, search, "Scan now" and per-IP "Re-check". A background job (every 2 hours, oldest-first, each IP at most daily) keeps it current and sends **one admin alert** (e-mail/webhook, like the other alerts) when an IP becomes listed. New server settings: **Check IP reputation** (on by default) and **DNS blocklist zones** (default dnsbl.dronebl.org, bl.spamcop.net, psbl.surriel.com, all.s5h.net). View needs `admin.proxtree.view`, scan/re-check need `admin.proxtree.manage`.
- New table `proxtree_ip_reputation` (additive migration; created automatically on first use if the upgrade did not run it).

Notes
- Low-stock alerts (setting *Low-stock alert threshold*), expiry e-mails and IP/owner search on the Proxies page already existed and are unchanged.
- DNSBLs are mostly e-mail oriented and some refuse queries from public resolvers; a listing is a hint, not proof of abuse.
- Admin menu order: Dashboard, Proxies, Nodes, IP Reputation, Rotations, IP Import, Orphans, Audit & Errors.

## 1.9.5 — IP series selector at checkout removed (UNTESTED: built without a PHP runtime / browser)

Removed
- The checkout "IP series" selector (added in 1.9.0–1.9.4), its plan setting "Let customers choose the IP series at checkout" and the control-plane probe. The control plane 1.3.1 does not support the `ip_pool` filter, so the selector could not be honoured.
- A `proxtree_pool` value already stored on a service by 1.9.0–1.9.4 is now ignored, so a failed order such as service #147 can simply be retried.

Kept
- The plan's own **IP Pool (series)** setting (unchanged; leave it on *any* until the control plane supports `ip_pool`), the compact/polished client dashboard (1.8.2, 1.9.0) and the **ProxTree** admin menu group.

## 1.9.4 — redesigned IP series selector (UNTESTED: built without a PHP runtime / browser)

Changed
- Each series now shows a 5-step capacity bar relative to the fullest series (`🟢 185.2.49.0/24 · Mumbai · ■■■■□ 37 free — most available`), `— only N left` at 5 or fewer, and "Auto (recommended)" is preselected. Shorter field title and help text.
- Still shown only when the control plane supports the `ip_pool` filter (1.9.3 probe); backend 1.3.1 does not.

## 1.9.3 — checkout selector only appears when the control plane can honour it (UNTESTED: built without a PHP runtime / browser)

Fixed
- Customers could pick a series at checkout even though the control plane ignores the `ip_pool` filter; provisioning then failed after payment ("control plane returned IPs outside the selected pool"). The addon now probes the control plane (an availability check against a pool that cannot contain a real IP) and **hides the selector until the filter is supported**. The result is cached (10 min supported / 2 min not). The create-time safeguard (verify every IP, roll back, fail loudly) is unchanged.

## 1.9.2 — nicer IP series selector (UNTESTED: built without a PHP runtime / browser)

Changed
- The checkout selector is now a **radio list** (every series visible at once, "Auto" preselected); with more than 8 series it falls back to a dropdown. Paymenter's checkout supports `radio` fields.
- Cleaner labels: `🟢 103.21.4.0/24 · Mumbai · 37 IPs available`, with `(only N left)` when 5 or fewer remain. "Any series" is now "Auto — best available series · N IPs free". New field title "Choose your IP series" and a clearer help text. Behaviour (stored value, provisioning, hiding sold-out series) is unchanged.

## 1.9.1 — fix: IP series selector did not appear at checkout (UNTESTED: built without a PHP runtime / browser)

Fixed
- `getCheckoutConfig()` now has Paymenter's documented signature `(Product $product, $values = [], $settings = [])`. 1.9.0 declared only `$product`, which Paymenter's checkout may not accept.
- The selector is now **on by default**: plans that never saved the "Let customers choose the IP series" setting (everything created before 1.9.0) show it too. Only an explicitly unticked box turns it off.
- The reason for showing no selector (disabled, fixed plan IP pool, or no series with free IPs) is written to `storage/logs/laravel.log` as `ProxTree: no IP series selector for product …`.

## 1.9.0 — IP series selector at checkout, polished client dashboard (UNTESTED: built without a PHP runtime / browser)

Added
- **IP series choice at checkout.** New plan setting **"Let customers choose the IP series at checkout"** (off by default, so existing plans do not change). When on, the order form shows an "IP series" selector listing only the series that still have free IPs, each with a green dot, its location(s) and the number of available IPs (e.g. `🟢 103.21.4.0/24 — Mumbai · 37 IPs available`), plus "Any series". Sold-out series are not listed. Numbers come live from the control plane (cached 30 s) and respect the plan's location, IP type, IPs per service and instances per IP.
- The choice is stored on the service (`proxtree_pool`) and used at provisioning exactly like the plan's own IP Pool: same availability pre-check, `ip_pool` filter and rollback if the control plane returns an IP outside the chosen series. A series fixed on the plan always wins and hides the selector.
- If the control plane cannot be read when the order form loads, no selector is shown and the order uses any series.

Changed
- **Client dashboard look**: status accent bar on every card (green running / amber stopped / grey unknown), soft gradient surface, hover lift, monospace address and credentials, gradient primary / start buttons, tinted summary tiles with a glow, subtle running-dot pulse (disabled with reduced-motion). Markup/CSS only.

Note
- The selector relies on the control plane honouring the `ip_pool` filter (same requirement as the plan's IP Pool). The stock check at order time is unchanged; a series that sells out between page load and payment fails provisioning with the usual "insufficient capacity" message and the admin alert.

## 1.8.2 — compact client dashboard, own "ProxTree" admin menu group (UNTESTED: built without a PHP runtime / browser)

Changed
- **Client dashboard is more compact**: smaller cards, text, icons, buttons, credential fields, stat tiles and summary tiles; tighter spacing between cards. Markup/CSS only; every action, confirmation, poll and rate limit is unchanged.
- **Admin menu**: all ProxTree pages now sit in their own **ProxTree** navigation group instead of "Extensions" (order: Dashboard, Proxies, Nodes, Rotations, IP Import, Orphans, Audit & Errors). Menu labels no longer repeat the "ProxTree" prefix; page titles are unchanged. Routes and permissions are unchanged.

## 1.8.1 — client dashboard card: light mode (UNTESTED: built without a PHP runtime / browser)

Changed
- The proxy card colours are now CSS variables (`--ptx-*`). A small script sets `data-ptx-light` on `<html>` when the site's real background is light (it re-checks on theme toggle and on `prefers-color-scheme` change), which switches the card, panels, fields, buttons, status pills, stat icons and expiry text to a light palette. Dark mode is unchanged. Markup/CSS only; no server code changed.

## 1.8.0 — dashboard by customer, free IPs, admin suspend, shorter credentials (UNTESTED: built without a PHP runtime)

Added
- **Dashboard → "Proxies by customer"**: every customer e-mail with its proxy count (running / stopped) and, expanded, each ip:port and service #. Searchable by e-mail, name or IP. Proxies with no Paymenter service are grouped as "(not linked to a service)".
- **Dashboard → "Free IPs"**: separate list (and a "Free IPs" counter) of registered IPs with no live proxy, with pool, node, location and mode; searchable.
- **ProxTree Proxies → Suspend / Unsuspend** (single and bulk, `admin.proxtree.manage`, audited as `proxy.admin_suspend` / `proxy.admin_unsuspend`). Unlike Stop, a suspended proxy is locked: the customer cannot Start/Restart it (single or bulk), sees "suspended by the administrator", and a renewal / billing unsuspend does not switch it back on. Unsuspend lifts the lock and starts it (if the service is active). New "Suspended by admin" filter, customer e-mail column and e-mail search on the page. Stored as a service property (`proxtree_admin_suspended`), no database migration; removed on terminate.
- **Server settings "Proxy username length" / "Proxy password length"** (4–64, 0 = default). Sent as `username_length` / `password_length` on proxy creation, rotation-assign and credential reset.

Note
- The control plane generates the credentials. The addon cannot shorten them unless the control plane honours those two fields; if it rejects them (HTTP 400/422) the addon retries without them, so orders never fail because of this setting.

## 1.7.1 — admin can assign any IP on any node to a rotation request (UNTESTED: built without a PHP runtime)

Added
- **ProxTree Rotations → "Assign IP…"** on every pending request: pick any free (or not-yet-full oversell) IP from **any node** and the proxy is moved there. The list shows address, node · location, mode and usage; the proxy's current IP is excluded. Needs `admin.proxtree.manage`; audited as `rotation.assign`.
- How it works (the control plane has no move-IP API): a replacement instance is created pinned to the chosen address (`ip_pool` = `<ip>/32` or `/128`, same protocols / expiry / limits), the bound address is verified, the stored instance is swapped (new ip:port and **new credentials**), the old instance is deleted and the request is closed (`ignore`, no second rotation). The customer gets one "rotation completed" e-mail. Accept / Deny / Ignore are unchanged.
- Safety: if the control plane ignores `ip_pool` or does not bind exactly the chosen IP, the replacement is rolled back and nothing changes. If only the deletion of the old instance fails, the admin sees a warning.
- No database changes.

## 1.7.0 — partial upgrade (UNTESTED: built without a PHP runtime)

Changed
- **Client dashboard card redesigned** to the new dark layout (large address + status pill, protocol chips, username/password fields, Quick Copy row, icon stat tiles, footer with Restart/Stop, expiry and Reset/Rotate). Markup and CSS only (scoped `.ptx-*` styles); every wire/Alpine action, confirmation, rate limit and poll is unchanged. Not rendered in a browser during the build.

Added
- **Database (additive only):** `proxtree_audit_logs`, `proxtree_node_checks`, `proxtree_api_errors`. Created by `database/migrations/…create_proxtree_v170_tables.php`, which skips tables that already exist and touches no existing table. Run automatically from `installed()` / `upgraded()`; can also be run by hand (see README → Upgrading to 1.7.0).
- **Audit log** (`Services/AuditLog`): node create/delete, IP add/update/delete, IP bulk import, admin proxy start/stop/restart, rotation accept/deny/ignore, node-offline detection. Secret-looking keys are redacted; append-only (no edit/delete code path). Viewable with search / outcome / date filters on **ProxTree Audit & Errors** (`admin.proxtree.view`).
- **API error dashboard:** recurring control-plane failures grouped by operation + status + normalized message (only sanitized messages stored). Currently fed by the node monitor; other call sites are not yet instrumented.
- **Node health thresholds:** `MonitorJob` now keeps a per-node state (online / degraded / offline) and only alerts after `node_failure_threshold` consecutive non-online checks (new server setting, default 3 = ~15 min). Behaviour change: v1.6.2 alerted on the first failed check. A control-plane outage no longer changes node states. Control-plane response time of the node-list call is recorded.
- **Bulk IP import** page (`admin.proxtree.manage`): CSV/TXT upload or paste, IPv4/IPv6/CIDR validation, in-file duplicate and already-registered detection (against every node on the control plane), preview, per-row results, failed-entry CSV download (formula-injection safe), per-node import lock. Registers inventory with the control plane only; it does not configure the address on the host.
- **Admin dashboard** page: proxy / running / stopped counts, nodes with reported status, health state, last heartbeat and response time, per-node registered-IP count. Unavailable values show "Not Available".
- **Maintenance mode:** server setting `maintenance_mode` blocks new cart items and orders for that server's plans; existing services are unaffected. Server-wide only.

- **Customer dashboard:** server-side search, state filter and pagination (12 per page); checkboxes with bulk Start / Stop / Restart (max 50) and bulk Reset credentials (max 10). Ids are intersected with the authenticated user's own stored instances, one bulk run per service at a time (lock), 6 bulk runs per 10 min, 40 s budget; each proxy reports confirmed / failed / skipped / unconfirmed, success is only claimed after the control-plane state is read back, and "Retry failed ones" re-runs only those. Bulk runs are synchronous, not queued.
- **Admin Proxies page:** checkbox selection and confirmed bulk Start / Stop / Restart (max 100, ids validated against a fresh control-plane list, per-server lock, read-back confirmation, audited).
- **Orphan detection** page: unlinked proxies, proxies of missing / cancelled / terminated services, and active services whose proxy is missing on the control plane. Read-only detection; "Delete…" is manual, confirmed, re-validated server-side and audited.
- **Signed webhooks:** server settings `webhook_urls` (max 5) and `webhook_secret` (encrypted). JSON payload `{event,title,message,timestamp}`, HMAC-SHA256 signature header, 5 s timeout, 2 attempts, customer "Reason:" text removed.
- **Health report** (`report_frequency` off/daily/weekly, default off) and **customer expiry reminders** (`expiry_reminders`, default off; 7 and 3 days before expiry, once per service/threshold/expiry date). New scheduled jobs on the existing Laravel scheduler: HealthReportJob 08:00, ExpiryReminderJob 09:00.
- **Dashboard:** IP series (pool) overview with registered / active / free counts and per-plan stock.
- **Audit log:** CSV export of the filtered log (max 5000 rows, formula-safe). API error dashboard now also fed by the control-plane client (only 5xx, 401/403 and connection failures; 404/409/422 are normal control flow).

Not included (see README → Requires control-plane work): IP health probes, CPU/RAM/disk metrics, bandwidth history, latency monitoring, failover, per-IP reserved/unhealthy counts, scheduled rotation, upgrade/downgrade, per-node/series maintenance, renew button (needs Paymenter invoice routes).

## 1.6.2 — bordered proxy cards

- Every proxy card now has a visible border (and a soft outer glow) in its state colour: green when running, amber when stopped, grey when status is unavailable. Summary tiles get a matching neutral border. Inline styles, so it shows on any theme.

## 1.6.1 — client dashboard redesign

- Summary tiles on top: proxies, running / stopped, open connections, next expiry (with "in N days").
- Toolbar: All / Running / Stopped filter, IP search (shown for more than 3 proxies) and one **Export** dropdown instead of three buttons.
- Proxy cards re-laid out: status dot + large address, protocol chips, a login box (username / password / "Copy ip:port:user:pass"), live stat tiles, and a footer with power controls on the left and Reset credentials / Rotate IP on the right. Stopped proxies get a notice strip, and expiry turns amber in the last 7 days. The Start button shows "Working…" while it runs.
- No behaviour changes: same actions, confirmations, rate limits and polling.

## 1.6.0 — Start / Stop / Restart

- Customer dashboard: per-proxy **Start**, **Stop** and **Restart** buttons (Stop and Restart ask for confirmation). A stopped proxy shows a **Stopped** badge and a Start button. Only while the service is active — a service suspended for billing or by an admin cannot be started by the customer. Rate-limited to 20 actions / 10 min per service. The dashboard re-syncs state from the control plane on every 15 s poll.
- Admin: new page **ProxTree Proxies** (Extensions menu) listing every proxy with state, owning service and expiry, search and running/stopped filter, and Start / Stop / Restart per row (needs `admin.proxtree.manage`).
- How it works: the control plane has no power API, so stop = suspend, start = resume (expiry aligned to the service due date first), restart = stop + start. Already being in the target state counts as success.

## 1.5.3 — IP status in the IP manager

- New **Status** column per IP on the ProxTree Nodes page: **active** (a live proxy instance is bound to it; oversell IPs also show used/max) or **free**. Pool headers show `N active · M free`.
- Status is read from the IP record when the control plane reports a count, otherwise from the control plane proxy list (deleted/terminated/failed instances ignored). If it cannot be determined the column shows —.

## 1.5.2 — banners actually show their content

- `x-filament::callout` rendered only its heading on this Filament version (slot body dropped), so the node token, token ID, heartbeat hint, http:// warning, load errors and rotation outcome were invisible. All callouts on the Nodes and Rotations pages are now plain styled boxes.

## 1.5.1 — node token banner

- Node registration: the one-time token (and token ID, when the control plane returns one) is now read from `token` / `node_token` / `agent_token` / `secret` (also nested under `node` / `data`), so the banner no longer comes up empty when the key name differs.
- Token ID is shown above the token in the banner.
- If the response has no token at all, a persistent warning lists the response keys (never values) instead of a misleading success toast.

## 1.5.0 — IP pools

- IP manager: IPs sorted numerically and grouped per series (/24 IPv4, /64 IPv6; prefix configurable per server) with oversell / dedicated counts.
- Plan field **IP Pool (series)**: dropdown of the pools that exist on the control plane; sold IPs come only from that CIDR (one product per pool = customer picks the pool).
- `ip_pool` is sent to the availability check and to provisioning; every returned IP is verified against the CIDR and the order is rolled back (instances deleted, alert sent) if the control plane ignored the filter.
- Out-of-stock message names the pool; customer proxy lists and exports are sorted by IP.

## 1.4.1 — fixes

Bugs
- Suspend / resume / delete used a fixed idempotency key, so a repeat of the same action (suspend → unsuspend → suspend) could be deduplicated away by the control plane. Each call now has a unique key.
- Credential reset vs. dashboard sync race: a sync could overwrite a freshly reset password with a stale one. Both now read-modify-write under a per-service lock.
- Suspend / unsuspend / terminate no longer throw for a service with no stored instances; terminate also removes orphans filed under the service's `external_ref`.
- One-time (no expiry) services were provisioned for 30 days and then swept; `ReconcileJob` now keeps them alive.
- `ReconcileJob` could starve services at the end of the list when the control plane was slow: it now resumes from a cursor, and uses one list call per service instead of one status call per instance.
- Provisioning failures (e.g. capacity gone after payment) now alert the operator.

Security
- Credentials are encrypted at rest (instances JSON and the flat password copy); existing rows are migrated automatically. Instance ids are indexed through `proxtree_ref_*` properties because the JSON is no longer searchable.
- Copy buttons no longer build JavaScript strings from credentials (they read an HTML-escaped `data-copy` attribute); proxy URIs URL-encode username/password.
- Ids placed in `wire:click` / `mountAction` expressions are escaped with `Js::from`.
- Rate limits: 5 credential resets and 10 rotation requests per 10 minutes per service.
- New server setting `email_credentials`: send the new-service e-mail without username/password. The e-mail template block is versioned and upgraded in place.
- `pendingRotations`, `flash` and the one-time node token are `#[Locked]`; the node token is dismissed through a method.
- Warning on the node page when the control plane URL is plain http:// to a public address.

Performance
- Storefront availability: 4 s timeout, 20 s circuit breaker; control-plane GETs retry once; connect timeout 3 s.
- The pending-rotation list is cached per server (not per service); the dashboard polls only while the tab is visible.
- Rotation → service lookup uses an indexed property instead of `LIKE` on JSON.


## 1.4.0

- Client dashboard: **Export all proxies** (`ip:port:user:pass`, URI list, CSV).
- Plan fields: `rotation_policy` (manual / auto / disabled), `rotation_cooldown_hours`, `rotation_monthly_limit`.
- `auto` policy accepts a customer's rotation request immediately; `MonitorJob` retries/alerts if that fails.
- New `MonitorJob` (every 5 min): node offline/recovered alerts, new-rotation alerts, customer e-mail when a rotation is resolved.
- Server fields: `alert_email`, `alert_webhook_url` (Discord/Slack), `low_stock_threshold`.
- Alerts for instance drift (`ReconcileJob`) and low/out of stock (`SyncStockJob`).

## 1.3.1

Previous release (see git history).
