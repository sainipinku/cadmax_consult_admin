<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_dispatch_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('notification_id')->nullable()->index();
            $table->string('event_key', 100)->index();
            $table->string('category', 64)->index();
            $table->string('priority', 24)->default('normal');
            $table->string('recipient_model', 32);
            $table->unsignedBigInteger('recipient_id');
            $table->string('channel', 24)->index(); // in_app, fcm, email
            $table->string('status', 24)->default('queued')->index(); // queued, sent, failed, retrying, skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('dedupe_key', 191)->nullable()->index();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->unsignedBigInteger('task_id')->nullable()->index();
            $table->json('payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_model', 'recipient_id', 'status'], 'notif_dispatch_recipient_status_idx');
        });

        Schema::create('notification_cooldowns', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 191)->unique();
            $table->string('event_key', 100)->index();
            $table->string('recipient_model', 32);
            $table->unsignedBigInteger('recipient_id');
            $table->timestamp('last_triggered_at');
            $table->timestamp('cooldown_until')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->unsignedInteger('trigger_count')->default(1);
            $table->timestamps();

            $table->index(['recipient_model', 'recipient_id', 'event_key'], 'notif_cooldown_recipient_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_cooldowns');
        Schema::dropIfExists('notification_dispatch_logs');
    }
};
