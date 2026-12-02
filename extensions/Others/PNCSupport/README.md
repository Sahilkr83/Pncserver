# PNC Advanced Support System: v0.3.0 (all phases)

Runs **alongside** the native Paymenter ticket system. Native `/tickets`, `tickets`, `ticket_messages`
and attachments are never replaced or deleted, so rollback is just disabling the extension.

## Status: read this first
This build has **never been executed**. It was written against the Paymenter 1.5.9 code (extension loader,
Filament 4 admin, Livewire pages, native ticket models) but the author had no PHP or Paymenter runtime.
Expect to fix small errors on first run. Test on a backup first and send `storage/logs/laravel.log`.
Nothing below should be treated as "working" until you have clicked through it.

## What is implemented
**Admin sidebar category "PNC Support"**
- **Tickets**: dashboard with overview counts (total, open, in progress, waiting customer/staff, overdue, resolved),
  table with ID, customer, subject, department, priority, status, assigned staff, created, last reply, response time, SLA flag;
  search, sorting, pagination; filters (status, priority, department, assigned staff, customer, tag, date range,
  unassigned, overdue); bulk actions (assign, status, priority, close)
- **Ticket page**: conversation, reply with attachments, saved-reply picker with placeholders, internal notes (distinct
  style, separate table, own permission), assign, transfer, priority, status, tags, lock/unlock, resolve, close, reopen,
  customer details, related service/order/invoices, SLA deadlines, status history, rating
- **Analytics**: created/resolved, average first response and resolution, staff and department performance,
  satisfaction, SLA compliance, backlog, per-day chart; date and department filters
- Saved Replies, Tags, Departments (staff, default priority, auto-assignment), Statuses (with behavior), Priorities,
  SLA Policies, Customer Feedback, Import Tickets
- Settings (Admin > Extensions > PNC Advanced Support System): attachment size/count/types, auto-assign switch, reminders,
  auto-close, e-mail/panel/Discord notifications, customer close/reopen, re-rating, accent color

**Customer portal `/support`**: list, search, filters, unread marker, new ticket (department, service, priority,
Markdown editor, drag-and-drop uploads), chat-style conversation, lightbox, close/reopen, 1-5 star rating with feedback,
light/dark, mobile layout.

**Automation** (scheduler job every 5 minutes; needs Paymenter's normal cron and queue worker): auto-assignment
(round-robin / least busy), SLA overdue alerts, escalation (one priority level up + alert managers), customer reminders,
auto-close of unanswered and long-resolved tickets. Reminders and auto-close are OFF by default.

**Security**: server-side permission and department checks on every admin action; customers only reach their own tickets
(404 otherwise); attachments only through an authorised route; executables/scripts/HTML/SVG always refused, MIME checked;
Markdown sanitised; internal notes never stored in customer-visible tables; rate limits; audit log (`pncsupport_audit_logs`).

## Permissions (Admin > Roles)
`PNC Support: view tickets / reply / assign and transfer / view internal notes / manage departments / manage statuses and
priorities / manage SLA / manage saved replies / manage tags / manage settings and import / view analytics`.
Department rule: staff listed in one or more departments see only those departments (plus tickets without one);
staff listed in none, and anyone with "manage settings", see all.

## Known limitations (honest list)
- Notifications use plain e-mail through Paymenter's mailer, an optional Filament in-panel notification (only shows if
  your admin panel has database notifications) and Discord. They are not Paymenter notification templates, so they cannot be
  edited in Paymenter's template editor. Customer "staff replied" e-mails are still sent by the native ticket system.
- Service IP/address and credentials are deliberately not shown in tickets.
- Analytics are computed over at most 5000 tickets per query; the chart is a plain bar chart.
- Staff can still reply in the native admin ticket screen; replies and status changes there sync automatically.
- Existing `/tickets` links in the theme are not changed. See "Show the portal in your theme".

## Install / upgrade
```bash
cd /var/www/paymenter
mysqldump ... > /root/before-pncsupport.sql        # backup first
unzip -o PNCSupport-0.3.0.zip -d extensions/Others/
php artisan optimize:clear
chown -R www-data:www-data extensions/Others/PNCSupport
```
Easiest: Admin > Extensions > Upload extension, choose PNCSupport-0.3.0.zip (the zip's top folder is `PNCSupport/`, same layout as other extensions).
Or by hand as above. Then: Admin > Extensions > PNC Advanced Support System > Install, then enable.
Upgrade from 0.1/0.2: disable and enable once (runs the new migrations) or
`php artisan migrate --path=extensions/Others/PNCSupport/database/migrations --realpath --force`.
Then grant the permissions, create departments/SLA/saved replies/tags, and run **Import Tickets**.
Also check that `php artisan schedule:run` runs every minute (cron) and a queue worker is running.

## Show the portal in your theme
Replace `route('tickets')` with `route('pncsupport.index')` and `route('tickets.create')` with `route('pncsupport.create')`
in the theme's navigation files (back them up first).

## Testing checklist
Install/enable/disable; migrations; create ticket (with files); customer reply; staff reply (admin page and native);
internal note not visible at /support; assign/transfer/priority/status/tags/lock/close/reopen; bulk actions;
filters; department scoping with a restricted staff account; attachment download as other customer (must 404);
SLA overdue (set a 1-minute policy); auto-close; rating; analytics; light/dark; phone width; native /tickets still works.

## Uninstall
Uninstalling keeps all `pncsupport_*` tables and native tickets. Destructive cleanup (native tickets stay):
`php artisan migrate:rollback --path=extensions/Others/PNCSupport/database/migrations --realpath`
