<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('finance_transactions')
            ->whereNotNull('payroll_run_id')
            ->update([
                'transaction_date' => DB::table('payroll_runs')
                    ->select('period_start')
                    ->whereColumn('payroll_runs.id', 'finance_transactions.payroll_run_id'),
            ]);
    }

    public function down(): void
    {
        // Intentionally do not restore the old processing-date values.
        // The original dates are not stored separately, and reverting them
        // would reintroduce the accounting-period mismatch.
    }
};
