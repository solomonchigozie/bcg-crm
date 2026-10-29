<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('code')->unique();

            $table->enum('type', [
                'office',
                'warehouse',
                'delivery_agent',
                'depot',
                'other',
            ])->default('warehouse');

            $table->string('country')->default('Nigeria');
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();

            $table->foreignId('delivery_agent_id')
                ->nullable()
                ->unique()
                ->constrained('delivery_agents')
                ->nullOnDelete();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['type', 'is_active']);
            $table->index(['country', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};