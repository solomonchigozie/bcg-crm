<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_transactions', function (Blueprint $table) {
            $table->foreignId('payroll_run_id')
                ->nullable()
                ->unique()
                ->after('created_by')
                ->constrained('payroll_runs')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('finance_transactions', function (Blueprint $table) {
            $table->dropForeign(['payroll_run_id']);
            $table->dropUnique(['payroll_run_id']);
            $table->dropColumn('payroll_run_id');
        });
    }
};
