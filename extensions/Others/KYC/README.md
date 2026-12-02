# PNC KYC extension for Paymenter 1.5.x (v1.5.1)

Mandatory KYC after login: customer picks ONE of Aadhaar / PAN / Driving Licence / Passport, enters name + number, uploads front & back photo and takes a live selfie with the device camera (setting: "Require live selfie", HTTPS needed).
Includes customer dashboard (status, stepper, documents, activity), "Finish your KYC" top banner, admin review panel with tabs.

Install / upgrade: copy to `extensions/Others/KYC`, then
```
chown -R www-data:www-data extensions/Others/KYC
php artisan optimize:clear
systemctl restart paymenter        # queue worker MUST be restarted (hold runs inside the worker)
```
Admin -> Extensions -> KYC -> Enable (runs the migrations, incl. the new 000003), then configure settings.


## KYC scope (v1.4.0)
Settings > *KYC applies to*: All products / Only selected categories + products / All except selected. Category IDs include sub-categories. It applies to order block, cart notice, holds, forced KYC, banner, existing-customer requests and deadline suspension. If the cart cannot be read, KYC is applied (safe side).


## New in v1.5.0/1.5.1: simplified admin settings
Admin menu -> **PNC KYC -> Settings** (needs the new permission `admin.kyc.settings`; full-access roles have it already).
Four sections: General, Verification, Email customization, Advanced (collapsed). Settings that do not apply (for example Hold-only options in Block mode) are hidden; hidden settings keep their saved value.
Categories and products are chosen from searchable dropdowns (Select all / Clear selection); the same comma-separated id settings are written as before.
New master switch `kyc_enabled` (default yes = behaviour unchanged). No keys, tables, routes or workflows were renamed or removed; the original form under Admin -> Extensions -> KYC still works and edits the same values.
Upgrade: copy over `extensions/Others/KYC`, `php artisan optimize:clear`, `systemctl restart paymenter`.
