<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_inventory_allocations', function (Blueprint $table) {
            $table->foreignId('source_location_id')
                ->nullable()
                ->after('location_id')
                ->constrained('locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_inventory_allocations', function (Blueprint $table) {
            $table->dropForeign(['source_location_id']);
            $table->dropColumn('source_location_id');
        });
    }
};