<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\StatementOfAccount;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StatementController extends Controller
{
    /**
     * Customer picker. Choosing a customer redirects to their statement so the
     * statement URL carries the hashid like every other customer page.
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'nullable|integer|exists:customers,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        if (! empty($data['customer_id'])) {
            return redirect()->route('statements.show', array_filter([
                'customer' => Customer::findOrFail($data['customer_id']),
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
            ]));
        }

        $customers = Customer::orderBy('name')->get(['id', 'name']);
        [$from, $to] = $this->period($request);

        return view('statements.index', compact('customers', 'from', 'to'));
    }

    public function show(Request $request, Customer $customer)
    {
        [$from, $to] = $this->period($request);
        $statement = new StatementOfAccount($customer, $from, $to);
        $customers = Customer::orderBy('name')->get(['id', 'name']);

        return view('statements.show', compact('customer', 'statement', 'customers'));
    }

    /**
     * Render the statement as a PDF in the invoice's house style and stream it
     * inline so staff can view, download or forward it.
     */
    public function pdf(Request $request, Customer $customer)
    {
        [$from, $to] = $this->period($request);
        $statement = new StatementOfAccount($customer, $from, $to);

        $logoPath = public_path('images/nrh-logo.png');
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
            : '';

        $company = config('billing.company');
        $bank = config('billing.bank');

        $pdf = Pdf::loadView('statements.statement-pdf', compact('customer', 'statement', 'logoSrc', 'company', 'bank'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream('SOA-'.str($customer->name)->slug().'-'.$statement->to->format('Ymd').'.pdf');
    }

    /**
     * The requested period in the display timezone. Defaults to the start of
     * the month two months back through today — the last three statement
     * months. A reversed range is swapped rather than rejected.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $tz = config('app.display_timezone');
        $today = now()->inDisplayTz();

        $from = $request->filled('from')
            ? Carbon::parse($request->from, $tz)
            : $today->copy()->subMonthsNoOverflow(2)->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to, $tz) : $today->copy();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }
}
