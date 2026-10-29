<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->string('order_number')->unique();

            $table->foreignId('customer_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('offer_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            /*
             * Snapshot the offer name so historical orders remain
             * understandable even if the offer is later changed.
             */
            $table->string('offer_name');

            $table->string('status')->default('new')->index();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);

            $table->string('payment_method')->default('pay_on_delivery');
            $table->string('payment_status')->default('unpaid');

            /*
             * Marketing / attribution data.
             */
            $table->string('source')->nullable();

            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_content')->nullable();
            $table->string('utm_term')->nullable();

            $table->string('fbclid')->nullable();
            $table->text('landing_page_url')->nullable();

            $table->text('notes')->nullable();

            /*
             * Idempotency protection.
             *
             * A sales page can send the same request twice because of
             * double-clicks, network retries, etc.
             */
            $table->string('idempotency_key')->nullable()->unique();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['offer_id', 'created_at']);
            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};