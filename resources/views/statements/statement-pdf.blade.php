{{--
    Statement of Account — same house style as invoices/invoice-pdf.blade.php
    (dark green #13501B bars, gold #D9C51A payment header). Keep the two in step.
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

    .page { padding: 30px 34px; }

    /* ── Company header ── */
    .masthead { width: 100%; border-collapse: collapse; }
    .masthead td { vertical-align: middle; }
    .mast-logo { width: 96px; }
    .mast-logo img { width: 88px; height: 88px; }
    .co-name {
        font-size: 17px; font-weight: 700; color: #13501B;
        letter-spacing: 0.02em; line-height: 1.1;
    }
    .co-reg { font-size: 9px; color: #444; margin-top: 4px; line-height: 1.5; }

    .contact { margin-top: 10px; }
    .contact-row { margin-bottom: 2px; }
    .contact-lbl {
        display: inline-block; width: 58px;
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.08em;
        color: #6b7280; text-transform: uppercase;
    }
    .contact-val { font-size: 9.5px; color: #1a1a1a; }

    /* ── Section bar ── */
    .title-bar {
        background: #13501B; color: #fff;
        text-align: center; font-size: 15px; font-weight: 700;
        letter-spacing: 0.24em; padding: 8px 0;
        margin: 16px 0 14px;
    }

    /* ── Customer / statement meta ── */
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .meta td { vertical-align: top; }
    .meta-left { width: 58%; padding-right: 20px; }
    .meta-right { width: 42%; }

    .block-lbl {
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.10em;
        color: #6b7280; text-transform: uppercase; margin-bottom: 4px;
    }
    .bill-name { font-size: 12px; font-weight: 700; color: #111; margin-bottom: 4px; }
    .bill-field { margin-top: 5px; }
    .bill-field .k {
        display: inline-block; width: 70px;
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.06em;
        color: #6b7280; text-transform: uppercase;
    }
    .bill-field .v { font-size: 9.5px; color: #1a1a1a; }

    .meta-table { width: 100%; border-collapse: collapse; }
    .meta-table td { padding: 4px 8px; font-size: 9.5px; border: 1px solid #d8d8d8; }
    .meta-table td.k {
        background: #f4f6f4; font-weight: 700; color: #444;
        text-transform: uppercase; letter-spacing: 0.05em; font-size: 8.5px;
        width: 46%; white-space: nowrap;
    }
    .meta-table td.v { font-family: 'Courier New', monospace; text-align: right; }
    .meta-table tr.due td { background: #13501B; color: #fff; border-color: #13501B; font-weight: 700; }

    /* ── Ledger ── */
    .ledger { width: 100%; border-collapse: collapse; }
    .ledger th {
        background: #13501B; color: #fff;
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; padding: 7px 6px; border: 1px solid #13501B;
    }
    .ledger td { border: 1px solid #d8d8d8; padding: 6px 6px; font-size: 9px; vertical-align: top; }
    .ledger td.num { font-family: 'Courier New', monospace; text-align: right; white-space: nowrap; }
    .ledger td.ref { font-family: 'Courier New', monospace; white-space: nowrap; }
    .col-date { width: 62px; }
    .col-ref  { width: 104px; }
    .col-amt  { width: 78px; }
    .ledger tr.edge td { background: #f4f6f4; font-weight: 700; }
    .ledger tr.total td { background: #13501B; color: #fff; font-weight: 700; border-color: #13501B; }

    /* ── Aging ── */
    .sub-lbl {
        margin-top: 16px; margin-bottom: 5px;
        font-size: 8.5px; font-weight: 700; letter-spacing: 0.10em;
        color: #6b7280; text-transform: uppercase;
    }
    .aging { width: 100%; border-collapse: collapse; }
    .aging th {
        background: #f4f6f4; color: #444;
        font-size: 8px; font-weight: 700; letter-spacing: 0.06em;
        text-transform: uppercase; padding: 5px 6px; border: 1px solid #d8d8d8;
    }
    .aging td {
        border: 1px solid #d8d8d8; padding: 6px; font-size: 9.5px;
        font-family: 'Courier New', monospace; text-align: center;
    }

    /* ── Payment details ── */
    .pay-box { border: 1px solid #d8d8d8; margin-top: 16px; }
    .pay-head {
        background: #D9C51A; color: #1a1a1a;
        font-size: 9px; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; padding: 6px 10px;
    }
    .pay-body { padding: 8px 10px; }
    .pay-row { width: 100%; border-collapse: collapse; }
    .pay-row td { border: none; padding: 2px 0; font-size: 9.5px; }
    .pay-row td.k {
        width: 22%; font-weight: 700; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.05em; font-size: 8.5px;
    }
    .pay-row td.v { font-family: 'Courier New', monospace; color: #111; }

    .note {
        margin-top: 12px; font-size: 9px; color: #555; font-style: italic;
        line-height: 1.5;
    }
    .gen-footer {
        margin-top: 12px; text-align: center;
        font-size: 9px; font-weight: 700; letter-spacing: 0.08em;
        color: #13501B; text-transform: uppercase;
        border-top: 1.5px solid #13501B; border-bottom: 1.5px solid #13501B;
        padding: 7px 0;
    }
</style>
</head>
<body>
@php
    // A negative balance means the customer is in credit — shown as "CR" by accounting convention.
    $money = fn (float $v) => number_format(abs($v), 2).($v < 0 ? ' CR' : '');
@endphp
<div class="page">

    {{-- ── Company masthead ── --}}
    <table class="masthead">
        <tr>
            @if($logoSrc)
            <td class="mast-logo"><img src="{{ $logoSrc }}" alt="NRH Intelligence"></td>
            @endif
            <td>
                <div class="co-name">{{ $company['name'] }}</div>
                <div class="co-reg">
                    Co. Reg No.: {{ $company['reg_no'] }}<br>
                    Tax Identification No: {{ $company['tax_no'] }}
                </div>
            </td>
        </tr>
    </table>

    <div class="contact">
        <div class="contact-row">
            <span class="contact-lbl">Address:</span>
            <span class="contact-val">{{ $company['address'] }}</span>
        </div>
        <div class="contact-row">
            <span class="contact-lbl">Tel:</span>
            <span class="contact-val">{{ $company['phone'] }}</span>
        </div>
        <div class="contact-row">
            <span class="contact-lbl">Email:</span>
            <span class="contact-val">{{ $company['email'] }}</span>
        </div>
    </div>

    <div class="title-bar">STATEMENT OF ACCOUNT</div>

    <table class="meta">
        <tr>
            <td class="meta-left">
                <div class="block-lbl">Statement To:</div>
                <div class="bill-name">{{ $customer->name }}</div>
                <div class="bill-field"><span class="k">Address:</span><span class="v">{{ $customer->address ?: '—' }}</span></div>
                <div class="bill-field"><span class="k">Attention:</span><span class="v">{{ $customer->contact_name ?: '—' }}</span></div>
                <div class="bill-field"><span class="k">Phone:</span><span class="v">{{ $customer->contact_phone ?: '—' }}</span></div>
                <div class="bill-field"><span class="k">Email:</span><span class="v">{{ $customer->contact_email ?: '—' }}</span></div>
            </td>
            <td class="meta-right">
                <table class="meta-table">
                    <tr><td class="k">Statement Date</td><td class="v">{{ now()->inDisplayTz()->format('d/m/Y') }}</td></tr>
                    <tr><td class="k">Period From</td><td class="v">{{ $statement->from->format('d/m/Y') }}</td></tr>
                    <tr><td class="k">Period To</td><td class="v">{{ $statement->to->format('d/m/Y') }}</td></tr>
                    <tr><td class="k">Opening Balance</td><td class="v">{{ $money($statement->openingBalance) }}</td></tr>
                    <tr class="due"><td class="k" style="background:#13501B; color:#fff;">Closing Balance (MYR)</td><td class="v">{{ $money($statement->closingBalance) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ── Ledger ── --}}
    <table class="ledger">
        <thead>
            <tr>
                <th class="col-date" style="text-align:left;">Date</th>
                <th class="col-ref" style="text-align:left;">Reference</th>
                <th style="text-align:left;">Description</th>
                <th class="col-amt" style="text-align:right;">Debit</th>
                <th class="col-amt" style="text-align:right;">Credit</th>
                <th class="col-amt" style="text-align:right;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr class="edge">
                <td>{{ $statement->from->format('d/m/Y') }}</td>
                <td></td>
                <td>Opening Balance</td>
                <td></td>
                <td></td>
                <td class="num">{{ $money($statement->openingBalance) }}</td>
            </tr>
            @forelse($statement->entries as $entry)
            <tr>
                <td>{{ $entry['date']->format('d/m/Y') }}</td>
                <td class="ref">{{ $entry['reference'] ?: '—' }}</td>
                <td>{{ $entry['description'] }}</td>
                <td class="num">{{ $entry['debit'] > 0 ? $money($entry['debit']) : '' }}</td>
                <td class="num">{{ $entry['credit'] > 0 ? $money($entry['credit']) : '' }}</td>
                <td class="num">{{ $money($entry['balance']) }}</td>
            </tr>
            @empty
            <tr><td colspan="6" style="text-align:center; color:#6b7280; padding:14px;">No invoices or payments in this period.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="3" style="text-align:right; text-transform:uppercase; letter-spacing:0.06em;">Closing Balance (MYR)</td>
                <td class="num">{{ $money($statement->totalDebit) }}</td>
                <td class="num">{{ $money($statement->totalCredit) }}</td>
                <td class="num">{{ $money($statement->closingBalance) }}</td>
            </tr>
        </tbody>
    </table>

    {{-- ── Aging ── --}}
    <div class="sub-lbl">Outstanding Invoices by Age (MYR)</div>
    <table class="aging">
        <tr>
            @foreach(\App\Services\StatementOfAccount::AGING_BUCKETS as $label)
            <th>{{ $label }}</th>
            @endforeach
            <th>Total</th>
        </tr>
        <tr>
            @foreach(array_keys(\App\Services\StatementOfAccount::AGING_BUCKETS) as $key)
            <td>{{ $money($statement->aging[$key]) }}</td>
            @endforeach
            <td style="font-weight:700;">{{ $money($statement->agingTotal) }}</td>
        </tr>
    </table>

    <div class="pay-box">
        <div class="pay-head">Online Transfer Payment Method</div>
        <div class="pay-body">
            <table class="pay-row">
                <tr><td class="k">Bank</td><td class="v">{{ $bank['name'] }}</td></tr>
                <tr><td class="k">Account No</td><td class="v">{{ $bank['account_number'] }}</td></tr>
                <tr><td class="k">Account Holder</td><td class="v">{{ $bank['account_holder'] }}</td></tr>
            </table>
        </div>
    </div>

    <div class="note">
        Please contact us if any entry on this statement does not match your records.
    </div>
    <div class="gen-footer">
        This is a computer-generated statement; no signature required
    </div>

</div>
</body>
</html>
