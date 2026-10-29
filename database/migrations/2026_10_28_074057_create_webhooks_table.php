<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('token', 64)->unique();
            $table->string('secret', 128);

            $table->string('provider')->nullable();
            $table->boolean('is_active')->default(true);

            $table->json('field_mapping')->nullable();
            $table->json('settings')->nullable();

            $table->timestamp('last_received_at')->nullable();

            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhooks');
    }
};