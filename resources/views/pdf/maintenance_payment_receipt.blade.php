<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Payment Receipt - {{ $payment->receipt_number }}</title>
    <style>
        @page { margin: 30px 35px; }
        * { font-family: 'DejaVu Sans', Arial, sans-serif; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #1e293b; margin: 0; padding: 0; line-height: 1.45; }
        .logo-title { font-size: 24px; font-weight: bold; color: #166534; letter-spacing: 0.5px; }
        .company-subtitle { font-size: 9.5px; color: #64748b; margin-top: 2px; text-transform: uppercase; letter-spacing: 0.5px; }
        .doc-title { font-size: 20px; font-weight: bold; color: #166534; text-align: right; text-transform: uppercase; letter-spacing: 1px; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-success { background: #dcfce7; color: #166534; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .info-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; vertical-align: top; width: 48%; }
        .box-title { font-size: 10.5px; font-weight: bold; color: #166534; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px; }
        .info-row { margin-bottom: 3px; font-size: 10px; color: #334155; }
        .info-label { color: #64748b; display: inline-block; width: 115px; font-weight: bold; }
        .amount-banner { background: #f0fdf4; border: 2px solid #86efac; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .items-table th { background: #166534; color: #ffffff; text-align: left; padding: 8px 10px; font-size: 10px; text-transform: uppercase; }
        .items-table td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; font-size: 10.5px; }
        .footer { margin-top: 24px; padding-top: 10px; border-top: 1px solid #cbd5e1; font-size: 9.5px; color: #64748b; text-align: center; }
    </style>
</head>
<body>
@php
    $request = $payment->maintenanceRequest;
    $party = $payment->party;
    $branch = $payment->branch ?? $request?->branch;
    $targetLabel = $request?->getTargetLabel() ?? 'Maintenance Work';
    $siteAddress = $request?->property?->address_line_1
        ?? $request?->mou?->legal_terms['address']
        ?? $request?->opportunity?->address
        ?? '—';
    $totalPaidToDate = $request ? $request->getTotalPaidAmount() : (float) $payment->amount;
    $invoicedTotal = $request ? $request->getTotalInvoicedAmount() : 0.0;
@endphp

<table style="width: 100%; border-collapse: collapse; margin-bottom: 18px; border-bottom: 2px solid #166534; padding-bottom: 12px;">
    <tr>
        <td style="vertical-align: top;">
            <div class="logo-title">DWELLY</div>
            <div class="company-subtitle">Property Operations &amp; Maintenance</div>
            @if($branch)
                <div style="font-size: 9.5px; color: #475569; margin-top: 4px;">
                    {{ $branch->name }}{{ $branch->email ? ' • ' . $branch->email : '' }}
                </div>
            @endif
        </td>
        <td style="vertical-align: top; text-align: right;">
            <div class="doc-title">Payment Receipt</div>
            <div style="margin-top: 6px;">
                <span class="badge badge-success">Payment Received</span>
            </div>
            <table style="margin-left: auto; margin-top: 6px; border-collapse: collapse;">
                <tr>
                    <td style="font-size: 10px; color: #64748b; padding: 2px 8px 2px 0;">Receipt No:</td>
                    <td style="font-size: 10.5px; font-weight: bold; text-align: right;">{{ $payment->receipt_number }}</td>
                </tr>
                <tr>
                    <td style="font-size: 10px; color: #64748b; padding: 2px 8px 2px 0;">Payment Date:</td>
                    <td style="font-size: 10.5px; font-weight: bold; text-align: right;">{{ $payment->payment_date?->format('d M Y') }}</td>
                </tr>
                <tr>
                    <td style="font-size: 10px; color: #64748b; padding: 2px 8px 2px 0;">Ticket No:</td>
                    <td style="font-size: 10.5px; font-weight: bold; text-align: right;">{{ $request?->ticket_number ?? '—' }}</td>
                </tr>
                @if($payment->clientQuote)
                    <tr>
                        <td style="font-size: 10px; color: #64748b; padding: 2px 8px 2px 0;">Quote No:</td>
                        <td style="font-size: 10.5px; font-weight: bold; text-align: right;">{{ $payment->clientQuote->quote_number }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<div class="amount-banner">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td>
                <div style="font-size: 10px; color: #166534; text-transform: uppercase; font-weight: bold;">Amount Received</div>
                <div style="font-size: 22px; font-weight: bold; color: #14532d; margin-top: 2px;">&#8377; {{ number_format((float) $payment->amount, 2) }}</div>
            </td>
            <td style="text-align: right; vertical-align: middle;">
                <div style="font-size: 10px; color: #475569;">Total Paid on Ticket: <strong>&#8377; {{ number_format($totalPaidToDate, 2) }}</strong></div>
                @if($invoicedTotal > 0)
                    <div style="font-size: 10px; color: #475569; margin-top: 2px;">
                        Invoiced Total: <strong>&#8377; {{ number_format($invoicedTotal, 2) }}</strong>
                        &bull; Balance: <strong>&#8377; {{ number_format(max(0, $invoicedTotal - $totalPaidToDate), 2) }}</strong>
                    </div>
                @endif
            </td>
        </tr>
    </table>
</div>

<table class="info-grid">
    <tr>
        <td class="info-box">
            <div class="box-title">Received From</div>
            <div class="info-row"><span class="info-label">Party Name:</span> {{ $party?->display_name ?? '—' }}</div>
            <div class="info-row"><span class="info-label">Phone:</span> {{ $party?->phone ?? '—' }}</div>
            <div class="info-row"><span class="info-label">Email:</span> {{ $party?->email ?? '—' }}</div>
            <div class="info-row"><span class="info-label">Site Address:</span> {{ $siteAddress }}</div>
        </td>
        <td style="width: 4%;"></td>
        <td class="info-box">
            <div class="box-title">Payment Details</div>
            <div class="info-row"><span class="info-label">Payment Mode:</span> {{ ucfirst(str_replace('_', ' ', $payment->payment_method ?? 'bank_transfer')) }}</div>
            <div class="info-row"><span class="info-label">Account:</span> {{ $payment->paymentAccount?->name ?? '—' }}</div>
            <div class="info-row"><span class="info-label">Reference / UTR:</span> {{ $payment->reference ?? '—' }}</div>
            <div class="info-row"><span class="info-label">Linked Invoice:</span> {{ $payment->invoice?->invoice_number ?? 'Pre-Invoice Collection' }}</div>
        </td>
    </tr>
</table>

<table class="items-table">
    <thead>
        <tr>
            <th>Maintenance Ticket</th>
            <th>Work Description</th>
            <th>Context</th>
            <th style="text-align: right;">Amount (&#8377;)</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong>{{ $request?->ticket_number ?? '—' }}</strong></td>
            <td>{{ $request?->title ?? 'Maintenance Services' }}</td>
            <td>{{ $targetLabel }}</td>
            <td style="text-align: right;"><strong>{{ number_format((float) $payment->amount, 2) }}</strong></td>
        </tr>
    </tbody>
</table>

@if($payment->notes)
    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; font-size: 10px; color: #334155;">
        <strong>Remarks:</strong> {{ $payment->notes }}
    </div>
@endif

<div class="footer">
    Thank you for your payment! This is an electronically generated official maintenance payment receipt.
    @if($branch?->email)
        For inquiries, contact {{ $branch->email }}.
    @endif
</div>
</body>
</html>
