<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every completed payment gets an official receipt, numbered RC-DDMMYY-NN
 * (receipt date in the display timezone + a two-digit daily sequence), the
 * format of NRH's receipt template. The number is stored so it never changes
 * once issued. `payment_reference` holds the customer's own bank reference,
 * printed as "Payment Reference ID" on the receipt.
 *
 * Existing completed payments are numbered here in the order they were
 * recorded, and pick up the bank reference of the customer receipt they were
 * verified from (the verify flow wrote "Receipt #N verified…" into notes).
 *
 * Shared DB, so this runs once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transactions') || Schema::hasColumn('transactions', 'receipt_number')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('receipt_number', 30)->nullable()->unique();
            $table->string('payment_reference', 200)->nullable();
        });

        $tz = config('app.display_timezone');
        $sequenceByDay = [];

        DB::table('transactions')
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'created_at', 'notes'])
            ->each(function ($tx) use ($tz, &$sequenceByDay) {
                $day = Carbon::parse($tx->created_at, 'UTC')->setTimezone($tz)->format('dmy');
                $sequenceByDay[$day] = ($sequenceByDay[$day] ?? 0) + 1;

                $paymentReference = preg_match('/Receipt #(\d+) verified/', (string) $tx->notes, $m)
                    ? DB::table('invoice_payment_receipts')->where('id', $m[1])->value('reference')
                    : null;

                DB::table('transactions')->where('id', $tx->id)->update([
                    'receipt_number' => 'RC-'.$day.'-'.str_pad($sequenceByDay[$day], 2, '0', STR_PAD_LEFT),
                    'payment_reference' => $paymentReference,
                ]);
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'receipt_number')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropUnique(['receipt_number']);
                $table->dropColumn(['receipt_number', 'payment_reference']);
            });
        }
    }
};
