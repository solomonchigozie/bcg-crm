<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('review_status')->nullable()->after('notes')->index();
            $table->text('review_note')->nullable()->after('review_status');
            $table->foreignId('review_updated_by')
                ->nullable()
                ->after('review_note')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('review_updated_at')->nullable()->after('review_updated_by');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropForeign(['review_updated_by']);
            $table->dropIndex(['review_status']);
            $table->dropColumn(['review_status', 'review_note', 'review_updated_by', 'review_updated_at']);
        });
    }
};
