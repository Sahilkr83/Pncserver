<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>{{ __('invoices.invoice', ['id' => $data['invoice_number']]) }}</title>
    <style>
        @page { margin: 36px 40px 60px 40px; }

        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #222;
        }

        h1 { font-size: 26px; margin: 0; color: {{ $data['accent_color'] }}; letter-spacing: 1px; }
        .muted { color: #777; }
        .small { font-size: 11px; }
        .label { font-size: 10px; text-transform: uppercase; color: #999; margin-bottom: 3px; }

        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        .right { text-align: right; }

        .rule { border-top: 3px solid {{ $data['accent_color'] }}; margin: 14px 0 18px 0; }

        .items { margin-top: 22px; }
        .items th {
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            color: #fff;
            background: {{ $data['accent_color'] }};
            padding: 8px;
        }
        .items td { padding: 8px; border-bottom: 1px solid #e5e5e5; }
        .items th.right, .items td.right { text-align: right; }

        .totals { width: 280px; float: right; margin-top: 16px; }
        .totals td { padding: 6px 8px; }
        .totals .grand td {
            border-top: 2px solid {{ $data['accent_color'] }};
            font-size: 14px;
            font-weight: bold;
        }

        .box {
            border: 1px solid #ddd;
            border-left: 4px solid {{ $data['accent_color'] }};
            padding: 10px 12px;
            margin-top: 18px;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            font-size: 11px;
            font-weight: bold;
            color: #fff;
            background: {{ $data['is_paid'] ? '#2e9e5b' : '#e08a00' }};
        }

        .section-title { margin-top: 26px; font-size: 13px; font-weight: bold; color: {{ $data['accent_color'] }}; }

        .footer {
            position: fixed;
            bottom: -30px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 10px;
            color: #888;
        }
    </style>
</head>

<body>
    {{-- Header --}}
    <table class="head">
        <tr>
            <td>
                @if($data['logo_path'])
                    <img src="{{ $data['logo_path'] }}" style="height: 40px;" alt=""><br><br>
                @endif
                <strong style="font-size: 16px;">{{ $data['company_name'] }}</strong><br>
                @if($data['tagline'] !== '')
                    <span class="small" style="color: {{ $data['accent_color'] }};">{{ $data['tagline'] }}</span><br>
                @endif
                @if($data['company_address'] !== '')
                    <span class="small muted">{!! nl2br(e($data['company_address'])) !!}</span><br>
                @endif
                @if($data['company_email'] !== '' || $data['company_phone'] !== '')
                    <span class="small muted">{{ trim($data['company_email'] . ($data['company_email'] !== '' && $data['company_phone'] !== '' ? '  |  ' : '') . $data['company_phone']) }}</span><br>
                @endif
                @if($data['company_website'] !== '')
                    <span class="small muted">{{ $data['company_website'] }}</span><br>
                @endif
                @if($data['company_tax_id'] !== '')
                    <span class="small muted">GSTIN: {{ $data['company_tax_id'] }}</span>
                @endif
            </td>
            <td class="right">
                <h1>{{ strtoupper(__('invoices.invoice', ['id' => ''])) }}</h1>
                <p style="margin: 6px 0 2px 0;"><strong>{{ $data['invoice_number'] }}</strong></p>
                <span class="badge">{{ $data['status'] }}</span>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    {{-- Parties and dates --}}
    <table>
        <tr>
            <td style="width: 40%; vertical-align: top;">
                <div class="label">{{ __('invoices.issued_to') }}</div>
                <strong>{{ $data['customer_name'] }}</strong><br>
                @foreach($data['customer_details'] as $line)
                    {{ $line }}<br>
                @endforeach
            </td>
            <td style="width: 30%; vertical-align: top;">
                <div class="label">{{ __('invoices.bill_to') }}</div>
                {!! nl2br(e($data['bill_to'])) !!}
            </td>
            <td style="width: 30%; vertical-align: top;" class="right">
                <div class="label">{{ __('invoices.invoice_date') }}</div>
                {{ $data['invoice_date'] }}
                @if($data['due_date'] !== '')
                    <div class="label" style="margin-top: 8px;">Due date</div>
                    {{ $data['due_date'] }}
                @endif
            </td>
        </tr>
    </table>

    {{-- Items --}}
    <table class="items">
        <thead>
            <tr>
                <th>{{ __('invoices.item') }}</th>
                <th style="width: 60px;">{{ __('invoices.quantity') }}</th>
                <th class="right" style="width: 110px;">{{ __('invoices.unit_price') }}</th>
                <th class="right" style="width: 110px;">{{ __('invoices.total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['rows'] as $row)
                <tr>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['quantity'] }}</td>
                    <td class="right">{{ $row['unit'] }}</td>
                    <td class="right">{{ $row['total'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Totals --}}
    <table class="totals">
        @if($data['show_subtotal'])
            <tr>
                <td class="muted">{{ __('invoices.subtotal') }}</td>
                <td class="right">{{ $data['subtotal'] }}</td>
            </tr>
        @endif
        @if($data['has_tax'])
            <tr>
                <td class="muted">{{ $data['tax_label'] }}</td>
                <td class="right">{{ $data['tax_amount'] }}</td>
            </tr>
        @endif
        @if($data['adjustments'] !== '')
            <tr>
                <td class="muted">{{ __('invoices.ledger_adjustments') }}</td>
                <td class="right">{{ $data['adjustments'] }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>{{ __('invoices.total') }}</td>
            <td class="right">{{ $data['total'] }}</td>
        </tr>
        @if(! $data['is_paid'])
            <tr>
                <td class="muted">Balance due</td>
                <td class="right">{{ $data['balance_due'] }}</td>
            </tr>
        @endif
    </table>

    <div style="clear: both;"></div>

    {{-- Payment details --}}
    @if($data['payment_details'] !== '')
        <div class="box">
            <div class="label">Payment details</div>
            {!! nl2br(e($data['payment_details'])) !!}
        </div>
    @endif

    {{-- Notes --}}
    @if($data['notes'] !== '')
        <div class="section-title">Notes</div>
        <p class="small">{!! nl2br(e($data['notes'])) !!}</p>
    @endif

    {{-- Transactions --}}
    @if($data['show_transactions'] && $data['transactions']->isNotEmpty())
        <div class="section-title">{{ \Illuminate\Support\Facades\Lang::has('invoices.transactions') ? __('invoices.transactions') : 'Transactions' }}</div>
        <table class="items" style="margin-top: 8px;">
            <thead>
                <tr>
                    <th>{{ __('invoices.transaction_id') }}</th>
                    <th>{{ __('invoices.payment_date') }}</th>
                    <th class="right">{{ __('invoices.amount') }}</th>
                    <th class="right">{{ __('invoices.payment_method') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['transactions'] as $tx)
                    <tr>
                        <td>{{ $tx->transaction_id }}</td>
                        <td>{{ $tx->created_at?->translatedFormat('d M Y') }}</td>
                        <td class="right">{{ $tx->formattedAmount }}</td>
                        <td class="right">{{ $tx->gateway ? $tx->gateway->name : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($data['footer_text'] !== '')
        <div class="footer">{{ $data['footer_text'] }}</div>
    @endif
</body>

</html>
