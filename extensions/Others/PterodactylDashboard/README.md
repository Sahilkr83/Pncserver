# Pterodactyl Dashboard (Paymenter extension, type: Others)

Customer page at `/game-dashboard`: server cards, live CPU/RAM/disk/network, Start/Stop/Restart, expiry + unpaid invoices.
Billing is read from Paymenter (services, invoices). No tables, no migrations, no core/vendor edits.

## Install
1. Copy this folder to `/var/www/paymenter/extensions/Others/PterodactylDashboard`
2. `cd /var/www/paymenter && php artisan optimize:clear`
3. Admin > Extensions > Others > Pterodactyl Dashboard: fill the settings, enable it.
4. `php artisan optimize:clear` again, then open `https://YOUR-PAYMENTER/game-dashboard`

## Pterodactyl credentials
- Application API key: only "Servers: Read" is needed (maps Paymenter service id -> server through external_id).
- Client API key: create a **dedicated root-admin user** in Pterodactyl, log in as it, make a Client API key
  (Account > API Credentials). Root admins can reach every server through the Client API; this key is stored
  encrypted and used only on the server. Restrict "Allowed IPs" on the key to your Paymenter server IP.

## Security notes
- Every JSON endpoint loads the service with `user_id = logged-in user`; someone else's id returns 404.
- Power actions: only `start|stop|restart`, only for `active` services, 5 s per-service lock, route throttle 10/min, POST + CSRF.
- Panel errors are logged (status + path only) and the browser only sees a generic message.
- Power actions are written to the Laravel log (`PterodactylDashboard: power action`, user, service, signal, IP).

## Limits (v1)
- Player count is not shown (needs a game-specific query, not available from the Pterodactyl API).
- Console/Files/Backups/Databases/Schedules/Subusers/Settings link to the existing panel.
- Uses its own dark page layout, so it does not depend on the active Paymenter theme.
- Not yet in the theme navigation: open `/game-dashboard` directly or add a nav link.

## Rollback / uninstall
Admin > Extensions: disable it (routes disappear immediately), delete the folder, `php artisan optimize:clear`.
Nothing else was changed.
