<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // $table->timestamp('delivered_at')
            //     ->nullable()
            //     ->after('out_for_delivery_at');

            $table->timestamp('failed_delivery_at')
                ->nullable()
                ->after('delivered_at');

            $table->timestamp('returned_at')
                ->nullable()
                ->after('failed_delivery_at');

            $table->text('delivery_failure_reason')
                ->nullable()
                ->after('returned_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                // 'delivered_at',
                'failed_delivery_at',
                'returned_at',
                'delivery_failure_reason',
            ]);
        });
    }
};