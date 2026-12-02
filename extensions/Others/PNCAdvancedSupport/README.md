# PNCAdvancedSupport 0.1.0 (Foundation build)

Additive Paymenter extension for customer ticket center, ticket creation and conversation using Paymenter's native Ticket/TicketMessage models. Existing PNCSupport is not modified.

## Install
1. Backup Paymenter files and database.
2. Upload folder `PNCAdvancedSupport` to `extensions/Others/PNCAdvancedSupport`.
3. Ensure ownership/permissions match your Paymenter installation.
4. Enable **PNC Advanced Support** in Paymenter Extensions; installation runs the additive migration.
5. Clear Laravel caches (`php artisan optimize:clear`).
6. Test as a normal customer and an admin before production use.

Routes: `/support-center` and `/support-center/{ticket}`.

## Scope note
This is the initial foundation (customer ticket center + create/reply + metadata tables). Admin Filament management, internal notes UI, file uploads, SLA, tags, canned replies, analytics, and full theme integration are follow-up build items. The metadata migration is additive; uninstall intentionally preserves data.
