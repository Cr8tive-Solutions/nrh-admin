<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices gain the customer's purchase order number, set by staff from the
 * invoice page and printed in the "P.O No" box on the invoice PDF in both
 * portals (which printed a hard-coded "NIL" before). Nullable — most invoices
 * have no PO, and the PDF still prints "NIL" for those.
 *
 * Shared DB, so this runs once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices') || Schema::hasColumn('invoices', 'po_number')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('po_number', 100)->nullable()->after('number');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'po_number')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('po_number');
            });
        }
    }
};
