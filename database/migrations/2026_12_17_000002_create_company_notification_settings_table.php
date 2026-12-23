<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_notification_settings')) {
            Schema::create('company_notification_settings', function (Blueprint $table) {
                $table->id();
                $table->string('scope_key', 64)->index();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->unsignedBigInteger('notification_event_id')->nullable()->index();
                $table->string('event_key', 100);
                $table->boolean('is_enabled')->default(true);
                $table->string('updated_by_type')->nullable();
                $table->unsignedBigInteger('updated_by_id')->nullable();
                $table->timestamps();

                $table->unique(['scope_key', 'event_key'], 'comp_notif_settings_scope_event_unique');
                $table->index(['company_id', 'is_enabled'], 'comp_notif_settings_comp_enabled_idx');

                $table->foreign('company_id')
                    ->references('id')
                    ->on('construction_companies')
                    ->onDelete('cascade');

                $table->foreign('notification_event_id')
                    ->references('id')
                    ->on('notification_events')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_notification_settings');
    }
};
