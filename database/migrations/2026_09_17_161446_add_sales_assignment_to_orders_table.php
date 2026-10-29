<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('assigned_user_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('sales_assigned_at')
                ->nullable()
                ->after('assigned_user_id');

            $table->foreignId('sales_assigned_by')
                ->nullable()
                ->after('sales_assigned_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(['assigned_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['assigned_user_id']);
            $table->dropForeign(['sales_assigned_by']);

            $table->dropIndex(['assigned_user_id', 'status']);

            $table->dropColumn([
                'assigned_user_id',
                'sales_assigned_at',
                'sales_assigned_by',
            ]);
        });
    }
};