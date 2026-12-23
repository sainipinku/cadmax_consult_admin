<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_events')) {
            Schema::create('notification_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_key', 100)->unique();
                $table->string('section_code', 4)->index();
                $table->string('section_name', 120);
                $table->string('category', 64)->index();
                $table->string('label', 150);
                $table->string('recipient_label', 255)->nullable();
                $table->string('trigger_description', 500)->nullable();
                $table->string('priority', 24)->default('normal');
                $table->unsignedTinyInteger('phase')->default(2);
                $table->string('phase1_priority', 24)->nullable();
                $table->boolean('policy_locked')->default(false);
                $table->boolean('default_push')->default(true);
                $table->boolean('default_in_app')->default(true);
                $table->boolean('default_email')->default(false);
                $table->string('target_type', 32)->default('project');
                $table->string('title_template', 255);
                $table->text('body_template');
                $table->boolean('is_project_configurable')->default(true);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('project_notification_settings')) {
            Schema::create('project_notification_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->unsignedBigInteger('notification_event_id')->nullable()->index();
                $table->string('event_key', 100);
                $table->boolean('is_enabled')->default(true);
                $table->string('updated_by_type')->nullable();
                $table->unsignedBigInteger('updated_by_id')->nullable();
                $table->timestamps();

                $table->unique(['project_id', 'event_key'], 'proj_notif_settings_project_event_unique');
                $table->index(['project_id', 'is_enabled'], 'proj_notif_settings_project_enabled_idx');

                $table->foreign('project_id')
                    ->references('id')
                    ->on('construction_projects')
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
        Schema::dropIfExists('project_notification_settings');
        Schema::dropIfExists('notification_events');
    }
};
