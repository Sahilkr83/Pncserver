# Invoice Editor (Paymenter extension) - by PncDevs

Replaces Paymenter's invoice PDF with a PncDevs-branded one and gives you its own
page in the admin sidebar (**Invoice Editor**) to edit everything.

## Install

1. Copy this folder to `extensions/Others/InvoiceEditor/`
2. Admin -> Extensions -> install and enable **Invoice Editor**
3. Disable / uninstall the old **Custom Invoice** extension (only one should be active)
4. `php artisan optimize:clear`
5. Open **Invoice Editor** in the sidebar, fill the tabs, Save, press **Preview PDF**

Old Custom Invoice settings are picked up automatically as starting values.

## What the PDF shows

Plan price (without tax), Setup fee (own row), Subtotal, Tax / Service charge (name and %
from Settings -> Tax), adjustments, Total, Balance due. The parts always add up to the
real invoice total.

For the service charge to be added ON TOP of the plan price:
Admin -> Settings -> Tax -> Tax Enabled + **Tax Type = Exclusive**.

## Tabs

Branding (name, tagline, logo, colour, footer) - Company (address, email, phone, website, GSTIN) -
Payment & Notes - Layout (paper, template mode) - Custom HTML (placeholders listed there).

If anything breaks and the admin is unreachable: `php artisan app:extension:disable`
