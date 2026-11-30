<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\StatementOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

beforeEach(function () {
    Fixtures::seedPermissions();
    $this->admin = Fixtures::admin(['role' => 'super_admin']);
    $this->customerId = Fixtures::customer();
    $this->userId = Fixtures::customerUser($this->customerId);
    $this->as = fn () => Fixtures::actingAs($this, $this->admin);

    $this->transaction = fn (array $attrs) => DB::table('transactions')->insertGetId(array_merge([
        'customer_id' => $this->customerId,
        'type' => 'payment',
        'amount' => 100.00,
        'status' => 'completed',
        'method' => 'Bank Transfer',
        'created_at' => now(), 'updated_at' => now(),
    ], $attrs));

    $this->statement = fn (string $from, string $to) => new StatementOfAccount(
        Customer::find($this->customerId),
        Carbon::parse($from, config('app.display_timezone')),
        Carbon::parse($to, config('app.display_timezone')),
    );
});

it('carries earlier activity into the opening balance and runs the balance through the period', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-OLD', 'issued_at' => '2026-01-10', 'due_at' => '2026-02-09', 'total' => 300.00, 'status' => 'paid']);
    ($this->transaction)(['reference' => 'INV-OLD', 'amount' => 200.00, 'created_at' => '2026-01-20 02:00:00']);

    Fixtures::invoice($this->customerId, ['number' => 'INV-NEW', 'issued_at' => '2026-03-05', 'due_at' => '2026-04-04', 'total' => 106.00]);
    ($this->transaction)(['reference' => 'INV-NEW', 'amount' => 50.00, 'created_at' => '2026-03-10 02:00:00']);

    $soa = ($this->statement)('2026-03-01', '2026-03-31');

    expect($soa->openingBalance)->toBe(100.0)
        ->and($soa->entries)->toHaveCount(2)
        ->and($soa->entries->pluck('reference')->all())->toBe(['INV-NEW', 'INV-NEW'])
        ->and($soa->entries->pluck('balance')->all())->toBe([206.0, 156.0])
        ->and($soa->totalDebit)->toBe(106.0)
        ->and($soa->totalCredit)->toBe(50.0)
        ->and($soa->closingBalance)->toBe(156.0);
});

it('leaves out activity after the period end', function () {
    Fixtures::invoice($this->customerId, ['issued_at' => '2026-04-02', 'total' => 500.00]);

    $soa = ($this->statement)('2026-03-01', '2026-03-31');

    expect($soa->entries)->toBeEmpty()
        ->and($soa->closingBalance)->toBe(0.0);
});

it('dates transactions in the display timezone', function () {
    // 2026-03-31 17:00 UTC is already 1 April in Kuala Lumpur.
    ($this->transaction)(['amount' => 80.00, 'created_at' => '2026-03-31 17:00:00']);

    expect(($this->statement)('2026-03-01', '2026-03-31')->entries)->toBeEmpty()
        ->and(($this->statement)('2026-04-01', '2026-04-30')->closingBalance)->toBe(-80.0);
});

it('pairs a cash request payment with a charge so it nets to zero', function () {
    Fixtures::screeningRequest($this->customerId, $this->userId, ['reference' => 'REQ-CASH-1', 'status' => 'in_progress']);
    ($this->transaction)(['reference' => 'REQ-CASH-1', 'amount' => 68.00, 'created_at' => '2026-05-06 02:00:00']);

    $soa = ($this->statement)('2026-05-01', '2026-05-31');

    expect($soa->entries->pluck('kind')->all())->toBe(['cash_charge', 'payment'])
        ->and($soa->totalDebit)->toBe(68.0)
        ->and($soa->totalCredit)->toBe(68.0)
        ->and($soa->closingBalance)->toBe(0.0);
});

it('leaves legacy topups off the statement', function () {
    ($this->transaction)(['type' => 'topup', 'amount' => 1000.00, 'created_at' => '2026-05-06 02:00:00']);
    ($this->transaction)(['type' => 'adjustment', 'amount' => 25.00, 'created_at' => '2026-05-07 02:00:00']);

    $soa = ($this->statement)('2026-05-01', '2026-05-31');

    expect($soa->entries->pluck('kind')->all())->toBe(['adjustment'])
        ->and($soa->closingBalance)->toBe(-25.0);
});

it('no longer lets staff record a topup', function () {
    ($this->as)()->post(route('transactions.store'), [
        'customer_id' => $this->customerId,
        'type' => 'topup',
        'amount' => 500,
        'method' => 'Bank Transfer',
        'status' => 'completed',
    ])->assertSessionHasErrors('type');

    expect(DB::table('transactions')->where('customer_id', $this->customerId)->count())->toBe(0);
});

it('ignores transactions that are not completed', function () {
    ($this->transaction)(['status' => 'pending', 'created_at' => '2026-05-06 02:00:00']);

    expect(($this->statement)('2026-05-01', '2026-05-31')->entries)->toBeEmpty();
});

it('ages outstanding invoices net of verified receipts', function () {
    $this->travelTo(Carbon::parse('2026-06-30 04:00:00'));

    Fixtures::invoice($this->customerId, ['due_at' => '2026-07-15', 'total' => 100.00]);
    $partPaid = Fixtures::invoice($this->customerId, ['due_at' => '2026-06-10', 'total' => 106.00, 'status' => 'overdue']);
    Fixtures::receipt($partPaid, ['status' => 'verified', 'amount_claimed' => 6.00]);
    Fixtures::invoice($this->customerId, ['due_at' => '2026-01-01', 'total' => 250.00, 'status' => 'overdue']);
    Fixtures::invoice($this->customerId, ['due_at' => '2026-01-01', 'total' => 999.00, 'status' => 'paid']);

    $soa = ($this->statement)('2026-06-01', '2026-06-30');

    expect($soa->aging)->toBe([
        'current' => 100.0,
        '1_30' => 100.0,
        '31_60' => 0.0,
        '61_90' => 0.0,
        'over_90' => 250.0,
    ])->and($soa->agingTotal)->toBe(450.0);
});

it('shows the statement page and its PDF', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-SOA-1', 'issued_at' => '2026-03-05', 'total' => 106.00]);
    $customer = Customer::find($this->customerId);

    ($this->as)()->get(route('statements.show', ['customer' => $customer, 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertOk()
        ->assertSee('INV-SOA-1')
        ->assertSee('106.00');

    ($this->as)()->get(route('statements.pdf', ['customer' => $customer, 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('redirects the picker to the chosen customer statement', function () {
    $customer = Customer::find($this->customerId);

    ($this->as)()->get(route('statements.index', ['customer_id' => $customer->id, 'from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertRedirect(route('statements.show', ['customer' => $customer, 'from' => '2026-03-01', 'to' => '2026-03-31']));

    ($this->as)()->get(route('statements.index'))->assertOk()->assertSee($customer->name);
});

it('books the unpaid remainder as a payment when an invoice is marked paid', function () {
    $invoiceId = Fixtures::invoice($this->customerId, ['total' => 106.00]);
    Fixtures::receipt($invoiceId, ['status' => 'verified', 'amount_claimed' => 6.00]);

    ($this->as)()->patch(route('invoices.paid', Invoice::find($invoiceId)))->assertRedirect();

    $invoice = Invoice::find($invoiceId);
    $tx = DB::table('transactions')->where('customer_id', $this->customerId)->sole();

    expect($invoice->status)->toBe('paid')
        ->and($tx->type)->toBe('payment')
        ->and((float) $tx->amount)->toBe(100.0)
        ->and($tx->reference)->toBe($invoice->number)
        ->and($tx->status)->toBe('completed');
});

it('does not book a second payment for an invoice that is already paid', function () {
    $invoiceId = Fixtures::invoice($this->customerId, ['status' => 'paid']);

    ($this->as)()->patch(route('invoices.paid', Invoice::find($invoiceId)))->assertRedirect();

    expect(DB::table('transactions')->where('customer_id', $this->customerId)->count())->toBe(0);
});
