<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Transaction;
use App\Services\PaymentReceipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = Transaction::with('customer')->latest();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$search}%"));
        }

        $transactions = $query->paginate(25)->withQueryString();

        return view('transactions.index', compact('transactions'));
    }

    public function create()
    {
        $customers = Customer::orderBy('name')->get();

        return view('transactions.create', compact('customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            // Billing is credit or cash only — topups are no longer recorded.
            'type' => 'required|in:payment,adjustment',
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|string|max:100',
            'reference' => 'nullable|string|max:255',
            'payment_reference' => 'nullable|string|max:200',
            'notes' => 'nullable|string',
            'status' => 'required|string|max:50',
        ]);

        // Inside a DB transaction so the receipt-number advisory lock holds.
        DB::transaction(fn () => Transaction::create($data));

        return redirect()->route('transactions.index')->with('success', 'Transaction recorded.');
    }

    /**
     * The official receipt for a completed payment, streamed inline. The
     * client portal prints the same receipt for the customer.
     */
    public function receipt(Transaction $transaction)
    {
        abort_unless($transaction->receipt_number, 404);

        $transaction->load('customer');

        $logoPath = public_path('images/nrh-logo.png');
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
            : '';

        $pdf = Pdf::loadView('transactions.receipt-pdf', [
            'receipt' => new PaymentReceipt($transaction),
            'logoSrc' => $logoSrc,
            'company' => config('billing.company'),
            'enquiryEmails' => config('billing.receipt_enquiry_emails'),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($transaction->receipt_number.'.pdf');
    }
}
