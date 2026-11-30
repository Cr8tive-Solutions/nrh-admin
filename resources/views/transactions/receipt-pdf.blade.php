{{--
    Official receipt — follows NRH's receipt template (RC-220926-01.docx):
    dark green #203A07 table header, light green #E2EFD9 receipt-number and
    settlement boxes, grey #F2F2F2 label cells, #385623 accent text.
    The client portal prints the same receipt (client/billing/receipt-pdf.blade.php)
    — keep the two in step.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        font-size: 10px;
        color: #1a1a1a;
        background: #fff;
    }

    .page { padding: 40px 48px; }

    /* ── Company header + receipt number ── */
    .masthead { width: 100%; border-collapse: collapse; }
    .masthead td { vertical-align: middle; }
    .mast-logo { width: 92px; }
    .mast-logo img { width: 80px; height: 80px; }
    .co-name { font-size: 15px; font-weight: 700; color: #203A07; letter-spacing: 0.02em; }
    .co-line { font-size: 9px; color: #444; margin-top: 3px; line-height: 1.45; }
    .rc-box {
        background: #E2EFD9; border: 1px solid #c5dbb8;
        padding: 8px 12px; text-align: right; white-space: nowrap;
    }
    .rc-lbl { font-size: 8.5px; font-weight: 700; letter-spacing: 0.10em; color: #385623; }
    .rc-no { font-size: 13px; font-weight: 700; color: #203A07; font-family: 'Courier New', monospace; margin-top: 2px; }

    .title {
        margin: 22px 0 16px;
        text-align: center; font-size: 17px; font-weight: 700;
        letter-spacing: 0.28em; color: #203A07;
        border-top: 2px solid #203A07; border-bottom: 2px solid #203A07;
        padding: 7px 0;
    }

    /* ── Receipt-to / receipt details ── */
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    .meta td { padding: 6px 8px; font-size: 9.5px; border: 1px solid #d8d8d8; vertical-align: top; }
    .meta td.k {
        background: #F2F2F2; font-weight: 700; color: #385623;
        font-size: 8.5px; letter-spacing: 0.05em; text-transform: uppercase;
        white-space: nowrap; width: 17%;
    }
    .meta td.v { width: 33%; }
    .meta td.v.num { font-family: 'Courier New', monospace; }

    /* ── Lines ── */
    .items { width: 100%; border-collapse: collapse; }
    .items th {
        background: #203A07; color: #fff;
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; padding: 8px; border: 1px solid #203A07;
    }
    .items td { border: 1px solid #d8d8d8; padding: 8px; font-size: 10px; }
    .items td.num { font-family: 'Courier New', monospace; text-align: right; }
    .items tr.total td { background: #F2F2F2; font-weight: 700; }
    .col-no  { width: 40px; text-align: center; }
    .col-amt { width: 120px; text-align: right; }

    .settled {
        margin-top: 16px; background: #E2EFD9; border: 1px solid #c5dbb8;
        padding: 10px 12px; font-size: 10px; font-weight: 700; color: #203A07; line-height: 1.6;
    }

    .thanks { margin-top: 22px; font-size: 10px; color: #333; line-height: 1.6; }
    .gen-footer {
        margin-top: 18px; text-align: center;
        font-size: 9px; font-weight: 700; letter-spacing: 0.08em; color: #666666;
        border-top: 1px solid #AEAAAA; padding-top: 8px;
    }
</style>
</head>
<body>
@php
    $tx = $receipt->transaction;
    $cust = $tx->customer;
@endphp
<div class="page">

    <table class="masthead">
        <tr>
            @if($logoSrc)
            <td class="mast-logo"><img src="{{ $logoSrc }}" alt="NRH Intelligence"></td>
            @endif
            <td>
                <div class="co-name">{{ $company['name'] }}</div>
                <div class="co-line">
                    {{ $company['reg_no'] }}<br>
                    {{ strtoupper($company['address']) }}
                </div>
            </td>
            <td style="width: 170px;">
                <div class="rc-box">
                    <div class="rc-lbl">RECEIPT NO:</div>
                    <div class="rc-no">{{ $tx->receipt_number }}</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="title">OFFICIAL RECEIPT</div>

    <table class="meta">
        <tr>
            <td class="k">Receipt To:</td>
            <td class="v"><b>{{ $cust->name }}</b></td>
            <td class="k">Receipt Date:</td>
            <td class="v num">{{ strtoupper($tx->created_at->inDisplayTz()->format('d M Y')) }}</td>
        </tr>
        <tr>
            <td class="k">Attention:</td>
            <td class="v">{{ $cust->contact_name ?: '—' }}</td>
            <td class="k">Invoice No:</td>
            <td class="v num">{{ $receipt->invoice?->number ?? '—' }}</td>
        </tr>
        <tr>
            <td class="k">Address:</td>
            <td class="v">{{ $cust->address ?: '—' }}</td>
            <td class="k">Payment Method:</td>
            <td class="v">{{ $tx->method ?: '—' }}</td>
        </tr>
        <tr>
            <td class="k">Email:</td>
            <td class="v">{{ $cust->contact_email ?: '—' }}</td>
            <td class="k">Payment Reference ID:</td>
            <td class="v num">{{ $tx->payment_reference ?: '—' }}</td>
        </tr>
        <tr>
            <td class="k"></td>
            <td class="v"></td>
            <td class="k">Currency:</td>
            <td class="v num">{{ config('billing.currency', 'MYR') }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="col-no">No</th>
                <th style="text-align:left;">Description</th>
                <th class="col-amt">Amount (MYR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="col-no">1</td>
                <td>{{ $receipt->description }}</td>
                <td class="num">{{ number_format((float) $tx->amount, 2) }}</td>
            </tr>
            <tr class="total">
                <td></td>
                <td style="text-align:right; letter-spacing:0.06em;">TOTAL RECEIVED</td>
                <td class="num">RM {{ number_format((float) $tx->amount, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="settled">
        {{ $receipt->settlementNote[0] }}
        @if($receipt->settlementNote[1])
        <br>{{ $receipt->settlementNote[1] }}
        @endif
    </div>

    <div class="thanks">
        Thank you for your payment.<br>
        For any enquiries, please contact us at {{ implode(' or ', $enquiryEmails) }}.
    </div>

    <div class="gen-footer">THIS IS A COMPUTER-GENERATED RECEIPT; NO SIGNATURE REQUIRED.</div>

</div>
</body>
</html>
