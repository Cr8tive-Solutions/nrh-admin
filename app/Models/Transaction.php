<?php

namespace App\Models;

use App\Traits\HasHashid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Transaction extends Model
{
    use HasHashid;

    protected $fillable = [
        'customer_id', 'type', 'amount', 'reference',
        'status', 'method', 'notes', 'payment_reference',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * Every completed payment is issued an official receipt number the moment
     * it is recorded. Only this portal writes transactions; the client portal
     * reads the stored number.
     */
    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction) {
            if ($transaction->receipt_number === null && $transaction->issuesReceipt()) {
                $transaction->receipt_number = self::generateReceiptNumber(now());
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Only completed payments get a receipt — not adjustments or pending rows. */
    public function issuesReceipt(): bool
    {
        return $this->type === 'payment' && $this->status === 'completed';
    }

    /**
     * Next receipt number for the given day: RC-DDMMYY-NN, where NN is the
     * day's sequence in the display timezone (it simply widens past 99).
     * Serialised with a transaction-scoped advisory lock, like invoice numbers;
     * the unique index on receipt_number backs it up.
     */
    public static function generateReceiptNumber(Carbon $at): string
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['transactions.receipt_number']);

        $prefix = 'RC-'.$at->copy()->inDisplayTz()->format('dmy').'-';

        $last = self::where('receipt_number', 'like', $prefix.'%')
            ->orderByRaw('LENGTH(receipt_number) DESC, receipt_number DESC')
            ->value('receipt_number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad($seq, 2, '0', STR_PAD_LEFT);
    }
}
