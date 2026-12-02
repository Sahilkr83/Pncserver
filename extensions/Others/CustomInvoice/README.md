# Custom Invoice (Paymenter extension)

Replaces Paymenter's default invoice PDF with a customizable one. It hooks into
Paymenter's `GeneratePdf` event, so no core files are edited.

## Install

1. Copy this folder to your Paymenter install as:

       extensions/Others/CustomInvoice/

   Final layout:

       extensions/Others/CustomInvoice/CustomInvoice.php
       extensions/Others/CustomInvoice/resources/views/invoice.blade.php

2. Admin panel -> Extensions -> install and enable **Custom Invoice**.
3. Open its settings and fill in company details, colors, payment details, etc.
   To change the logo, upload a PNG or JPG (max 2 MB) in **Invoice logo**. If nothing is
   uploaded, the logo from Paymenter's own settings is used. Untick **Show logo** to hide it.
4. Download any invoice PDF to check the result.

If something breaks and the admin panel is unreachable:

    php artisan app:extension:disable

## Modes

- **Built-in layout**: clean layout driven by the settings fields.
- **Custom HTML**: paste your own HTML/CSS (DomPDF supports a limited CSS subset)
  and use these placeholders:

  `{invoice_number} {invoice_date} {due_date} {status} {customer_name}
  {customer_details} {bill_to} {company_name} {company_address} {company_tax_id}
  {logo} {accent_color} {items_table} {subtotal} {tax_label} {tax_amount}
  {total} {balance_due} {transactions_table} {payment_details} {notes}
  {footer_text}`

  Example:

      <h1 style="color:{accent_color}">Invoice {invoice_number}</h1>
      {logo}
      <p>{customer_name}<br>{customer_details}</p>
      {items_table}
      <h3>Total: {total}</h3>
      {notes}

All values are HTML-escaped before they are inserted.

## Notes

- Built against Paymenter's `GeneratePdf` event and DomPDF-based invoices.
  If a future Paymenter version changes that event, this extension may need an update.
- If another extension already supplied a PDF, this one steps aside.
