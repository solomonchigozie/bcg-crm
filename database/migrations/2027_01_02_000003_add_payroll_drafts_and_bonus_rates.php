<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_rates', function (Blueprint $table) {
            $table->decimal('upsell_commission_per_sale', 12, 2)->nullable();
            $table->unsignedInteger('delivery_target_count')->nullable();
            $table->decimal('delivery_target_bonus', 12, 2)->nullable();
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('payroll_label')->nullable()->after('period_end');
            $table->text('notes')->nullable()->after('payroll_label');
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->unsignedInteger('assigned_orders_count')->default(0)->after('commission_orders_count');
            $table->unsignedInteger('delivered_orders_count')->default(0)->after('assigned_orders_count');
            $table->unsignedInteger('delivery_target_count')->nullable()->after('delivered_orders_count');
            $table->decimal('delivery_target_bonus', 12, 2)->nullable()->after('delivery_target_count');
            $table->decimal('delivery_target_bonus_earned', 12, 2)->default(0)->after('delivery_target_bonus');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn([
                'assigned_orders_count',
                'delivered_orders_count',
                'delivery_target_count',
                'delivery_target_bonus',
                'delivery_target_bonus_earned',
            ]);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['payroll_label', 'notes']);
        });

        Schema::table('pay_rates', function (Blueprint $table) {
            $table->dropColumn([
                'upsell_commission_per_sale',
                'delivery_target_count',
                'delivery_target_bonus',
            ]);
        });
    }
};
