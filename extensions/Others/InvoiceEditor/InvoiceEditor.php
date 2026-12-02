<?php

namespace Paymenter\Extensions\Others\InvoiceEditor;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Enums\InvoiceTransactionStatus;
use App\Events\Invoice\GeneratePdf;
use App\Models\Extension as ExtensionModel;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use Barryvdh\DomPDF\Facade\Pdf as DomPDF;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Spatie\Color\Factory as ColorFactory;

#[ExtensionMeta(
    name: 'Invoice Editor',
    description: 'PncDevs invoice designer: edit branding, company details, payment info, notes and layout of invoice PDFs from its own admin page.',
    version: '2.0.0',
    author: 'PncDevs',
    url: 'https://pncdevs.com',
    icon: 'https://paymenter.org/logo-dark.svg'
)]
class InvoiceEditor extends Extension
{
    /** Cached settings for the current request. */
    private ?array $settings = null;

    public function boot()
    {
        View::addNamespace('invoiceeditor', __DIR__ . '/resources/views');

        // Paymenter dispatches this event before it builds the default invoice PDF.
        // If we provide a PDF here, the default one is skipped.
        Event::listen(GeneratePdf::class, function (GeneratePdf $event) {
            if ($event->hasPdf()) {
                // Another extension already handled it.
                return;
            }

            try {
                // Do NOT call ->output() here to "test" the render: Dompdf can only
                // output once, a second call corrupts the embedded font maps.
                $event->setPdf($this->buildPdf($event->invoice));
            } catch (\Throwable $e) {
                // Never break invoice downloads: log the reason and let Paymenter
                // fall back to its default invoice PDF.
                Log::error('InvoiceEditor: could not build the invoice PDF, using the default one. '
                    . get_class($e) . ': ' . $e->getMessage()
                    . ' in ' . $e->getFile() . ':' . $e->getLine());
            }
        });
    }

    public function getConfig($values = [])
    {
        $link = '';
        try {
            $link = \Paymenter\Extensions\Others\InvoiceEditor\Admin\Pages\InvoiceEditorPage::getUrl();
        } catch (\Throwable $e) {
            // Page is only available once the extension is enabled.
        }

        return [
            [
                'name' => 'Notice',
                'type' => 'placeholder',
                'label' => new HtmlString($link
                    ? 'All invoice settings live on their own page: <a class="text-primary-600" href="' . e($link) . '">Invoice Editor</a> (see the sidebar).'
                    : 'Enable this extension above, then open <b>Invoice Editor</b> from the admin sidebar to edit your invoices.'),
            ],
        ];
    }

    /**
     * Every setting, grouped by tab. Used by the admin page (Admin/Pages/InvoiceEditorPage.php).
     */
    public static function fields(): array
    {
        return [
            'Branding' => [
                ['name' => 'company_name', 'label' => 'Brand / company name', 'type' => 'text', 'default' => 'PncDevs',
                    'description' => 'Printed at the top of every invoice.'],
                ['name' => 'tagline', 'label' => 'Tagline', 'type' => 'text',
                    'description' => 'Small line under the brand name, e.g. "Hosting & Development".'],
                ['name' => 'show_logo', 'label' => 'Show logo', 'type' => 'checkbox', 'default' => true],
                ['name' => 'logo', 'label' => 'Invoice logo (PNG/JPG)', 'type' => 'file',
                    'description' => 'Upload the PncDevs logo. If empty, the logo from Paymenter settings is used.',
                    'accept' => ['image/png', 'image/jpeg'], 'preserve_filenames' => false,
                    'validation' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048']],
                ['name' => 'accent_color', 'label' => 'Accent color', 'type' => 'color', 'default' => '#4060ff',
                    'color_mode' => 'hex', 'description' => 'Headings, lines and table header.'],
                ['name' => 'footer_text', 'label' => 'Footer text', 'type' => 'text',
                    'default' => 'Thank you for your business - PncDevs'],
            ],
            'Company' => [
                ['name' => 'company_address', 'label' => 'Company address', 'type' => 'textarea',
                    'description' => 'One line per row.'],
                ['name' => 'company_email', 'label' => 'Email', 'type' => 'text'],
                ['name' => 'company_phone', 'label' => 'Phone', 'type' => 'text'],
                ['name' => 'company_website', 'label' => 'Website', 'type' => 'text', 'default' => 'pncdevs.com'],
                ['name' => 'company_tax_id', 'label' => 'GST / Tax number', 'type' => 'text'],
            ],
            'Payment & Notes' => [
                ['name' => 'payment_details', 'label' => 'Payment details', 'type' => 'textarea',
                    'description' => 'UPI, bank account etc. Shown in a box on the invoice.'],
                ['name' => 'notes', 'label' => 'Notes / terms', 'type' => 'textarea',
                    'default' => 'Please make the payment by the due date mentioned on the invoice. If you have any questions or concerns regarding this invoice, please feel free to contact us. Thank you for your business!'],
                ['name' => 'show_transactions', 'label' => 'Show payment transactions', 'type' => 'checkbox', 'default' => true],
            ],
            'Layout' => [
                ['name' => 'paper_size', 'label' => 'Paper size', 'type' => 'select', 'default' => 'a4', 'required' => true,
                    'options' => ['a4' => 'A4', 'letter' => 'Letter', 'a5' => 'A5']],
                ['name' => 'template_mode', 'label' => 'Template mode', 'type' => 'select', 'default' => 'builtin', 'required' => true,
                    'options' => ['builtin' => 'Built-in PncDevs layout', 'custom_html' => 'Custom HTML (tab "Custom HTML")']],
            ],
            'Custom HTML' => [
                ['name' => 'custom_html', 'label' => 'Custom HTML template', 'type' => 'textarea',
                    'description' => 'Only used when Template mode = Custom HTML. Placeholders: {invoice_number} {invoice_date} {due_date} {status} {customer_name} {customer_details} {bill_to} {company_name} {tagline} {company_address} {company_email} {company_phone} {company_website} {company_tax_id} {logo} {accent_color} {items_table} {subtotal} {tax_label} {tax_amount} {adjustments} {total} {balance_due} {transactions_table} {payment_details} {notes} {footer_text}'],
            ],
        ];
    }

    /** Flat list of all field definitions. */
    public static function fieldList(): array
    {
        return array_merge(...array_values(self::fields()));
    }

    /** Default value for each field. */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::fieldList() as $f) {
            $out[$f['name']] = $f['default'] ?? null;
        }

        return $out;
    }

    /**
     * Saved settings. Falls back to the old "CustomInvoice" extension's values,
     * so nothing has to be typed again after switching to Invoice Editor.
     */
    public static function loadSettings(): array
    {
        $values = [];

        try {
            $old = ExtensionModel::withTrashed()->where('extension', 'CustomInvoice')->latest('id')->first();
            if ($old) {
                $values = $old->settings->pluck('value', 'key')->toArray();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $row = ExtensionModel::where('extension', 'InvoiceEditor')->first();
            if ($row) {
                foreach ($row->settings->pluck('value', 'key')->toArray() as $k => $v) {
                    $values[$k] = $v;
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return $values;
    }

    /** Public so the admin page can build a preview PDF. */
    public function previewPdf(Invoice $invoice)
    {
        return $this->buildPdf($invoice);
    }

    /* ---------------------------------------------------------------- */

    private function buildPdf(Invoice $invoice)
    {
        // Only load relations this Paymenter version actually has (older versions lack some).
        $invoice->loadMissing(array_values(array_filter(
            ['items', 'transactions'],
            fn (string $relation) => method_exists($invoice, $relation)
        )));

        $paper = $this->setting('paper_size', 'a4');

        if ($this->setting('template_mode', 'builtin') === 'custom_html'
            && trim((string) $this->setting('custom_html', '')) !== '') {
            $html = $this->renderCustomHtml((string) $this->setting('custom_html'), $invoice);

            return DomPDF::loadHTML($html)->setPaper($paper);
        }

        return DomPDF::loadView('invoiceeditor::invoice', [
            'invoice' => $invoice,
            'data' => $this->invoiceData($invoice),
        ])->setPaper($paper);
    }

    /**
     * Splits every invoice item into what the customer really pays for:
     *   plan price (without tax) + setup fee (without tax) + tax / service charge.
     *
     * Paymenter stores ONE number per item (plan price + setup fee + tax all merged),
     * so the default PDF cannot show them. We rebuild the parts here. The sum of all
     * parts is always exactly the invoice total, so the PDF matches what is charged.
     */
    private function breakdown(Invoice $invoice): array
    {
        $total = $invoice->formattedTotal;

        $rate = 0.0;
        if (config('settings.tax_enabled', false) && is_object($invoice->tax)) {
            $rate = (float) $invoice->tax->rate;
        }
        $divider = 1 + ($rate / 100);

        $rows = [];
        $grossSum = 0.0;
        $netSum = 0.0;
        $hasSetup = false;

        foreach ($invoice->items as $item) {
            $qty = max(1, (int) $item->quantity);
            $gross = round((float) $item->price * $qty, 2);
            $grossSum += $gross;

            // Setup fee exists only on the FIRST invoice of a service.
            $setupGross = 0.0;
            if ($item->reference_type === Service::class && $item->reference instanceof Service) {
                $service = $item->reference;
                $firstInvoiceId = InvoiceItem::where('reference_type', Service::class)
                    ->where('reference_id', $service->id)
                    ->min('invoice_id');

                if ((int) $firstInvoiceId === (int) $item->invoice_id) {
                    // service->price = recurring price per unit (tax included); the rest is setup fee.
                    $setupGross = max(0.0, round($gross - ((float) $service->price * $qty), 2));
                }
            }

            $planGross = round($gross - $setupGross, 2);
            $planNet = round($planGross / $divider, 2);
            $setupNet = $setupGross > 0 ? round($setupGross / $divider, 2) : 0.0;
            $netSum += $planNet + $setupNet;

            $rows[] = [
                'description' => (string) $item->description,
                'quantity' => $qty,
                'unit' => (string) $total->format(round($planNet / $qty, 2)),
                'total' => (string) $total->format($planNet),
                'is_setup' => false,
            ];

            if ($setupGross > 0) {
                $hasSetup = true;
                $rows[] = [
                    'description' => 'Setup fee - ' . $item->description,
                    'quantity' => $qty,
                    'unit' => (string) $total->format(round($setupNet / $qty, 2)),
                    'total' => (string) $total->format($setupNet),
                    'is_setup' => true,
                ];
            }
        }

        // Debit / credit notes are part of invoice->total but not of the items.
        $adjustments = round((float) $invoice->total - $grossSum, 2);

        return [
            'rows' => $rows,
            'net_sum' => round($netSum, 2),
            'tax_sum' => $rate > 0 ? round($grossSum - $netSum, 2) : 0.0,
            'adjustments' => $adjustments,
            'has_setup' => $hasSetup,
        ];
    }

    /**
     * Values shared by the built-in view and the custom HTML placeholders.
     * Everything here is plain text (not yet HTML-escaped).
     */
    private function invoiceData(Invoice $invoice): array
    {
        $total = $invoice->formattedTotal;
        $b = $this->breakdown($invoice);
        $hasTax = $b['tax_sum'] > 0;

        $logoPath = $this->resolveLogoPath();

        return [
            'invoice_number' => $invoice->number ?: ('#' . $invoice->id),
            'invoice_date' => $invoice->created_at?->translatedFormat('d M Y') ?? '',
            'due_date' => $invoice->due_at?->translatedFormat('d M Y') ?? '',
            'status' => ucfirst((string) $invoice->status),
            'is_paid' => $invoice->status === Invoice::STATUS_PAID,
            'customer_name' => (string) $invoice->user_name,
            'customer_details' => array_values(array_filter(array_map('strval', (array) $invoice->user_properties))),
            'bill_to' => (string) $invoice->bill_to,
            'company_name' => $this->setting('company_name') ?: 'PncDevs',
            'tagline' => (string) $this->setting('tagline', ''),
            'company_email' => (string) $this->setting('company_email', ''),
            'company_phone' => (string) $this->setting('company_phone', ''),
            'company_website' => (string) $this->setting('company_website', 'pncdevs.com'),
            'company_address' => (string) $this->setting('company_address', ''),
            'company_tax_id' => (string) $this->setting('company_tax_id', ''),
            'payment_details' => (string) $this->setting('payment_details', ''),
            'notes' => (string) $this->setting('notes', ''),
            'footer_text' => (string) $this->setting('footer_text', 'Thank you for your business - PncDevs'),
            'accent_color' => $this->safeColor($this->setting('accent_color', '#4060ff')),
            'logo_path' => $logoPath,
            'has_tax' => $hasTax,
            'rows' => $b['rows'],
            'show_subtotal' => $hasTax || $b['has_setup'],
            'subtotal' => (string) $total->format($b['net_sum']),
            'tax_label' => $hasTax ? ($invoice->tax->name . ' (' . $invoice->tax->rate . '%)') : '',
            'tax_amount' => $hasTax ? (string) $total->format($b['tax_sum']) : '',
            'adjustments' => abs($b['adjustments']) > 0.004 ? (string) $total->format($b['adjustments']) : '',
            'total' => (string) $total,
            'balance_due' => (string) $invoice->formattedRemaining,
            'show_transactions' => $this->flag('show_transactions', true),
            'transactions' => $invoice->transactions
                ->where('status', InvoiceTransactionStatus::Succeeded)
                ->values(),
        ];
    }

    /**
     * Absolute path of the logo to print, or null for no logo.
     * Order: logo uploaded in this extension, then the Paymenter site logo.
     */
    private function resolveLogoPath(): ?string
    {
        if (! $this->flag('show_logo', true)) {
            return null;
        }

        $uploaded = $this->setting('logo');

        // The stored value is normally a plain path, but tolerate a JSON array.
        if (is_string($uploaded) && str_starts_with(trim($uploaded), '[')) {
            $decoded = json_decode($uploaded, true);
            $uploaded = is_array($decoded) ? $decoded : $uploaded;
        }
        if (is_array($uploaded)) {
            $uploaded = reset($uploaded);
        }

        if (is_string($uploaded) && $uploaded !== '') {
            try {
                $disk = Storage::disk('public');
                if ($disk->exists($uploaded)) {
                    $root = realpath($disk->path(''));
                    $real = realpath($disk->path($uploaded));

                    // Only accept files that really live inside the disk root.
                    if ($root && $real && is_file($real)
                        && str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                        return $real;
                    }
                }
            } catch (\Throwable $e) {
                // Fall through to the Paymenter logo.
            }
        }

        if (config('settings.logo')) {
            $candidate = public_path('storage/' . config('settings.logo'));

            return is_file($candidate) ? $candidate : null;
        }

        return null;
    }

    private function renderCustomHtml(string $template, Invoice $invoice): string
    {
        $d = $this->invoiceData($invoice);

        $rows = '';
        foreach ($d['rows'] as $row) {
            $rows .= '<tr>'
                . '<td>' . e($row['description']) . '</td>'
                . '<td>' . e($row['quantity']) . '</td>'
                . '<td>' . e($row['unit']) . '</td>'
                . '<td>' . e($row['total']) . '</td>'
                . '</tr>';
        }
        $itemsTable = '<table width="100%" cellspacing="0" cellpadding="6" border="0">'
            . '<thead><tr><th align="left">' . e(__('invoices.item')) . '</th>'
            . '<th align="left">' . e(__('invoices.quantity')) . '</th>'
            . '<th align="left">' . e(__('invoices.unit_price')) . '</th>'
            . '<th align="left">' . e(__('invoices.total')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>';

        $txRows = '';
        if ($d['show_transactions']) {
            foreach ($d['transactions'] as $tx) {
                $txRows .= '<tr>'
                    . '<td>' . e($tx->transaction_id) . '</td>'
                    . '<td>' . e($tx->created_at?->translatedFormat('d M Y')) . '</td>'
                    . '<td>' . e((string) $tx->formattedAmount) . '</td>'
                    . '<td>' . e($tx->gateway?->name ?? '') . '</td>'
                    . '</tr>';
            }
        }
        $txTable = $txRows === '' ? '' :
            '<table width="100%" cellspacing="0" cellpadding="6" border="0"><thead><tr>'
            . '<th align="left">' . e(__('invoices.transaction_id')) . '</th>'
            . '<th align="left">' . e(__('invoices.payment_date')) . '</th>'
            . '<th align="left">' . e(__('invoices.amount')) . '</th>'
            . '<th align="left">' . e(__('invoices.payment_method')) . '</th>'
            . '</tr></thead><tbody>' . $txRows . '</tbody></table>';

        $logo = $d['logo_path'] ? '<img style="height:40px" src="' . e($d['logo_path']) . '" alt="">' : '';

        // Text values are escaped; multi-line values keep their line breaks.
        $nl = fn (string $v) => nl2br(e($v));

        $map = [
            '{invoice_number}' => e($d['invoice_number']),
            '{invoice_date}' => e($d['invoice_date']),
            '{due_date}' => e($d['due_date']),
            '{status}' => e($d['status']),
            '{customer_name}' => e($d['customer_name']),
            '{customer_details}' => implode('<br>', array_map('e', $d['customer_details'])),
            '{bill_to}' => $nl($d['bill_to']),
            '{company_name}' => e($d['company_name']),
            '{tagline}' => e($d['tagline']),
            '{company_email}' => e($d['company_email']),
            '{company_phone}' => e($d['company_phone']),
            '{company_website}' => e($d['company_website']),
            '{company_address}' => $nl($d['company_address']),
            '{company_tax_id}' => e($d['company_tax_id']),
            '{logo}' => $logo,
            '{accent_color}' => e($d['accent_color']),
            '{items_table}' => $itemsTable,
            '{subtotal}' => e($d['subtotal']),
            '{tax_label}' => e($d['tax_label']),
            '{tax_amount}' => e($d['tax_amount']),
            '{adjustments}' => e($d['adjustments']),
            '{total}' => e($d['total']),
            '{balance_due}' => e($d['balance_due']),
            '{transactions_table}' => $txTable,
            '{payment_details}' => $nl($d['payment_details']),
            '{notes}' => $nl($d['notes']),
            '{footer_text}' => e($d['footer_text']),
        ];

        return strtr($template, $map);
    }

    /* ---------------------------------------------------------------- */

    private function setting(string $key, $default = null)
    {
        if ($this->settings === null) {
            $this->settings = self::loadSettings();
        }

        $value = $this->settings[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    private function flag(string $key, bool $default): bool
    {
        $value = $this->setting($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function safeColor($color): string
    {
        $color = trim((string) $color);

        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            return $color;
        }

        try {
            return (string) ColorFactory::fromString($color)->toHex();
        } catch (\Throwable $e) {
            return '#4060ff';
        }
    }
}
