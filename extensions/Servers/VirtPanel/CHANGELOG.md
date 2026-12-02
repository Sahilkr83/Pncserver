# Changelog

## 6.1.2 - Currency for bandwidth plan prices

**Added**

- Each bandwidth plan has a small **Currency** select next to the price (INR, USD, EUR, GBP, AED, AUD, CAD, SGD, JPY, IDR, BDT, NPR). The price is a number; the customer sees it with the symbol, for example "₹200". Plans saved before keep their price and use INR until changed.

## 6.1.1 - Bandwidth plans popup redesign

**Changed**

- The "Request more bandwidth" popup is rebuilt: it sits above the site header, scrolls inside itself, closes with the X, a tap outside or Esc, and each plan is a clean card (name, GB badge, price, button).

## 6.1.0 - Request more bandwidth / traffic

**Added**

- **Request more bandwidth** on the customer's Traffic page: the "Get more traffic" button is now **Request more bandwidth / traffic**. It opens a popup with the bandwidth plans (name, extra GB per month, price).
- **Bandwidth plans** (VirtPanel -> Bandwidth -> *Bandwidth plans*): up to 5 plans with name, GB and price. A plan with no name or 0 GB is hidden. Option *Approve requests automatically* (off by default).
- **Bandwidth requests** (VirtPanel -> Bandwidth requests): every request waits here with *Approve* / *Deny*. Approving adds the plan's GB to the server's extra bandwidth and keeps it every month (the cycle repeats monthly). Several plans add up.
- New table `ext_virtpanel_traffic_requests` (migration 000033). No invoice is created: the price is shown to the customer, collect the payment yourself before approving.

## 6.0.0 - Fixes and highlighted power buttons

**Fixed**

- IP Storage page no longer crashes the panel: a PHP 8 "unparenthesized ternary" fatal error in the Problems tab is fixed.
- IP Storage page no longer returns a 500 error ("Too few arguments" in the policy `view()` check); `$model` is now optional in `VirtPanelPolicy` and `OvhAccountPolicy`.

**Changed**

- Power buttons (Start, Shutdown, Reboot, Reset, Stop) now have solid highlighted colours: green, blue, cyan, orange, red.

## 5.13.0 - IP Storage: problem detection, free IP finder, auto-assign rules

**Added**

- **IP problems** (IP Storage -> **Problems** tab, banner above the tabs, red/amber chip on the IP). Checked from the data already stored, no Proxmox call: duplicate IP, used by another VM than the one it is assigned to, free but a VM uses it, MAC differs from the VM, duplicate MAC, assigned to a VM that no longer exists, outside the pool subnet, is the gateway, network / broadcast address, no gateway. The open IP explains each problem and has the fix button (*Use the VM's MAC*, *Release IP*, *Reserve IP*, *New MAC*, *Take out of pool*, *Scan again*). Click a chip in the banner to see only that problem; a *Problem* filter is in the table too. *More -> Check problems now* (or *Re-check*) works it out again.
- **E-mail alert** "IP problem found in IP Storage" (Settings -> Notifications): every 15 minutes new errors are e-mailed once (a problem that stays does not repeat, one that is fixed and comes back alerts again). Settings -> IP addresses -> *Scan the IPs automatically every (hours)* runs the read-only IP scan on the queue first (0 = off, the default).
- **Find free IP** (IP Storage header): IPv4 / IPv6, how many, cluster / pool / series, order. Shows the IPs a new VPS would get next in a card with *Copy all* and *Reserve these*.
- **Auto-assign rules** (Settings -> IP addresses): order inside the same rule (pool order = as before, lowest IP, fill one series before the next, spread over the series, random); never give out an IP that has a problem (on by default); keep the IPs of one VPS in the same series; rules by pool or by series: *Use first*, *Use last*, *Hold back (never assign)*. Used when an order is provisioned, in the "free IPs left" check and in the IPv4 list at checkout.

**Changed**

- IP Storage summary cards: coloured stripe, share of all IPs and a small bar. No migration; settings are created on the next visit to Settings. Existing installs: tick "IP problem found" under Notifications to get the e-mail.

## 5.12.0 - Bandwidth: cleaner server boxes

**Changed**

- Server box on the Bandwidth page redesigned: colour stripe, hostname with customer and plan underneath, percent (or infinity) badge, thicker usage bar, "used of limit" line and small chips (extra bandwidth, speed limited, admin review, will pass the limit). The open box shows four tiles (counted, limit with what is left, reset date, projected), inbound / outbound / limit source / at limit / state / customer rows, the last 7 days with weekday labels, and the same buttons. Servers without a limit get a striped bar. No migration.

## 5.11.1 - Bandwidth cluster cards: no limit

**Changed**

- Clusters have no limit, so the cards show an infinity badge instead of "of X TB", the percent, the bar and the over/left text. The "without a limit" chip is gone. Per-server limits on the server boxes are unchanged.

## 5.11.0 - Bandwidth page: cleaner cluster cards

**Changed**

- The "All clusters" card is gone from the top of the Bandwidth page; only the clusters you added are shown, heaviest first.
- New cluster card: coloured side stripe + percent badge, used traffic of the combined limit, "X left" / "X over the combined limit", Inbound and Outbound tiles (the counted one is outlined), and small chips for extra bandwidth sold, servers without a limit and restricted servers (chips only appear when above 0). Fits one column on mobile. No migration.

## 5.10.0 - extra bandwidth, "Admin review" action, cluster totals

**Added**

- **Extra bandwidth** (VirtPanel -> Bandwidth, button on every server): the admin adds the bandwidth a customer bought on top of the normal limit and can edit it any time (0 removes it). "Keep it every month" off = it goes back to 0 when the traffic resets. A server stopped or slowed for reaching its limit is released at once when the new limit is above its usage. The box shows e.g. "500 GB + 100 GB extra". (New migration: two columns on ext_virtpanel_servers.)
- **Cluster totals** at the top of the Bandwidth page: all clusters together plus one card per cluster - servers, traffic used this cycle, inbound / outbound, the sum of the limits with a bar, extra bandwidth sold, servers without a limit and how many are restricted now.
- New limit action **Admin review**: when the limit is reached the server is stopped and the customer cannot start it. It comes back by itself when extra bandwidth is added, the limit is raised, or the traffic resets (the admin gets the notification that it needs review).

**Changed**

- "When the traffic limit is reached" (product option and VirtPanel -> Settings) now offers: Only send warning emails / Throttle the network speed / Admin review. "Use global default" and "Suspend (stop) the server" are gone; products that still hold the old values keep working (old Suspend behaves as Admin review, an empty value uses the Settings default). The customer's traffic page explains the review state.

## 5.9.0 - Bandwidth page in the VirtPanel menu

**Added**

- New **Bandwidth** item in the VirtPanel menu (after Managed Servers; red badge = servers currently throttled / suspended by traffic). Customer servers, heaviest users first, tabs **All** / **Restricted**. Each server is a box with hostname, % of the limit used and a usage bar. The arrow opens: customer + plan, counted / inbound / outbound traffic, the limit and where it comes from (custom / plan / global default), what happens at the limit, reset date, projected usage at the current pace, state, the last 7 days as small bars.
- Buttons per server: **Set limit** (custom monthly limit; empty = plan limit again, 0 = unlimited), **Reset usage**, **Lift restriction** (only when throttled / suspended), **View**. No migration; uses the existing traffic accounting.

## 5.8.4 - Managed Servers: expiry instead of Synced

**Changed**

- The open server box shows the service **Expiry** date instead of "Synced". A passed date shows "Expired N days ago" in red (or "Expired today"); a coming one shows "in N days" (amber in the last 7 days). Orphan / admin VMs have no expiry and show a dash. No migration.

## 5.8.3 - Managed Servers: long hostnames

**Fixed**

- A long hostname pushed or wrapped the VMID / status in the server box. The hostname now stays on one line and ends in "…" when it is too long (hover shows the full name); VMID, status and arrow keep their own fixed columns. The full hostname is also the first line in the open details. No migration.

## 5.8.2 - Managed Servers: aligned header columns

**Changed**

- The server box header is now four aligned columns (hostname, VMID, status, arrow) with space between them, so the VMID and status line up from row to row. A bit more room on the left of the hostname. No migration.

## 5.8.1 - Managed Servers: arrow fix and more air

**Fixed**

- The arrow on a server box opened the View page instead of the details (the whole row was a link). The row is no longer a link; the arrow opens the details and **View** is a button inside.

**Changed**

- More space around and between the server boxes, bigger padding, slightly larger hostname. No migration.

## 5.8.0 - Managed Servers: compact server boxes

**Changed**

- Managed Servers list: every server is one compact box showing **hostname, VMID and status**. The arrow on the right opens the rest (live state, service/customer, cluster, node, IPs, last sync) and the buttons (View, Console, Transfer ownership, and for orphans Detect IPs / Remove from panel). Same look as the IP Storage boxes, on phone and desktop.
- The other columns are still available in the Columns menu. Search covers hostname, VMID and node. No migration.

## 5.7.0 - deleted VMs no longer stay in the Orphan list

**Fixed**

- An orphan VM that was deleted on Proxmox kept showing in the panel (and if a new VM reused the same VMID, the old name stayed). The panel now compares orphan rows with Proxmox: rows whose VM no longer exists are removed (their IPs become free), and a reused VMID gets the new VM's name and IPs.
- Runs automatically when the Servers page is opened (at most once a minute), on **Discover orphans**, and manually with the new **Sync deleted VMs** button. A cluster that cannot be read, or a node that is offline, is skipped - nothing is deleted on a doubtful answer. Customer and admin VMs are never touched. No migration.

## 5.6.0 - reinstall disk pinning removed

**Changed**

- Removed the 5.5.0 behaviour that forced a reinstall onto the VPS' current disk. Reinstall uses the normal disk selection again (Disk 1/2/3, 90% rule).

## 5.5.0 - reinstall stays on the same disk

**Changed**

- Reinstall now re-creates the VPS on the disk (storage) it was already on, read from its boot disk before it is destroyed. The Disk 1/2/3 selection and the 90% rule only apply to new orders. If the VPS' disk cannot be read, the normal disk selection is used.

## 5.4.0 - pick up to 3 detected disks, skip disks that are 90% full

**Changed**

- Cluster settings: **Disk 1 / Disk 2 / Disk 3** are now dropdowns filled with the disk-image storages detected on the cluster (with used % and free space). New VMs use Disk 1; when it has no room, Disk 2, then Disk 3. Nothing picked = every disk is eligible, most free space first. (Replaces the free-text fallback field of 5.3.0; no new migration.)
- A disk that is **90% or more full is never used** for new orders or reinstalls. If no eligible disk has room the order fails with a clear message and the admin alert is raised.

## 5.3.0 - choose the fallback disks

**Added**

- Cluster settings: new **Fallback disk storages (in order)** field (suggestions come from the nodes' image storages). When the default disk is full, these disks are tried in the order you set. Leave it empty to keep the automatic behaviour (any disk with room, most free space first). New migration adds `fallback_storages` to the clusters table.

## 5.2.0 - automatic storage fallback

**Added**

- When the cluster's default disk storage is full, new orders and reinstalls now use the next disk-image storage on the node that still has enough free space (most free space first). Free space is read live from Proxmox; if a clone still fails with a no-space error the next storage is tried automatically.
- An admin alert (type "storage") is recorded whenever the fallback storage was used.

## 5.0.0 — cluster picker for Discover orphans (includes 4.6.10 – 4.6.12)

**Added**

- *Discover orphans* now asks which **cluster** to scan. Leave it empty to scan every active cluster as before. "Re-import removed VMs" applies only to the chosen cluster.

**Included from 4.6.10 – 4.6.12**

- A suspended VPS comes back when the service is set to Active or its expiry is extended (monitor safety net, DDoS / traffic holds are not touched).
- New orders no longer fail when Proxmox answers "got timeout" on disk resize: the resize is retried, and the VPS is kept (admin notice) if it still fails.
- Dashboard note "VPS unsuspended" only appears when the VPS really was suspended.

## 4.6.12

**Fixed**

- Dashboard → *Edit expiry & price*: the "VPS unsuspended" note was shown even when only the service (not the VPS) had been suspended.

## 4.6.11 — disk resize no longer kills the order

**Fixed**

- New orders (and reinstalls) failed when Proxmox's `qemu-img resize` answered "got timeout" (slow / large qcow2 disks such as Windows templates): the whole VPS was rolled back. The resize is now retried up to 4 times (8 s apart). If it still fails the VPS is kept at the template size, the error is logged and the admin gets a critical notice to grow the disk by hand in Proxmox.

## 4.6.10 — suspended VPS now comes back when the service is activated or extended

**Fixed**

- Setting a service to **Active** (service edit page) or extending its expiry no longer leaves the VPS on the "suspended" screen. VirtPanel keeps its own server status, and Paymenter only updated the service. A listener on the service now boots the VPS and marks it active when the service status changes to Active.
- Dashboard → *Edit expiry & price*: extending a suspended service into the future also sets the service to Active and unsuspends the VPS.
- The per-minute monitor also releases any VPS that is still suspended while its service is active (safety net, skips DDoS and traffic holds — those keep their own release buttons).
- `unsuspendServer` no longer fails when the VPS is already running.

## 4.6.9 — default expiry time setting

**Added**

- **Settings → Billing → Default expiry time** (24 h, `HH:MM`, empty = none). In Dashboard → *Edit expiry & price* it is the time of day a **new** expiry starts at: a service that had no expiry (when you pick its first date) and a service whose expiry already passed and is extended with *Quick extend*. An expiry that already exists keeps its own time. The window's help text shows the default and the time zone.

## 4.6.8 — expiry date & time in "Edit expiry & price"

**Fixed**

- The Dashboard window now sets the expiry **date and time** (it used a date only and stored it as 00:00, so even a price-only edit dropped the time of day and moved the expiry earlier). When the expiry is left unchanged (same minute) the stored value is not touched at all. Quick extend keeps the time of day (from now when the expiry has already passed). The time zone shown is the application's (`app.timezone`).

## 4.6.7 — Console fixes, gateway and subnet mask in customer e-mail

**Added**

- The customer login e-mail (new VPS, reinstall, password change) now also shows the **Gateway** and **Subnet mask**
  (IPv4 as 255.255.255.0, IPv6 as /64), taken from the IP's gateway or its IP pool.

- **Customer chooses the IPv4 at checkout.** New product setting **Customer chooses IPv4** (Server tab). The order form then shows a
  list of free IPv4 addresses (cluster-wide pools, plus the pinned node's pools) with *Automatic* as the default. The chosen address
  is assigned at provisioning; if it was taken in the meantime another free IPv4 is assigned and a warning is logged.

**Fixed**

- Console: noVNC is now imported from `core/rfb.js` (the browser ES module) instead of `lib/rfb.js`.
- The header **Console** button opens the normal console page. The popup URL (`/console/popup`) redirects there, and the
  "Open in window" button was removed, because the popup rendered without styling inside the Citadel theme.

**Upgrade notes**

- No migration. Replace the files, run `composer dump-autoload`, `php artisan view:clear` and `php artisan queue:restart`.

## 4.6.0 — Change expiry date and price from the Dashboard

**Added**

- **Dashboard → customer → VM → Edit expiry & price.** A window to change the **expiry date** and the **renewal price** of that
  customer's service. *Quick extend* moves the date forward by 7 days / 1 / 3 / 6 / 12 months (from the current expiry, or from today
  when it already passed). Needs the VirtPanel *update* permission.
- Only that one service changes. The plan in the product catalog and invoices that already exist are not touched.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 4.5.0 — Dashboard with customers and their VMs

**Added**

- **VirtPanel → Dashboard** (new page). All numbers in one place and a customer list:
  - Numbers: customers, VMs, suspended, expiring in 7 days, expired, orphan VMs, DDoS holds, IP requests waiting.
  - Cards: VMs expiring in the next 30 days (expired on top), clusters & nodes with VM counts and reserved resources,
    IP address usage (total / used / free / reserved), top traffic this cycle, recent tasks.
  - **Customers:** search (name, email, VM, IP, plan, VMID), filters (All / Active / Suspended / Expiring soon / Expired). A customer opens
    up to their VMs with plan, product, expiry date (and days left), price, IP (click to copy), cluster / node / VMID, vCPU / RAM / disk,
    traffic bar, service number, status, DDoS / traffic holds, and buttons to open the VM, the service and the customer.
  - Database only: the page never calls Proxmox, so it opens fast.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear` (and `php artisan optimize:clear` if the new menu entry does not show).

## 4.4.0 — IP boxes fill the row on desktop too

**Changed**

- **Desktop:** the IP box now takes the whole row width, like on the phone. The separate *Status* column is gone (the badge is in the box
  on every screen size), so nothing squeezes the box from the side.
- **Compact details on wide screens:** the fields flow into several columns, and the buttons keep their normal size instead of stretching
  across the whole row. On phones the buttons still stretch to the box width.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`. If the *Columns* menu looks old, reset it there.

## 4.3.1 — Softer outlines on the IP boxes

**Changed**

- The border of each IP box, the arrow button and the divider inside the box are now thin and soft (much less bright, especially in dark mode).
  The box border gets slightly clearer only on hover.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 4.3.0 — Every IP in its own box, arrow button on the right

**Changed**

- **Each IP sits in its own bordered box** (IP + copy icon + status badge). Opening the details shows them inside the same box.
- **The Details button is now just an arrow on the right side** of the box (no text). Click it to open / close.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 4.2.1 — IP card fits the full row on phones

**Fixed**

- **IP card uses the full width** of the row. Under 768 px the *Status* column is hidden and its badge sits next to the IP, so the card
  is no longer squeezed.
- **Text no longer overlaps:** the details are label / value rows (label left, value right) that wrap long names, and the buttons
  stretch across the card width.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`. If the *Columns* menu looks old, reset it there.

## 4.2.0 — IP details as a card

**Changed**

- **IP Storage: the open IP is a card** like the server cards: label / value in two columns, a divider and the buttons underneath
  (outlined Scan, Edit, Move to pool, Out of pool, MAC; solid red Remove). Click the IP to copy it, *Details* opens the card.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 4.1.0 — Compact IP details, Move to pool for every IP, Remove button

**Changed**

- **IP details are compact:** smaller text, two columns, no repeated lines (same VM / same MAC / "Found on" note are shown once).
- **Move to pool** is on every IP, also IPs that a VM uses (the VM keeps the IP; the IP must be inside the pool subnet).
- **Remove** button (was *Delete*): removes the IP from the panel only. Nothing is changed on Proxmox or on the VM.
- The pool button for free IPs in a pool is now called *Out of pool*.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 4.0.0 — Nicer IP details, click to copy

**Changed**

- **IP Storage: click the IP and it is copied** (shows "Copied"). The details now open with the **Details** button next to the IP.
- **Details look better:** a clean box with labelled fields (Status, Pool, Series, Gateway, Used by, Found on VM, MAC, MAC on VM, Note),
  status as a coloured badge, and bigger, normal-size buttons (Scan, Edit, Move to pool, Remove from pool, Generate / New MAC, Delete).
- **Click the MAC (and the MAC found on the VM) to copy it.**

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 3.11.0 — Click an IP to open its buttons, Detect from clusters is back

**Changed**

- **IP Storage list = IP + Status only.** Click an IP and its details and buttons (Scan, Edit, Move to pool, Remove from pool,
  Generate / New MAC, Delete) open directly underneath it; click again to close. No action column any more, so the list is short
  on phones too. Pool, Used by, MAC, MAC on VM, Found on VM, Gateway, Cluster, Added from and Note are in the *Columns* menu.
- The phone-only *Details* column from 3.10.0 is gone (the open IP shows the same details).

**Added back**

- **Detect from clusters** in the IP Storage header, as in 3.8 (reads every VM and adds the IPs it finds). *Scan all IPs* and the
  Scan button on each IP stay: they only refresh the IPs already stored.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`. If the *Columns* menu still shows the old choice, reset it
  there (the choice is remembered per browser session).

## 3.10.0 — Scan buttons for IP Storage, compact on phones

**Added**

- **Scan button on every IP** (row, icon button) and **Scan all IPs** in the header (bulk action: *Scan selected*). They re-read the
  IPs that are already in IP Storage and refresh the VM, cluster, VMID, the MAC found on the VM and the status. The row Scan shows
  the result as *Free → Used* / *no change*, and reads just the one VM the IP was last seen on, so it is quick.
- Status changes it makes: an IP used by a VM the panel does not manage becomes *Reserved*; an IP whose VM no longer exists loses the
  VM link and, if the scan itself had reserved it, becomes *Free* again. Nothing is freed on a guess: a VM that still exists but whose
  IP cannot be read (guest agent off, DHCP) and clusters that cannot be reached are reported as "could not be confirmed" and left as they are.
- No IP is ever added by these buttons and nothing is changed on Proxmox.

**Changed**

- **Detect from clusters** is no longer in the IP Storage header (the scan is now limited to the IPs you already store).
  The service is still in the code if you want it back.
- **Phones:** Pool, Used by and MAC columns are replaced by one *Details* column under 768 px, the summary strip is a compact
  3-per-row grid, the series dropdown/row is narrower, row buttons are icon buttons, default page size 25.

**Upgrade notes**

- No migration. Replace the files and run `php artisan view:clear`.

## 3.9.0 — Cleaner, more professional IP Storage

**Changed** (look and feel only — no data, settings or database changes)

- **Fewer columns by default:** IP, Status, Pool, Used by, MAC. *MAC on VM*, *Found on VM*, Gateway, Cluster, Added from and Note
  moved to the *Columns* menu (remembered per admin). Search still finds the VM, its MAC, series, note and pool.
- **Status badges with icons** (Free · Used · Reserved); *Not in pool* is a quiet gray badge. IP and MAC in monospace with a
  copy button. A MAC that differs from the one on the VM is shown as a small warning icon with a tooltip, not a red column.
- **Summary strip** above the tabs: Total / Free / Used / Reserved / Not in pool (follows the picked series).
- **IP series:** a single scrollable row, or a dropdown when there are more than 7 series.
- **Header:** *Add IPs* stays the main button; *Detect from clusters* and *Generate MACs* are in an *Actions* menu.
- **Rows:** *Edit* plus a *⋮* menu (Move to pool, Remove from pool, MAC, Delete) instead of five buttons per row.
- Confirmation windows name the IP (or the number of selected IPs). Pagination 25 / 50 / 100 (default 50), friendlier empty state.
- **Note** suggestions (Customer hold, Gateway, Spare, Blacklisted, Reserved for upgrade, Test) while typing — free text still allowed.

**Upgrade notes**

- No migration. Replace the extension files and clear the view cache (`php artisan view:clear`).

## 3.8.0 — Detect IPs and MACs from the clusters, card view removed

**Added**

- **Detect from clusters** (IP Storage → header button). Reads every VM of the chosen cluster (or all active clusters) and
  puts its IPs into IP Storage together with the MAC the VM really uses: cloud-init `ipconfigN` + `netN`, plus the guest
  agent when it is on. VMs of customers are linked to their server, VMs the panel does not manage are added as *Reserved*
  (and a free pool IP they use is reserved too), so an IP is never given out twice. Nothing is changed on Proxmox.
- New IP Storage columns **MAC on VM** (red when it differs from the stored MAC) and **Found on VM** (VM name, cluster, VMID),
  a **Found on clusters** tab, and the filters *Found on cluster* and *MAC differs from VM*. Search also finds the VM's MAC and name.

**Removed**

- The **card view** and the *Table view / Card view* button in every admin list (Managed Servers, IP Requests, Clusters,
  Nodes, IP Pools, Templates, IP Storage). All lists are normal tables again.

**Upgrade notes**

- One more migration (`…000030_add_detected_fields_to_ext_virtpanel_ip_addresses`): five new nullable columns. It runs with the normal upgrade.

## 3.7.0 — IP series, nicer cards with buttons

**Added**

- **IP series in IP Storage.** Every IP has a series (IPv4 /24, IPv6 /64). A row of buttons under the tabs (*All series ·
  103.151.199.0/24 · …*, each with `free / total`) shows one series at a time, and the list is grouped by series with
  collapsible groups (the table menu can also group by *Pool*). Series and the IPs inside a series are sorted numerically.
  The search box also finds pool names, series and the VM name.
- **Designed IP cards:** big IP, status badge, a colored side line (green free · red used · orange reserved), pool, series and
  the VM that uses it, MAC underneath, and the action buttons at the bottom of the card.

**Changed**

- In **every** card list (Managed Servers, IP Requests, Clusters, Nodes, IP Pools, Templates, IP Storage) the row actions are now
  real buttons (outlined, small) on the cards; the table view keeps the plain links.

**Upgrade notes**

- One more migration (`…000029_add_series_to_ext_virtpanel_ip_addresses`): new `series` column (filled for all existing IPs).
  It runs with the normal upgrade. IPs added later by bulk inserts get their series when IP Storage is opened.

## 3.6.0 — IP Storage, a MAC for every IP, IPs of orphan VMs

**Added**

- **IP Storage** (VirtPanel → IP Storage): all IPs in one list — pool or no pool, free / used / reserved, MAC, which VM
  uses it. Tabs *All · Free · Used · Reserved · Not in pool*, card and table view, search, pool filter, *Without MAC*
  filter. **Add IPs** takes single IPs, ranges (`a - b`) and IPv4 networks (`/28`), with or without a pool.
  **Move to pool** and **Remove from pool** (free IPs only, subnet checked), reserve, edit, delete — as row and bulk actions.
- **A MAC for every IP.** Created when the IP is added (`<prefix>` + the IPv4 bytes, default prefix `02:00`; IPv6 uses a
  hash), unique, and **kept for life**: reinstalling, deleting the VM, unassigning or terminating no longer clears it
  (before, non-OVH IPs lost their MAC with the VM). A new VM or a replacement IP gets the VM's net0 / extra NIC created with
  that MAC. Manual MAC and *New MAC* in the IP edit; duplicates are refused. IPs created before this version get their MAC
  the first time they are used, or with **Generate MACs**. OVH IPs are unchanged (OVH virtual MAC).
  Settings → IP addresses: on/off switch and MAC prefix.
- **IPs of orphan VMs**: *Detect IPs* on orphan VMs (row, bulk, header button; also run by *Discover orphans*). Reads cloud-init
  `ipconfigN` and the guest agent, matches the IPs with stored ones or adds them to IP Storage ("Not in pool") with the VM's own
  MAC, and shows them on the VM. Nothing is changed on Proxmox and the firewall is not touched.

**Changed**

- *Remove from panel* on an orphan keeps its IPs **reserved** (with a note) instead of freeing them.
- Deleting an IP pool keeps its IPs in IP Storage instead of deleting them.
- The pool's *Add range* also creates the MACs.

**Upgrade notes**

- One migration (`…000028_ip_storage_support`): `ip_pool_id` becomes nullable, new `source` column, index on `mac`. It runs
  with the normal upgrade; nothing else to do. Then press **Generate MACs** in IP Storage if you want every old IP to have its
  MAC now.

## 3.5.1 — fix: HTTP 500 on the VirtPanel admin pages after 3.5.0

**Fixed**

- 3.5.0 made the VirtPanel list pages crash with "500 Internal Server Error". The new Card view / Table view switch
  declared a property named `$layout`, but Filament's `Page` class already has a static `$layout`; PHP refuses to
  redeclare it ("Cannot redeclare static ... as non static"). The property is now `$listLayout`; the URL still uses
  `?layout=table`.

**Upgrade notes**

- No migration. If you installed 3.5.0, replace it with this version.

## 3.5.0 — card layout for the admin lists (phone and desktop)

**Added**

- **Card view** is now the default for Managed Servers, IP Rotation Requests, Clusters, Nodes, IP Pools and Templates:
  one card per item with the name and status on top, then the important details (cluster · node, IPs, owner, usage
  bars, counts) — 1 card per row on phones, 2 on tablets, 3 on desktops. Search, filters, sorting, bulk selection and all
  row actions (Approve / Deny, Transfer ownership, Remove from panel, Edit …) work the same on the cards.
- **Table view / Card view** button in the page header switches back and forth. The choice is kept in the URL
  (`?layout=table`) together with the open tab and the cluster button of the Orphan tab.

**Upgrade notes**

- No migration. Prefer the old look? Press **Table view**.

## 3.4.1 — fix: IP rotation "Approve" showed "Error while loading page"

**Fixed**

- **Approve** on an IP rotation request failed to open its popup ("Error while loading page"). The replacement-IP field
  used `$this` inside a static table definition and asked Filament for the action's `$data`, which a field cannot receive.
  The popup now builds from the request row, the **Replacement IP** list follows the chosen pool and is cleared when the
  pool changes.
- The replacement list could never show any address: the address-family check compared with `=` against a `LIKE` pattern
  (`%.%` / `%:%`). It now uses `LIKE`, in the single and in the bulk approval.
- Pool / cluster ids are compared as numbers, so approval no longer depends on the database driver returning integers.

**Upgrade notes**

- No migration.

## 3.4.0 — nicer admin interface

**Changed**

- **Overview:** a row of clickable summary cards on top — clusters online, managed VMs (and how many are active),
  suspended VMs, orphan VMs, DDoS / abuse holds and IP requests waiting for approval. Orange / red when something
  needs attention; each card opens the matching list (the orphan card opens the Orphan tab).
- **Settings:** the long single page is now split into tabs (Monitoring, Traffic, Alerts, DDoS protect, IP addresses,
  Notifications, Rate limits, Email branding). The open tab is kept in the URL, so a refresh stays where you were.
- **Sidebar badges:** *Managed Servers* shows how many orphan VMs have no owner, *Requests* shows how many IP rotation
  requests are waiting for approval.

**Upgrade notes**

- No migration. Nothing to run.

## 3.3.1 — orphan VMs: cluster buttons under the Orphan tab

(Replaces the separate per-cluster tabs of 3.3.0: there is one Orphan tab again.)

**Added**

- Open **Managed Servers → Orphan** and a row of buttons appears right under the tabs: **All clusters** plus one button per
  cluster, each with its orphan count. Click a cluster to list only that cluster's orphan VMs, so clusters are never mixed.
  The choice is kept in the URL (`?cluster=ID`) and resets when you switch tabs. All row and bulk actions (Transfer,
  Remove from panel, Console …) work with any selection.

**Upgrade notes**

- No migration.

## 3.2.2 — transfer ownership: choose the billing currency

**Fixed**

- Transferring an orphan / admin VM always created the service in the shop's single default currency. The transfer form now
  has a **Billing currency** field. With a plan selected only the currencies that plan has a price for are offered;
  without one, every currency configured in Paymenter. The customer's own currency is preselected when known.
- The plan list shows each plan's prices per currency (e.g. `Monthly — USD 5.00 / EUR 4.60`), and **Price** is filled in
  automatically from the plan in the chosen currency (still editable for a special price). Leaving Price empty uses the
  plan price instead of 0. The price field shows the currency code.

**Upgrade notes**

- No migration. If a VM was transferred in the wrong currency before, create the service in the right currency by
  terminating nothing: edit the service's currency/price in Admin → Services, or ask me for a "change currency" action.

## 3.2.1 — fix: "Transfer ownership" moved a different orphan VM

**Fixed**

- Clicking **Transfer ownership** on one orphan VM could transfer another orphan instead. The **Orphan** tab query had a
  loose `orWhere`, so Filament's lookup of the clicked row (`... AND id = ?`) matched the first orphan in the list rather than
  the one you clicked. The tab filter is now one grouped condition, so every row action (Transfer, Remove from panel,
  Console, bulk actions) acts on exactly the VM you picked.

**Upgrade notes**

- No migration. If you transferred orphans before this fix, check Admin → Services for any VM that ended up with the wrong
  customer. Use **Transfer ownership** on that VM to move it to the right account.

## 3.2.0 — clearer alert mails, logo upload, remove orphans from the panel only

**Changed**

- **Customer alert e-mails rewritten.** Every alert (CPU, memory, disk, server down / back online, auto-restart, traffic,
  DDoS / outbound hold) now names the server in the title, says what happened in plain words with the real numbers, and
  has a **What you can do** box with concrete next steps. The mail has a colored badge (Action needed / Warning /
  Information), a time row and a clearer footer. Test e-mails now say clearly that nothing is wrong.

**Added**

- **Logo upload** in VirtPanel → Settings → Email branding. Upload a PNG / JPG / WebP / GIF (max 2 MB) instead of pasting a
  URL. Order used: uploaded logo → Logo URL → Paymenter's own logo. A replaced or removed logo is deleted from storage.
  Needs the usual `php artisan storage:link` (Paymenter's own uploads need it too).
- **Remove from panel** for orphan VMs (row action, server page and bulk action). Only the panel entry is deleted — the VM is
  **not** stopped or destroyed on Proxmox. Removed VMs are not imported again by **Discover orphans**; tick
  *Also re-import VMs I removed earlier* in that dialog to bring them back. Customer and admin VMs cannot be removed this
  way (use Terminate for those).

**Upgrade notes**

- No migration. Nothing to run.

## 3.1.0 — "My servers" dashboard replaced by "Shared servers"

**Changed**

- The combined **My servers** dashboard (`/virtpanel`) is gone. Own servers stay in the Paymenter services list.
- New page **Shared servers** (`/virtpanel/shared`): only the servers other customers shared with the user — cards with status,
  CPU / RAM, what the user may do, who shared it — plus waiting invitations with an Accept button and a search box.
  The theme links to it from the sidebar.
- The breadcrumb on a server page goes back to the Paymenter services list for the owner and to **Shared servers** for a
  shared user.

## 3.0.1 — floating "Shared servers" button removed

**Removed**

- The floating **Shared servers (n)** button on the client pages (and the middleware behind it). Servers shared with a user
  are reached from **My servers** (`/virtpanel`), which the theme / menu links to.

## 3.0.0 — "My servers" dashboard

**Added**

- **`/virtpanel` — My servers.** One page with every VPS the user owns **and** every VPS shared with them:
  summary tiles (total / running / stopped / shared), filter tabs (All / Mine / Shared with me), search by name, IP or
  system, and a card per server with status, IP, system, CPU and RAM bars, traffic against the allowance and, for
  shared servers, who shared it and what is allowed. Tap a card to open the server. Waiting invitations sit on top
  with an Accept button. One Proxmox request per cluster (cached 15 s) feeds all cards.
- The server pages' breadcrumb now links back to **My servers**.

**Changed**

- `/virtpanel/shared` now redirects to the dashboard (shared filter); the separate Shared page was removed.

## 2.9.1 — shared servers are now findable

**Fixed**

- A server shared with a user never showed up on that user's dashboard, so they could not open it. Users who have a shared
  server or a waiting invitation now get a **Shared servers (n)** button on the client pages that opens the
  **Shared with me** page. That page also lists waiting invitations with an **Accept** button (accounts with a verified
  e-mail address; others still use the link in the e-mail). Accepting opens the server straight away.

## 2.9.0 — outbound traffic protection

**Added**

- **Outbound protection** next to the inbound DDoS protection (VirtPanel → Settings → DDoS & traffic abuse auto-protect,
  off by default): when a VPS **sends** more than the outgoing threshold (Mbps) for the chosen minutes, it is **stopped**
  (unplugging it would leave the abuse running inside) and started again automatically after the hold. The same
  escalation as inbound applies (1st / 2nd hold, then stays stopped for review). The customer gets a mail and a banner
  worded for outbound abuse, the admin an e-mail, and the attack log has a Direction column (Inbound / Outbound).
  The product's "DDoS auto-protect" checkbox and the per-server exclusion cover both directions.

**Upgrade notes**

- New migration `2026_11_09_000027` (adds `ddos_out_over_count` and the event `direction`) — run `migrate`.

## 2.8.0 — phone menu drawer, live usage polling removed

**Changed**

- **Phones / tablets:** the row of sections (Overview, Graphs, Console …) is replaced by a **Menu** button that opens a
  slide-in sidebar drawer (server name on top, big tap targets, current page highlighted). It closes on selection,
  by tapping outside, with the X or Esc. Desktop keeps the sidebar as before.
- **Removed** the live resource polling added in 2.7.3 — the overview refreshes as before (only while a power action
  runs). The 30 s guest-agent cache and the smooth bar animation that came with it are gone too.

## 2.7.3 — live resource usage

**Changed**

- The overview now refreshes CPU, memory, disk, status and uptime on its own while the tab is visible: every 5 s while
  the server runs (3 s during a power action, 15 s when it is off), with no page reload. Each refresh reads Proxmox
  without the 10 s cache, and the bars move smoothly. Polling pauses while the tab is in the background.
- The guest-agent network lookup used by the overview is cached for 30 s so the faster refresh does not hammer the guest.

## 2.7.2 — reinstall page order + confirmation popup

**Changed**

- Reinstall page: "Confirm reinstallation" is now above "Choose your operating system".
- Clicking **Reinstall server** opens a confirmation popup (server name and chosen template, Cancel / Yes, reinstall).
  Nothing is erased until the customer confirms there.

## 2.7.1 — nothing pre-selected on Reinstall

**Changed**

- No template is pre-selected any more: a template turns green only after the customer clicks it, and the Reinstall
  button stays disabled until one is chosen.

## 2.7.0 — client page polish

**Added / changed**

- **Traffic page — Bandwidth chart with Hour / Day / Week / Month tabs.** Hour and Day show the server's live network
  rate per interval (incoming and outgoing stacked); Week and Month show the daily totals that are counted for the
  allowance. Tap a bar to see its exact numbers (works on phones), totals for the range above the chart.
- **Reinstall:** the chosen template turns green with a check mark.
- **Network:** the server's MAC address now has a copy button.

## 2.6.4 — fix: Monitoring page error

**Fixed**

- The admin Monitoring page failed with `Class "…\Admin\Pages\AdminNotifier" not found` (a missing import since
  2.5.2). It loads again. Every PHP file was re-checked for missing imports.

## 2.6.3 — Monitoring page shows its error

**Fixed**

- The admin Monitoring page no longer ends in a bare "500 Server Error" when its data cannot be loaded (typically
  because the migrations of an upgrade were not run). It now shows the actual error message and the command that
  fixes the usual cause.

## 2.6.2 — traffic counting safety net

**Changed**

- The Traffic page now takes a reading itself when the monitor has not measured the server for 90 seconds, so
  traffic is counted (and the page is not stuck at zero) even when the Paymenter cron / scheduler is missing.
  Limit enforcement, DDoS auto-protect and alerts still need the monitor to run every minute.

## 2.6.1 — live uptime

**Changed**

- The uptime on the overview now shows days, hours, minutes and seconds (`3d 4h 12m 09s`) and keeps counting every
  second in the browser, without extra Proxmox requests. A fresh reading from Proxmox resets the counter's base, so
  it never drifts.

## 2.6.0 — shared access

**Added**

- **Shared access.** A customer can invite another user to a VPS from the new **Access** tab and tick, per feature,
  what that user may do: power buttons, console, graphs, network, firewall, snapshots, backups, reinstall,
  settings (hostname / auto-start / root password), task history, traffic, alerts. The invited user accepts through
  the link in the e-mail, logged in with the invited address (this proves they own the inbox); invitations expire
  after 7 days and can be re-sent. The owner can change the ticks or remove access at any time, and it takes effect
  on the user's very next click. Up to 10 people per server. New cluster feature `sharing` (on by default).
- **Shared with me** page (`/virtpanel/shared`) lists the servers other customers shared with you.
- Tabs and pages a shared user has no tick for are hidden and refused (403) — enforced in the route middleware,
  on page load and on every Livewire update.
- Always owner-only: the Access tab, IP rotation requests, buying / releasing IPs and the admin-console privacy
  switch. Billing and cancelling stay in Paymenter and are not reachable for shared users.
- Trail: tasks now record who started them (shown as "by name" when it is not the owner and in the admin task list);
  the owner gets an e-mail when someone accepts access and when a shared user changes the root password or starts a
  reinstall. Admins see and can remove shares under the server's **Shared access** tab.
- If a service changes owner, shares granted by the previous owner stop working.

**Upgrade notes**

- New migrations `2026_11_08_000025/26` (shares table, task actor column).
- The client routes now use the `EnsureServiceAccess` middleware instead of `can:view,service`.

## 2.5.3 — test e-mail buttons

**Added**

- Client **Alerts** page: "Send test e-mail" (account address + the extra address typed in the form).
- Admin **Settings → Admin alert e-mail**: "Send test e-mail" button next to the field; it uses the address(es)
  currently typed, saved or not, and reports a failed send instead of hiding it.

## 2.5.2 — alerts are e-mail only

**Changed**

- Removed the Discord and Telegram options (customer Alerts page and admin notifications). Alerts are delivered by
  e-mail only: to the account owner plus one optional extra address per server.
- Administrator notifications now go by e-mail to the new **Admin alert e-mail** setting (one or more addresses,
  comma-separated); the per-event switches are unchanged. The old webhook / Telegram settings are ignored.

## 2.5.1 — mobile layout of the new pages

**Fixed**

- Traffic, Alerts and the extra-IP parts of the Network page, plus the admin Monitoring page, used utility classes
  that the theme / admin build does not always ship, so on phones the grids, button rows and tables broke. They now
  use their own responsive CSS: single column on phones, stacked full-width buttons, a 30-day chart that fits the
  screen, long alert text that wraps, and tables that scroll inside their own box instead of the whole page.

## 2.5.0 — traffic quotas, alerts, DDoS auto-protect, multiple IPs

**Added**

- **Traffic quota.** Per-VPS monthly traffic is measured every minute from Proxmox's network counters (restart-safe),
  against a limit set per product (`traffic_limit_gb`), per order (configurable option with the same env variable),
  per server (admin override) or globally. Counts outgoing traffic by default so attacks do not eat the quota
  (switchable). At 80% (configurable) and 100% the customer is e-mailed; at 100% the admin picks: warn only,
  throttle the NIC rate, or suspend. Restrictions lift by themselves when the cycle resets or the limit is raised.
  New client **Traffic** tab: usage bar, in/out totals, reset date and a 30-day chart.
- **Alerts.** CPU, memory, disk (needs the guest agent), downtime (not for VMs you stopped yourself) and traffic alerts
  by e-mail, optional extra e-mail, the customer's own Discord webhook or Telegram bot, with cooldowns, a recovery
  notice, optional auto-restart (max 3/hour) and an alert history. New client **Alerts** tab.
- **Admin notifications.** Discord / generic JSON webhook and Telegram for: new VPS, provisioning failed, traffic limit
  reached, DDoS events, node offline / storage ≥ 90%, VPS down, IP pool running low.
- **DDoS auto-protect (off by default).** Sustained inbound traffic above a threshold takes the VPS offline — network
  unplugged (default, the VM keeps running) or stopped — and brings it back automatically. Escalation: 1st attack
  30 min, 2nd 120 min, 3rd = stays stopped + suspended until an admin releases it (all configurable). Customer
  banner with countdown, e-mail, attack log, per-server / per-product exclusion, manual release.
- **Multiple IPs per VPS.** Admin assign/unassign now also adds/removes a dedicated virtual NIC (net1, net2, …) with its
  own cloud-init `ipconfigN` and per-NIC anti-spoof ipset; extra IPs ordered at checkout (`ipv4` / `ipv6`
  configurable option) are provisioned on the NIC layout too, and bumping the option on an existing service adds
  the missing IPs from the pools (never removes any). `max_ips` per product, optional customer "Buy extra IP"
  button (leads to the Paymenter upgrade page), optional customer "Release IP" (cluster feature `ip_release`, off
  by default), NIC badge per address.
- **Admin → Monitoring** page: health checks, DDoS holds, traffic leaderboard, over-limit list, traffic per node, IP pool
  stock, attack log, alert log, "Run monitor now" and an optional token-protected cron URL.
- New cluster features: `traffic`, `alerts`, `ip_buy`, `ip_release` (off by default).

**Changed**

- Anti-spoof ipsets are now maintained per NIC (`ipfilter-net0`, `ipfilter-net1`, …).
- Settings reads are cached for 5 seconds per process.

**Upgrade notes**

- Needs the standard Paymenter cron (`php artisan schedule:run` every minute). Without it use the cron URL under
  VirtPanel → Monitoring.
- Extra IPs on OVH virtual MACs sit on separate NICs; a guest with several default gateways may need policy
  routing. Set "Applying extra IPs" to *Bookkeeping only* to keep the old behaviour.
- New tables / columns are created by the migrations on upgrade (`2026_11_06_00002x`).

## 2.4.2 — plan is required on orphan transfer

**Changed**

- Orphan transfer now requires a billing plan (when the product has plans). Services without a plan crash
  Paymenter's own service pages (client and admin).

## 2.4.1 — transferred orphan service page 500

**Fixed**

- Transferring an orphan created a service without a billing plan, and the customer's service page crashed (HTTP 500).
  The transfer form now has optional Billing plan, Expiry date and Price fields, so the service is complete.
  (The PNC theme 1.1.1 also stops crashing on services that have no plan.)

## 2.4.0 — transfer any VM to another account

**Added**

- **Transfer ownership now works for every VM**, not only orphans. Pick the new customer (search by name or
  email) and the Paymenter service moves to that account: billing, renewals and client-area access follow
  the new owner. Invoices already issued stay with the previous owner. Available on the Servers list and on
  the server page. Orphan / admin VMs keep the old flow (customer + product, a service is created).
- The action is written to the Laravel log (server, service, from user, to user).


## 2.3.2 — orphan transfer popup

**Fixed**

- "Transfer ownership" on an orphan VM crashed the modal with "Error while loading page" (HTTP 500).
  The Customer dropdown loaded every user with `orderBy('name')`, which fails when `name` is not a real
  column. It is now a search box (name / first name / last name / email) that works on any Paymenter version.


## 2.3.1 — real disk usage

**Fixed**

- Disk usage always showed 0 for QEMU VMs. Proxmox does not report used disk for QEMU in
  `status/current`, so the extension now reads it from the QEMU guest agent (`agent/get-fsinfo`),
  in the client overview and in the admin server page. If the agent is not running (or the VM is
  stopped) the bar shows "—" with the total size instead of a wrong 0%.
  Needs `qemu-guest-agent` inside the VM and the VM.GuestAgent.Audit privilege on the API token.


## 2.3.0 — branded customer emails (logo + login details)

**Added**

- **Branded HTML email** sent to the customer on three events: new VPS installed,
  VPS reinstalled, and root password changed from the client area. Each mail
  carries the company logo and the server details: hostname, IP (+ IPv6 / all
  IPs), username, password, node/VMID, SSH line and a "Manage your server" button.
- **Admin → VirtPanel → Settings → Email branding**: logo URL, company name,
  footer text and a toggle to leave the password out of the mail. With no override
  the Paymenter company name and logo are used.

**Changed**

- The seeded `virtpanel_server_installed` notification and the core
  `new_server_created` mail on reinstall are replaced by the branded mail
  (the core mail for a fresh order still goes out as before).
- Mail failures are reported and swallowed — they never fail provisioning,
  a reinstall job or a password change.

## 2.2.0 — new client interface (light + dark)

**Changed**

- Client area redesigned: left sidebar navigation (top tabs on mobile), breadcrumb,
  server header card, one-row power actions, SSH / primary IP / hostname tiles,
  resource usage with IP addresses side by side, and a specifications card.
- Full light and dark theme. The palette is scoped to the extension (`.vp-app`) and
  follows Paymenter's `.dark` class; all inner pages (graphs, backups, snapshots,
  network, firewall, reinstall, settings, tasks) inherit it.
- Shell styling is plain CSS inside the layout component, so no Tailwind rebuild is
  required for the new look.
- No change to Livewire components, services, routes or database.

## 2.1.1 — ship the citadel modal fix, honest API errors, POST retry

**Fixed**

- **Power actions dead on citadel** — citadel's layout never rendered
  `<x-confirmation />`, so the Start/Stop/Shutdown/Reboot/Reset confirm dialog
  had nothing to open. The layout now renders it, and the component's confirm
  dialog is self-contained, so actions work on every theme.
- **"Error while loading page" on power actions** — Proxmox POST/DELETE calls
  had no retry (reads did), so one dropped socket on a busy host 500'd the
  exact actions customers press most. Writes now retry like reads.
- **Failures were anonymous** — `Could not … please try again` hid the Proxmox
  reason. Toasts now carry the API error (endpoint + status), e.g. a 403 makes
  an expired/under-privileged API token obvious.
- **Confirmation modal Confirm button** — citadel's modal used an invalid
  `::disabled` Alpine binding; corrected to `:disabled`.

**Changed**

- Extension directory/namespace is `VirtPanel` (renamed in 2.0.0); the repo now
  ships the renamed tree and the VirtPanel feature tests.

## 2.1.0 — power actions on citadel, root-password change, install mail, node discovery

Found while testing the full customer flow on the citadel theme (mobile) and
against a live cluster.

**Fixed**

- **Power buttons did nothing on the citadel theme** — citadel's layout never
  rendered the `<x-confirmation />` component every confirm-gated action
  (start/stop/reboot/reset) waits on, so tapping a power button opened no
  dialog and fired nothing. The default/modernize layouts render it; citadel
  now does too. Rebuilt `public/citadel/`.
- **Power action grid on phones** — the five power buttons overflowed on
  narrow screens; they now wrap into a 2-column grid on mobile and a flex row
  from `sm:` up.
- **Stale connection card after a VM reboot** ("IPs disconnected") — the
  overview showed only the local address snapshot. It now reads the live
  guest interfaces through the QEMU agent (falling back to the snapshot when
  the agent is not running), so DHCP/duplicate-detection churn after a reboot
  reflects the guest's truth.

**Added**

- **Root password change (client Settings)** — a new card sets the password
  through the QEMU guest agent when it runs (applies immediately inside the
  guest) and falls back to `cipassword` (picked up at the next reinstall).
  Includes a random-password generator, is rate-limited, and is gated by a
  new per-cluster **Change root password (settings)** feature toggle
  (default ON for existing rows).
- **"VPS installed" mail** — provisioning now sends a dedicated
  `virtpanel_server_installed` notification with the full connection block:
  hostname, main IP (+ IPv6, + all IPs when several), username, **password**,
  node/VMID and a ready-to-copy SSH line. The template is seeded idempotently
  on install/upgrade and respects notification preferences;
  `in_app_url` deep-links to the service. The core `new_server_created` mail
  still goes out unchanged.
- **Discover nodes (easy node add)** — new **Discover nodes** action on
  VirtPanel → Overview syncs every active cluster in one click and reports
  how many new nodes were imported, so a freshly added hypervisor appears as
  a selectable node without visiting each cluster's edit page.

**Tests**

- The six `ProxmoxVE*` test files were still targeting the pre-rename
  namespace (fatal on `Class ...ProxmoxVE not found`); they now target
  VirtPanel and pass: 58 tests / 467 assertions green.

## 2.0.0 — renamed to VirtPanel

**Breaking rename.** The extension was called ProxmoxVE; it is now **VirtPanel**.
Everything that carried the old name has moved: directory, PHP namespace, class,
route names and URLs, admin slugs, view namespace, language files, CSS asset and
the twelve database tables.

### Upgrading an existing install

The extension identifier is stored in the database and maps directly to the
directory and class name:

```php
'\Paymenter\Extensions\' . ucfirst($type) . 's\' . $extension . '\' . $extension
```

so the rename cannot migrate itself — after the rename, `ProxmoxVE` no longer
resolves to a class. Do these two steps in order:

1. **Repoint the extension record.** Replace `ProxmoxVE` in the `extensions`
   table so products keep their link:

   ```sql
   UPDATE extensions
      SET extension = 'VirtPanel', name = 'VirtPanel'
    WHERE extension = 'ProxmoxVE';
   ```

2. **Run migrations.** `2026_08_04_000018_rename_proxmoxve_tables_to_virtpanel`
   renames `ext_proxmoxve_*` → `ext_virtpanel_*` in place, preserving all data.
   It is a no-op on a fresh install.

```bash
php artisan migrate --force --path=extensions/Servers/VirtPanel/database/migrations
php artisan optimize:clear && php artisan config:cache && php artisan route:cache
```

Nothing else needs changing — the old `ext_proxmoxve_*` tables are renamed, not
recreated, and no column or row is touched.

### What moved

| Before | After |
|---|---|
| `extensions/Servers/ProxmoxVE/` | `extensions/Servers/VirtPanel/` |
| `Paymenter\Extensions\Servers\ProxmoxVE` | `Paymenter\Extensions\Servers\VirtPanel` |
| class `ProxmoxVE` | class `VirtPanel` |
| `proxmoxve::` view namespace | `virtpanel::` |
| `proxmoxve.{route}` | `virtpanel.{route}` |
| `/proxmoxve/{service}` | `/virtpanel/{service}` |
| `/admin/proxmoxve-servers` | `/admin/virtpanel-servers` |
| `/admin/proxmoxve-settings` | `/admin/virtpanel-settings` |
| `/admin/proxmox-overview` | `/admin/virtpanel-overview` |
| `ext_proxmoxve_*` (12 tables) | `ext_virtpanel_*` |
| `resources/lang/en/proxmoxve.php` | `resources/lang/en/virtpanel.php` |
| `resources/css/proxmoxve.css` | `resources/css/virtpanel.css` |
| class `ProxmoxOverview` | class `VirtPanelOverview` |
| class `ProxmoxVEPolicy` | class `VirtPanelPolicy` |

### Deliberately NOT renamed

The extension still integrates with **Proxmox VE**, so references to the
hypervisor and its API keep their names: `ProxmoxApiClient`,
`ProxmoxApiException`, `InteractsWithProxmox`, the "Proxmox VE 7 and 8"
compatibility note, and prose such as "Provision and manage Proxmox VE QEMU
virtual machines".

### Also in this release

- The `VirtPanel → Overview` page now has a pinned slug so its URL is
  `/admin/virtpanel-overview`, matching `virtpanel-servers` and
  `virtpanel-settings`. Filament would otherwise derive `virt-panel-overview`
  from the class name.

### Verified before release

Full lifecycle re-run against a live Proxmox VE 8.4.21 host after the rename:
provision (10.9 s, active, both IPs assigned), VM confirmed running, terminate
(record deleted, IPs released, VM destroyed). All 20 admin and customer pages
load over HTTP. Table rename verified as lossless: 114 rows across 12 tables
identical before and after.

### Carried over from 1.4.x

Console relay support, admin-configurable rate limits, and the non-blocking
cluster connectivity check.

## 1.4.2 — Live Proxmox integration fixes

Found while running the full create → manage → destroy pipeline against a real Proxmox VE 8.4 host.

**Fixed**

- **Async tasks never completed (critical)** — `ProxmoxApiClient` cached every GET response for the lifetime of the client, so `waitForTask()` re-read the first "running" status forever. Every clone, destroy, snapshot, rollback and disk resize therefore hit its timeout, and the failed provisioning rollback left orphaned VMs behind on the host. Reads now carry a real expiry, task polling always bypasses the cache, and any write invalidates the cached reads for that cluster.
- **DELETE requests rejected (critical)** — parameters were sent as a request body, which Proxmox rejects with `HTTP 501 Unexpected content for method 'DELETE'`. Terminate, rollback, reinstall, snapshot delete and backup delete were all broken. DELETE parameters now travel in the query string.
- **IP rotation approval always failed** — `IpRotationService` wrote a `pool_id` attribute that does not exist on `ext_virtpanel_ip_rotation_requests`, so every approval died on an unknown-column error and left the swap half-applied. It now writes `ip_pool_id` (and the relation is keyed correctly).
- **Anti-spoof firewall desynced on IP change** — the ipset diff compared `/32`-suffixed values against the plain addresses Proxmox stores, so a sync deleted entries it should have kept and re-POSTed entries that already existed (rejected with HTTP 400). Comparisons are normalised, and the ipset is now re-pinned whenever a server's address assignments change (rotation, pool migration, manual assign/unassign) or when the VM already runs ipfilter.
- **IP rotation could replace an IPv4 with an IPv6** — `approve()` accepted any free address from the chosen pool, so rotating a v4 could hand the customer a v6 (or vice versa) and silently drop the address family they were using. Replacements are now constrained to the same family, both in the service and in the admin pickers.
- **Disk size parsing** — `VmService::diskSizeGb()` only understood `size=…G`, so disks reported in `M` (e.g. `size=3584M`) parsed as 3584 GiB and were never grown. All of K/M/G/T are handled.
- **Flaky reads failed whole operations** — a dropped connection on an idempotent GET now retries a few times instead of aborting a provisioning run.

**Changed**

- Each IP-rotation replacement now runs in its own transaction, so a failure rolls that request back completely instead of leaving the address detached while the request stays pending.

**Verified**

- Full create → configure → manage → destroy pipeline exercised against a live Proxmox VE 8.4 host: provisioning, cloud-init networking (IPv4 + IPv6 in the guest), SSH with the issued password, guest agent, power actions, native snapshots (create/rollback/delete), vzdump backups, reinstall, upgrade, suspend/unsuspend, terminate with IP release, admin VM creation, per-node stock limits, the checkout stock gate, IP rotation (request/approve/deny/cancel plus the family guard) and pool migration.

## 1.4.1 — Admin VM console fix

**Fixed**

- The **Open console** action on admin/orphan servers now uses the admin chromeless console route instead of the customer console route (which requires a linked service).

## 1.4.0 — Admin-created VMs & per-node stock limits

**Added**

- **Admin VM creation** — new **Create VM** action on Proxmox VE → Managed Servers lets staff provision VMs that are not tied to a Paymenter product or customer. These VMs live in a new **Admin** tab and expose the full server details / console / power controls from the admin panel.
- **Per-node stock limits** — nodes can now enforce optional caps on VMs, CPU cores, memory and disk. When enabled, purchases and admin VM creation are blocked if the target node cannot fit the requested resources.
- **Stock-aware checkout gate** — the checkout hostname field now validates that the selected cluster/node has enough stock before the order is accepted.
- **Direct admin/orphan termination** — VMs without a linked Paymenter service can now be terminated directly from the Managed Servers grid and detail page.

**Changed**

- `ProvisioningService` now exposes a shared `provisionServer()` pipeline used by both customer and admin provisioning.
- `Server::isOrphan()` no longer treats admin VMs as orphans.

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
- **Admin chromeless console** — new `/admin/virtpanel-servers/{server}/console` route opens noVNC for admins, respecting the privacy toggle.
- **Bulk IP/MAC operations** — IP pool address manager now supports bulk Set MAC, Clear MAC, Reserve, and Unreserve.

**Changed**

- `ext_virtpanel_servers.service_id` is now nullable to support orphan servers.
- Locked `service` and `server` Livewire properties on the client base component.
- Active tab text is forced white in dark mode.

## 1.3.7 — Configurable rate limits & Proxmox VE Settings tab

**Added**

- **Proxmox VE Settings admin page** — new tab under the Proxmox VE group (navigates to `/admin/virtpanel-settings`) where admins can customize rate limits.
- **Settings storage** — new `ext_virtpanel_settings` key/value table with defaults seeded on install/upgrade.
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

- **Admin overview URL** — `/admin/virtpanel` now 301-redirects to the real Filament page at `/admin/virtpanel-overview`.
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
  `<x-virtpanel::console-shell>` resolves.
- **Console ticket exception flow** — `connect()` now returns after a ticket failure
  instead of dispatching with an undefined session.
- **Extension upload** — core `UploadExtensionService` now uses `File::moveDirectory()`
  instead of `rename()`, fixing cross-filesystem uploads.

**Tests**: 54 extension tests passing (448 assertions).

## 1.1.0 — OVH integration

**Added**

- **OVH accounts** (`OvhAccount` model + admin resource, own permission keys
  `admin.virtpanel.ovhAccounts.*`): regional endpoint (OVH/Kimsufi/So you Start, EU/CA/US),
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

**Schema**: migrations 000009–000013 (`ext_virtpanel_ovh_accounts`, `ext_virtpanel_ovh_purchases`,
`nodes.ovh_account_id`/`ovh_service_name`, `ip_pools.node_id`, `ip_addresses.mac`/`rdns`/`ovh_managed`).

**Tests**: 23 new (OVH backend + OVH UI) — 54 extension tests total, full project suite at 111.

## 1.0.0 — initial release

Proxmox VE QEMU provisioning (template full-clones, cloud-init, IP pools with anti-spoof),
admin resources (clusters/nodes/templates/pools/servers), client area (overview, graphs,
console, backups, snapshots, network, firewall, reinstall, settings, tasks), per-cluster
client-area feature toggles.
