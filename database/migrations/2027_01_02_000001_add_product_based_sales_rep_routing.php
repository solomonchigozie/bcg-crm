<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_assignment_settings', function (Blueprint $table) {
            $table->string('assignment_strategy')->default('general')->after('assignment_role_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('last_assigned_sales_rep_id')
                ->nullable()
                ->after('is_active')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::create('product_sales_reps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
            $table->index(['user_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_sales_reps');

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_assigned_sales_rep_id');
        });

        Schema::table('order_assignment_settings', function (Blueprint $table) {
            $table->dropColumn('assignment_strategy');
        });
    }
};
