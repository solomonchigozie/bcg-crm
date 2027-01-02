<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('payment_type', 40);
            $table->decimal('monthly_salary', 12, 2)->nullable();
            $table->decimal('commission_per_order', 12, 2)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 30)->default('processed');
            $table->unsignedInteger('staff_count')->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['period_start', 'period_end'], 'payroll_period_unique');
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_type', 40);
            $table->decimal('monthly_salary', 12, 2)->default(0);
            $table->decimal('commission_per_order', 12, 2)->default(0);
            $table->unsignedInteger('commission_orders_count')->default(0);
            $table->decimal('commission_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->json('commission_order_ids')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'user_id'], 'payroll_run_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('pay_rates');
    }
};
