@extends('layouts.admin')

@section('title', 'Statement — '.$customer->name)
@section('page-title', 'Statement of Account')
@section('page-subtitle', $customer->name)

@php
    $period = ['from' => $statement->from->toDateString(), 'to' => $statement->to->toDateString()];
    // A negative balance means the customer is in credit — shown as "CR" by accounting convention.
    $money = fn (float $v) => number_format(abs($v), 2).($v < 0 ? ' CR' : '');
@endphp

@section('header-actions')
    <a href="{{ route('customers.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-700">← Customer</a>
    <a href="{{ route('statements.pdf', ['customer' => $customer] + $period) }}" target="_blank" rel="noopener" class="nrh-btn nrh-btn-ghost" style="font-size:12px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
        View PDF
    </a>
@endsection

@section('content')

@include('statements._filters', ['from' => $statement->from, 'to' => $statement->to])

{{-- Summary --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
    @foreach([
        ['Opening balance', $statement->openingBalance, 'As at '.$statement->from->format('d M Y')],
        ['Invoiced', $statement->totalDebit, 'Debits in period'],
        ['Received', $statement->totalCredit, 'Credits in period'],
        ['Closing balance', $statement->closingBalance, 'As at '.$statement->to->format('d M Y')],
    ] as [$label, $value, $hint])
    <div class="bg-white rounded-lg border border-gray-200 px-4 py-3">
        <div class="text-xs text-gray-500 uppercase font-medium">{{ $label }}</div>
        <div class="font-mono text-lg font-semibold mt-1 {{ $loop->last && $value > 0 ? 'text-red-700' : 'text-gray-900' }}">MYR {{ $money($value) }}</div>
        <div class="text-xs text-gray-400 mt-0.5">{{ $hint }}</div>
    </div>
    @endforeach
</div>

{{-- Ledger --}}
<div class="bg-white rounded-lg border border-gray-200 overflow-hidden mb-4">
    <table class="nrh-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Reference</th>
                <th>Description</th>
                <th style="text-align:right;">Debit (MYR)</th>
                <th style="text-align:right;">Credit (MYR)</th>
                <th style="text-align:right;">Balance (MYR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-gray-500 text-xs">{{ $statement->from->format('d M Y') }}</td>
                <td></td>
                <td class="font-medium text-gray-700">Opening balance</td>
                <td></td>
                <td></td>
                <td class="font-mono text-xs font-medium" style="text-align:right;">{{ $money($statement->openingBalance) }}</td>
            </tr>
            @forelse($statement->entries as $entry)
            <tr>
                <td class="text-gray-500 text-xs">{{ $entry['date']->format('d M Y') }}</td>
                <td class="font-mono text-xs text-gray-700">
                    @if($entry['invoice'])
                    <a href="{{ route('invoices.show', $entry['invoice']) }}" class="text-emerald-700 hover:text-emerald-900">{{ $entry['reference'] }}</a>
                    @else
                    {{ $entry['reference'] ?: '—' }}
                    @endif
                </td>
                <td class="text-gray-700">
                    {{ $entry['description'] }}
                    @if($entry['invoice'])
                    <span class="badge {{ $entry['invoice']->statusBadgeClass() }} ml-1">{{ $entry['invoice']->status }}</span>
                    @endif
                </td>
                <td class="font-mono text-xs" style="text-align:right;">{{ $entry['debit'] > 0 ? $money($entry['debit']) : '' }}</td>
                <td class="font-mono text-xs" style="text-align:right;">{{ $entry['credit'] > 0 ? $money($entry['credit']) : '' }}</td>
                <td class="font-mono text-xs font-medium" style="text-align:right;">{{ $money($entry['balance']) }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-sm text-gray-400" style="padding:32px 20px;">No invoices or payments in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="border-t border-gray-200 bg-gray-50">
                <td colspan="3" class="font-semibold text-gray-900">Closing balance</td>
                <td class="font-mono text-xs font-semibold" style="text-align:right;">{{ $money($statement->totalDebit) }}</td>
                <td class="font-mono text-xs font-semibold" style="text-align:right;">{{ $money($statement->totalCredit) }}</td>
                <td class="font-mono text-xs font-semibold" style="text-align:right;">{{ $money($statement->closingBalance) }}</td>
            </tr>
        </tfoot>
    </table>
</div>

{{-- Aging --}}
<div class="bg-white rounded-lg border border-gray-200 px-4 py-3">
    <div class="flex items-baseline justify-between mb-2">
        <div class="text-xs text-gray-500 uppercase font-medium">Outstanding invoices by age (as at today)</div>
        <div class="font-mono text-sm font-semibold text-gray-900">MYR {{ $money($statement->agingTotal) }}</div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        @foreach(\App\Services\StatementOfAccount::AGING_BUCKETS as $key => $label)
        <div class="rounded-md border border-gray-100 px-3 py-2">
            <div class="text-xs text-gray-500">{{ $label }}</div>
            <div class="font-mono text-sm mt-0.5 {{ $key !== 'current' && $statement->aging[$key] > 0 ? 'text-red-700 font-semibold' : 'text-gray-900' }}">{{ $money($statement->aging[$key]) }}</div>
        </div>
        @endforeach
    </div>
</div>

@endsection
