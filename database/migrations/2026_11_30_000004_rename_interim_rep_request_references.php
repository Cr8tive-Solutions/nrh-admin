<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Requests were briefly numbered REP-YYYY-NNNN before that prefix moved to the
 * per-candidate report number. Rename those requests to REQ- with the same
 * digits, so a request reference and a report number can never read alike,
 * and keep the per-request invoice's "Request …" period line in step.
 *
 * History is left as recorded: audit/activity logs, issued report snapshots,
 * notifications, and storage paths (files live under the old folder names).
 *
 * Shared DB, so this runs once.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('screening_requests')
            ->where('reference', '~', '^REP-[0-9]{4}-[0-9]+$')
            ->orderBy('id')
            ->get(['id', 'reference'])
            ->each(function ($request) {
                $renamed = 'REQ-'.substr($request->reference, 4);

                if (DB::table('screening_requests')->where('reference', $renamed)->exists()) {
                    return;
                }

                DB::table('screening_requests')->where('id', $request->id)->update(['reference' => $renamed]);
                DB::table('invoices')->where('period', 'Request '.$request->reference)->update(['period' => 'Request '.$renamed]);
            });
    }

    public function down(): void
    {
        // Irreversible by design: we cannot tell renamed requests from native REQ- ones.
    }
};
