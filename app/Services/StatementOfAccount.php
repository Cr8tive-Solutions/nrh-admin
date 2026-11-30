<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ScreeningRequest;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A customer's Statement of Account for a period, built from the billing
 * tables on the fly (nothing is stored).
 *
 * Ledger rules — balance is the amount the customer owes:
 *  - DEBIT:  every invoice, dated by issued_at.
 *  - CREDIT: every completed payment or adjustment, dated by created_at in the
 *            display timezone. Topups are left out: customers are billed only
 *            by credit (monthly invoice) or cash (per request), and the few
 *            legacy topup rows are prepaid funds, not settlement of a charge.
 *  - Cash per-request payments settle a request that never gets an invoice, so
 *    each one is paired with a synthetic DEBIT for that request — the two net
 *    to zero instead of leaving an unexplained credit on the statement.
 *
 * Aging covers invoices that are still unpaid/overdue today, net of verified
 * receipts, bucketed by days past due_at.
 *
 * The client portal has a copy (nrh-intelligence App\Services\StatementOfAccount)
 * that customers see — keep the two in sync.
 */
class StatementOfAccount
{
    public const AGING_BUCKETS = [
        'current' => 'Current',
        '1_30' => '1–30 days',
        '31_60' => '31–60 days',
        '61_90' => '61–90 days',
        'over_90' => '90+ days',
    ];

    /**
     * @var Collection<int, array{date: Carbon, kind: string, reference: string, description: string, debit: float, credit: float, balance: float, invoice: ?Invoice}>
     */
    public Collection $entries;

    public float $openingBalance = 0.0;

    public float $totalDebit = 0.0;

    public float $totalCredit = 0.0;

    public float $closingBalance = 0.0;

    /** @var array<string, float> */
    public array $aging = [];

    public float $agingTotal = 0.0;

    /**
     * @param  Carbon  $from  first day of the period, display timezone
     * @param  Carbon  $to  last day of the period, display timezone
     */
    public function __construct(public Customer $customer, public Carbon $from, public Carbon $to)
    {
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->endOfDay();

        $this->buildLedger();
        $this->buildAging();
    }

    private function buildLedger(): void
    {
        $lines = $this->invoiceLines()->concat($this->transactionLines())
            ->sortBy([['date', 'asc'], ['at', 'asc'], ['order', 'asc']])
            ->values();

        $fromDate = $this->from->toDateString();

        $this->openingBalance = round($lines
            ->filter(fn ($line) => $line['date']->toDateString() < $fromDate)
            ->sum(fn ($line) => $line['debit'] - $line['credit']), 2);

        $running = $this->openingBalance;

        $this->entries = $lines
            ->filter(fn ($line) => $line['date']->toDateString() >= $fromDate)
            ->map(function ($line) use (&$running) {
                $running = round($running + $line['debit'] - $line['credit'], 2);
                unset($line['at'], $line['order']);

                return $line + ['balance' => $running];
            })
            ->values();

        $this->totalDebit = round($this->entries->sum('debit'), 2);
        $this->totalCredit = round($this->entries->sum('credit'), 2);
        $this->closingBalance = $running;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function invoiceLines(): Collection
    {
        return Invoice::where('customer_id', $this->customer->id)
            ->whereDate('issued_at', '<=', $this->to->toDateString())
            ->get()
            ->map(fn (Invoice $invoice) => [
                // issued_at is a calendar date, already in local terms.
                'date' => Carbon::parse($invoice->issued_at->toDateString(), config('app.display_timezone')),
                'at' => $invoice->created_at?->getTimestamp() ?? 0,
                'order' => 0,
                'kind' => 'invoice',
                'reference' => $invoice->number,
                'description' => 'Invoice'.($invoice->period ? ' — '.$invoice->period : ''),
                'debit' => (float) $invoice->total,
                'credit' => 0.0,
                'invoice' => $invoice,
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function transactionLines(): Collection
    {
        $transactions = Transaction::where('customer_id', $this->customer->id)
            ->where('status', 'completed')
            ->whereIn('type', ['payment', 'adjustment'])
            ->where('created_at', '<=', $this->to->copy()->utc())
            ->get();

        // Payments that settle an uninvoiced (cash) request, keyed by reference.
        $cashRequestRefs = ScreeningRequest::where('customer_id', $this->customer->id)
            ->whereNull('invoice_id')
            ->whereIn('reference', $transactions->where('type', 'payment')->pluck('reference')->filter()->unique())
            ->pluck('reference')
            ->flip();

        return $transactions->flatMap(function (Transaction $tx) use ($cashRequestRefs) {
            $date = $tx->created_at->inDisplayTz();
            $base = ['date' => $date, 'at' => $tx->created_at->getTimestamp(), 'reference' => (string) $tx->reference, 'invoice' => null];

            $credit = $base + [
                'order' => 2,
                'kind' => $tx->type,
                'description' => ucfirst($tx->type).($tx->method ? ' — '.$tx->method : ''),
                'debit' => 0.0,
                'credit' => (float) $tx->amount,
            ];

            if ($tx->type !== 'payment' || ! isset($cashRequestRefs[$tx->reference])) {
                return [$credit];
            }

            return [
                $base + [
                    'order' => 1,
                    'kind' => 'cash_charge',
                    'description' => 'Screening request (cash)',
                    'debit' => (float) $tx->amount,
                    'credit' => 0.0,
                ],
                $credit,
            ];
        });
    }

    private function buildAging(): void
    {
        $this->aging = array_fill_keys(array_keys(self::AGING_BUCKETS), 0.0);
        $today = now()->inDisplayTz()->startOfDay();

        Invoice::where('customer_id', $this->customer->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->withSum(['receipts as verified_total' => fn ($q) => $q->where('status', 'verified')], 'amount_claimed')
            ->get()
            ->each(function (Invoice $invoice) use ($today) {
                $outstanding = round((float) $invoice->total - (float) $invoice->verified_total, 2);

                if ($outstanding <= 0) {
                    return;
                }

                $due = Carbon::parse($invoice->due_at->toDateString(), config('app.display_timezone'));
                $daysPastDue = $due->greaterThanOrEqualTo($today) ? 0 : (int) $due->diffInDays($today);

                $bucket = match (true) {
                    $daysPastDue === 0 => 'current',
                    $daysPastDue <= 30 => '1_30',
                    $daysPastDue <= 60 => '31_60',
                    $daysPastDue <= 90 => '61_90',
                    default => 'over_90',
                };

                $this->aging[$bucket] = round($this->aging[$bucket] + $outstanding, 2);
            });

        $this->agingTotal = round(array_sum($this->aging), 2);
    }
}
