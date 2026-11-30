<?php

use App\Models\InvoicePaymentReceipt;
use App\Models\Transaction;
use App\Services\PaymentReceipt;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

beforeEach(function () {
    Fixtures::seedPermissions();
    $this->admin = Fixtures::admin();
    $this->customerId = Fixtures::customer();
    $this->as = fn () => Fixtures::actingAs($this, $this->admin);

    $this->payment = fn (array $attrs = []) => DB::transaction(fn () => Transaction::create(array_merge([
        'customer_id' => $this->customerId,
        'type' => 'payment',
        'amount' => 106.00,
        'status' => 'completed',
        'method' => 'Bank Transfer',
    ], $attrs)));
});

it('numbers each completed payment RC-DDMMYY-NN by its local day', function () {
    // 16:30 UTC on 21 Sep is already 22 Sep in Kuala Lumpur.
    $this->travelTo(Carbon::parse('2026-09-21 16:30:00', 'UTC'));

    $first = ($this->payment)();
    $second = ($this->payment)();

    $this->travelTo(Carbon::parse('2026-09-23 02:00:00', 'UTC'));
    $nextDay = ($this->payment)();

    expect($first->receipt_number)->toBe('RC-220926-01')
        ->and($second->receipt_number)->toBe('RC-220926-02')
        ->and($nextDay->receipt_number)->toBe('RC-230926-01');
});

it('issues no receipt for adjustments or payments that are not completed', function () {
    expect(($this->payment)(['type' => 'adjustment'])->receipt_number)->toBeNull()
        ->and(($this->payment)(['status' => 'pending'])->receipt_number)->toBeNull();
});

it('records the customer bank reference and a receipt when their receipt is verified', function () {
    $invoiceId = Fixtures::invoice($this->customerId, ['total' => 106.00]);
    $receiptId = Fixtures::receipt($invoiceId, ['amount_claimed' => 106.00, 'reference' => 'MBB-778812']);

    ($this->as)()->post(route('payment-receipts.verify', InvoicePaymentReceipt::find($receiptId)))->assertRedirect();

    $tx = Transaction::where('customer_id', $this->customerId)->sole();

    expect($tx->receipt_number)->toStartWith('RC-')
        ->and($tx->payment_reference)->toBe('MBB-778812');
});

it('lets staff record a payment reference on a manual payment', function () {
    ($this->as)()->post(route('transactions.store'), [
        'customer_id' => $this->customerId,
        'type' => 'payment',
        'amount' => 50,
        'method' => 'Bank Transfer',
        'reference' => 'INV-2026-0001',
        'payment_reference' => 'CIMB-1234',
        'status' => 'completed',
    ])->assertRedirect();

    $tx = Transaction::where('customer_id', $this->customerId)->sole();

    expect($tx->payment_reference)->toBe('CIMB-1234')
        ->and($tx->receipt_number)->not->toBeNull();
});

it('says part payment until the invoice is covered, then fully settled', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-RC-1', 'total' => 106.00]);

    $part = ($this->payment)(['reference' => 'INV-RC-1', 'amount' => 6.00]);
    $this->travel(1)->minutes();
    $rest = ($this->payment)(['reference' => 'INV-RC-1', 'amount' => 100.00]);

    $partReceipt = new PaymentReceipt($part->fresh());
    $restReceipt = new PaymentReceipt($rest->fresh());

    expect($partReceipt->invoice->number)->toBe('INV-RC-1')
        ->and($partReceipt->outstanding)->toBe(100.0)
        ->and($partReceipt->settlementNote[0])->toBe('Part payment received.')
        ->and($restReceipt->settlementNote)->toBe(['Payment received in full.', 'Invoice INV-RC-1 is fully settled.']);
});

it('describes a cash request payment by its request reference', function () {
    $userId = Fixtures::customerUser($this->customerId);
    Fixtures::screeningRequest($this->customerId, $userId, ['reference' => 'REQ-RC-9']);

    $receipt = new PaymentReceipt(($this->payment)(['reference' => 'REQ-RC-9']));

    expect($receipt->invoice)->toBeNull()
        ->and($receipt->description)->toBe('Screening request REQ-RC-9')
        ->and($receipt->settlementNote[1])->toBe('Screening request REQ-RC-9 is fully settled.');
});

it('prints the receipt in the template layout', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-RC-PDF', 'total' => 106.00]);
    $tx = ($this->payment)(['reference' => 'INV-RC-PDF', 'payment_reference' => 'REF-PDF-1']);

    $html = (string) $this->view('transactions.receipt-pdf', [
        'receipt' => new PaymentReceipt($tx->load('customer')),
        'logoSrc' => '',
        'company' => config('billing.company'),
        'enquiryEmails' => config('billing.receipt_enquiry_emails'),
    ]);

    expect($html)->toContain('OFFICIAL RECEIPT')
        ->toContain($tx->receipt_number)
        ->toContain('INV-RC-PDF')
        ->toContain('REF-PDF-1')
        ->toContain('RM 106.00')
        ->toContain('Invoice INV-RC-PDF is fully settled.')
        ->toContain('rebecca@nrhintelligence.com');
});

it('streams the receipt PDF for a payment and 404s for anything without one', function () {
    $payment = ($this->payment)();
    $adjustment = ($this->payment)(['type' => 'adjustment']);

    ($this->as)()->get(route('transactions.receipt', $payment))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    ($this->as)()->get(route('transactions.receipt', $adjustment))->assertNotFound();
});
