<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ScreeningRequest;
use App\Models\Transaction;

/**
 * What an official receipt says about one completed payment: which invoice or
 * cash request it settles, the line description, and whether that document is
 * now fully settled. Rendered by the receipt PDF (NRH's RC-DDMMYY-NN template).
 *
 * Settlement counts completed payments recorded against the invoice up to and
 * including this one, so an old receipt keeps saying "part payment" even after
 * later payments clear the invoice.
 *
 * The client portal has a copy (nrh-intelligence App\Services\PaymentReceipt)
 * — keep the two in sync so both portals print the same receipt.
 */
class PaymentReceipt
{
    public ?Invoice $invoice = null;

    public ?ScreeningRequest $screeningRequest = null;

    public string $description;

    public float $outstanding = 0.0;

    /** @var array{0: string, 1: string} headline + detail for the settlement box */
    public array $settlementNote;

    public function __construct(public Transaction $transaction)
    {
        $reference = (string) $transaction->reference;

        if ($reference !== '') {
            $this->invoice = Invoice::where('customer_id', $transaction->customer_id)
                ->where('number', $reference)
                ->first();

            $this->screeningRequest = $this->invoice ? null : ScreeningRequest::where('customer_id', $transaction->customer_id)
                ->where('reference', $reference)
                ->first();
        }

        if ($this->invoice) {
            $this->describeInvoicePayment();
        } elseif ($this->screeningRequest) {
            $this->description = 'Screening request '.$this->screeningRequest->reference;
            $this->settlementNote = ['Payment received in full.', 'Screening request '.$this->screeningRequest->reference.' is fully settled.'];
        } else {
            $this->description = $reference !== '' ? $reference : 'Payment received';
            $this->settlementNote = ['Payment received.', ''];
        }
    }

    private function describeInvoicePayment(): void
    {
        $invoice = $this->invoice;
        $tx = $this->transaction;

        $this->description = 'Invoice '.$invoice->number.($invoice->period ? ' — '.$invoice->period : '');

        $paidToDate = (float) Transaction::where('customer_id', $tx->customer_id)
            ->where('reference', $invoice->number)
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->where(fn ($q) => $q->where('created_at', '<', $tx->created_at)
                ->orWhere(fn ($q) => $q->where('created_at', $tx->created_at)->where('id', '<=', $tx->id)))
            ->sum('amount');

        $this->outstanding = max(0.0, round((float) $invoice->total - $paidToDate, 2));

        $this->settlementNote = $this->outstanding > 0
            ? ['Part payment received.', 'MYR '.number_format($this->outstanding, 2).' remains outstanding on invoice '.$invoice->number.'.']
            : ['Payment received in full.', 'Invoice '.$invoice->number.' is fully settled.'];
    }
}
