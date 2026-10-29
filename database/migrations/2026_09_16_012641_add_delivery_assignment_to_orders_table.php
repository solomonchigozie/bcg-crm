<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('delivery_agent_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('delivery_agents')
                ->nullOnDelete();

            $table->timestamp('assigned_at')
                ->nullable()
                ->after('delivery_agent_id');

            $table->foreignId('assigned_by')
                ->nullable()
                ->after('assigned_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['delivery_agent_id']);
            $table->dropForeign(['assigned_by']);

            $table->dropColumn([
                'delivery_agent_id',
                'assigned_at',
                'assigned_by',
            ]);
        });
    }
};