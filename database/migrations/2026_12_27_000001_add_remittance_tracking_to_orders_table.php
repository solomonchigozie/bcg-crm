<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Existing orders are grandfathered as settled. New deliveries are
            // explicitly marked pending by OrderStatusService.
            $table->string('remittance_status')->default('remitted')->index();
            $table->decimal('remitted_amount', 12, 2)->nullable();
            $table->timestamp('remitted_at')->nullable();
            $table->foreignId('remitted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->index(
                ['delivery_agent_id', 'status', 'remittance_status'],
                'orders_agent_remittance_lookup'
            );
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_agent_remittance_lookup');
            $table->dropConstrainedForeignId('remitted_by');
            $table->dropColumn([
                'remittance_status',
                'remitted_amount',
                'remitted_at',
            ]);
        });
    }
};
