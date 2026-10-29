<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_inventory_allocations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('location_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedInteger('quantity')->default(0);

            $table->unsignedInteger('reserved_quantity')->default(0);

            $table->unsignedInteger('consumed_quantity')->default(0);

            $table->unsignedInteger('released_quantity')->default(0);

            $table->timestamps();

            $table->index(['order_id', 'product_id']);
            $table->index(['location_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_inventory_allocations');
    }
};