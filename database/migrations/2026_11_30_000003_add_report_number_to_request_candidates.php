<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each candidate gets their own report number, REP-YYYY-NNNN (a running
 * sequence per year in the display timezone), printed on that candidate's
 * screening report. The request keeps its own REQ-YYYY-NNNN reference.
 * The client portal assigns the number when it creates the candidate.
 *
 * Existing candidates are numbered here in the order they were created.
 *
 * Shared DB, so this runs once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('request_candidates') || Schema::hasColumn('request_candidates', 'report_number')) {
            return;
        }

        Schema::table('request_candidates', function (Blueprint $table) {
            $table->string('report_number', 30)->nullable()->unique();
        });

        $tz = config('app.display_timezone');
        $sequenceByYear = [];

        DB::table('request_candidates')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'created_at'])
            ->each(function ($candidate) use ($tz, &$sequenceByYear) {
                $year = Carbon::parse($candidate->created_at, 'UTC')->setTimezone($tz)->format('Y');
                $sequenceByYear[$year] = ($sequenceByYear[$year] ?? 0) + 1;

                DB::table('request_candidates')->where('id', $candidate->id)->update([
                    'report_number' => 'REP-'.$year.'-'.str_pad($sequenceByYear[$year], 4, '0', STR_PAD_LEFT),
                ]);
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('request_candidates') && Schema::hasColumn('request_candidates', 'report_number')) {
            Schema::table('request_candidates', function (Blueprint $table) {
                $table->dropUnique(['report_number']);
                $table->dropColumn('report_number');
            });
        }
    }
};
