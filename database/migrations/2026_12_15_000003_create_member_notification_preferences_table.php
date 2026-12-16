<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_model', 32)->default('member');
            $table->unsignedBigInteger('recipient_id');
            $table->string('category', 64)->nullable();
            $table->string('event_key', 100)->nullable();
            $table->boolean('push_enabled')->default(true);
            $table->boolean('email_enabled')->default(true);
            $table->boolean('in_app_enabled')->default(true);
            $table->timestamps();

            $table->index(['recipient_model', 'recipient_id'], 'member_notif_pref_recipient_idx');
            $table->unique(
                ['recipient_model', 'recipient_id', 'category', 'event_key'],
                'member_notif_pref_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notification_preferences');
    }
};
