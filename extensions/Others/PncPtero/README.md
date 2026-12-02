# PncPtero (Paymenter extension, type: Others)

1. Customer page `/game-dashboard` (also a "Game Servers" link in the client navigation): server cards, live CPU/RAM/disk/network,
   Start/Stop/Restart, expiry and unpaid invoices. Billing is read from Paymenter.
2. Admin page (Admin sidebar > "Game Servers"): every server on the Pterodactyl panel with its Paymenter service and customer,
   highlights servers NOT linked to a Paymenter service, search/filter, on-demand live state, links to the Paymenter service and the panel.

No tables, no migrations, no core/vendor edits.

## Install
1. If you installed the earlier "PterodactylDashboard" build: disable it in Admin > Extensions and delete its folder.
2. Copy this folder to `/var/www/paymenter/extensions/Others/PncPtero`
3. `cd /var/www/paymenter && php artisan optimize:clear`
4. Admin > Extensions > Others > PncPtero: fill the settings and enable. Run `php artisan optimize:clear` again.
5. Admin page access uses the permission `admin.pncptero.view`. Root/full-permission admins have it; for other roles tick it under Admin > Roles.

## Pterodactyl credentials
- Application API key: "Servers: Read". Maps Paymenter service id <-> server (`external_id`) and lists all servers for the admin page.
- Client API key: create a dedicated root-admin user in Pterodactyl, log in as it, create a Client API key
  (Account > API Credentials), restrict "Allowed IPs" to the Paymenter server. Stored encrypted, used server-side only.

## Linking servers to services
A server is "linked" when its Pterodactyl `external_id` equals the Paymenter service id (what Paymenter's Pterodactyl
extension sets on creation). Servers created some other way show up as "Not linked" on the admin page.

## Security notes
- Customer endpoints load the service with `user_id = logged-in user`; other ids give 404.
- Power actions: only start|stop|restart, only for `active` services, 5 s per-service lock, throttle 10/min, POST + CSRF.
- Admin page: fail-closed permission check on page and on every Livewire action; only known server identifiers are queried.
- Panel errors are logged (status + path only); browsers see generic messages. Power actions are audit-logged.

## Limits
- No player count (not reliably available from Pterodactyl).
- Admin page lists max 200 rows at once (use search/filter); admin power actions are not included.
- Customer page uses its own dark layout, independent of the active theme.

## Rollback / uninstall
Disable the extension in Admin > Extensions (routes, page and nav link disappear), delete the folder, `php artisan optimize:clear`.
