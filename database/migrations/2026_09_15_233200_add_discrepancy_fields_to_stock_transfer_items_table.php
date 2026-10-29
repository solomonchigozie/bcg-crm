<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->unsignedInteger('discrepancy_quantity')
                ->default(0)
                ->after('received_quantity');

            $table->text('discrepancy_reason')
                ->nullable()
                ->after('discrepancy_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn([
                'discrepancy_quantity',
                'discrepancy_reason',
            ]);
        });
    }
};