<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('finance_transactions')
            ->whereNotNull('payroll_run_id')
            ->update([
                'transaction_date' => DB::table('payroll_runs')
                    ->select('period_end')
                    ->whereColumn('payroll_runs.id', 'finance_transactions.payroll_run_id'),
            ]);
    }

    public function down(): void
    {
        // Intentionally keep payroll expenses aligned with their payroll period.
        // The previous dates are not stored separately.
    }
};
