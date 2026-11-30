<?php

use App\Models\Invoice;
use Tests\Support\Fixtures;

beforeEach(function () {
    Fixtures::seedPermissions();
    $this->customerId = Fixtures::customer();
    $this->invoiceId = Fixtures::invoice($this->customerId);

    $this->pdfHtml = fn (Invoice $invoice) => (string) $this->view('invoices.invoice-pdf', [
        'invoice' => $invoice->load(['items', 'customer', 'screeningRequests']),
        'logoSrc' => '',
        'bank' => config('billing.bank'),
        'company' => config('billing.company'),
        'chequePayee' => config('billing.cheque_payee'),
        'paymentTerm' => '30 DAYS',
        'statusBadge' => 'badge-unpaid',
    ]);
});

it('lets staff set the PO number and prints it on the invoice PDF', function () {
    Fixtures::actingAs($this, Fixtures::admin())
        ->patch(route('invoices.po-number', Invoice::find($this->invoiceId)), ['po_number' => '  PO-7781  '])
        ->assertRedirect()
        ->assertSessionHas('success');

    $invoice = Invoice::find($this->invoiceId);

    expect($invoice->po_number)->toBe('PO-7781')
        ->and(($this->pdfHtml)($invoice))->toContain('PO-7781');
});

it('prints NIL when the PO number is cleared', function () {
    Invoice::find($this->invoiceId)->update(['po_number' => 'PO-OLD']);

    Fixtures::actingAs($this, Fixtures::admin())
        ->patch(route('invoices.po-number', Invoice::find($this->invoiceId)), ['po_number' => ''])
        ->assertRedirect();

    $invoice = Invoice::find($this->invoiceId);

    expect($invoice->po_number)->toBeNull()
        ->and(($this->pdfHtml)($invoice))->toContain('NIL')->not->toContain('PO-OLD');
});

it('allows the PO number on a paid invoice', function () {
    Invoice::find($this->invoiceId)->update(['status' => 'paid']);

    Fixtures::actingAs($this, Fixtures::admin())
        ->patch(route('invoices.po-number', Invoice::find($this->invoiceId)), ['po_number' => 'PO-LATE']);

    expect(Invoice::find($this->invoiceId)->po_number)->toBe('PO-LATE');
});

it('rejects a PO number longer than 100 characters', function () {
    Fixtures::actingAs($this, Fixtures::admin())
        ->patch(route('invoices.po-number', Invoice::find($this->invoiceId)), ['po_number' => str_repeat('9', 101)])
        ->assertSessionHasErrors('po_number');

    expect(Invoice::find($this->invoiceId)->po_number)->toBeNull();
});

it('keeps staff without invoice.manage from editing the PO number', function () {
    Fixtures::actingAs($this, Fixtures::admin(['role' => 'viewer']))
        ->patch(route('invoices.po-number', Invoice::find($this->invoiceId)), ['po_number' => 'PO-NOPE'])
        ->assertForbidden();

    expect(Invoice::find($this->invoiceId)->po_number)->toBeNull();
});

it('shows the PO number form on the invoice page', function () {
    Invoice::find($this->invoiceId)->update(['po_number' => 'PO-ON-PAGE']);

    Fixtures::actingAs($this, Fixtures::admin())
        ->get(route('invoices.show', Invoice::find($this->invoiceId)))
        ->assertOk()
        ->assertSee(route('invoices.po-number', Invoice::find($this->invoiceId)))
        ->assertSee('PO-ON-PAGE');
});
