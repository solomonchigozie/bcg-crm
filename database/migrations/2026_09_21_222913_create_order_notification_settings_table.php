<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_notification_settings', function (Blueprint $table) {
            $table->id();

            $table->boolean('enabled')
                ->default(true);

            $table->json('recipient_emails')
                ->nullable();

            $table->boolean('notify_assigned_user')
                ->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notification_settings');
    }
};