<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('webhook_id')
                ->nullable()
                ->constrained('webhooks')
                ->nullOnDelete();

            $table->string('event')->default('order.created');
            $table->string('status', 30)->default('received');

            $table->string('external_id')->nullable();
            $table->foreignId('order_id')
                ->nullable()
                ->constrained('orders')
                ->nullOnDelete();

            $table->json('request_headers')->nullable();
            $table->json('payload')->nullable();

            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->index(['webhook_id', 'status']);
            $table->index('external_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');
    }
};