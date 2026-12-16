<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'category')) {
                $table->string('category', 64)->nullable()->after('type')->index();
            }
            if (! Schema::hasColumn('notifications', 'priority')) {
                $table->string('priority', 24)->default('normal')->after('category')->index();
            }
            if (! Schema::hasColumn('notifications', 'event_key')) {
                $table->string('event_key', 100)->nullable()->after('priority')->index();
            }
            if (! Schema::hasColumn('notifications', 'project_id')) {
                $table->unsignedBigInteger('project_id')->nullable()->after('job_id')->index();
            }
            if (! Schema::hasColumn('notifications', 'task_id')) {
                $table->unsignedBigInteger('task_id')->nullable()->after('project_id')->index();
            }
            if (! Schema::hasColumn('notifications', 'sender_type')) {
                $table->string('sender_type')->nullable()->after('task_id');
            }
            if (! Schema::hasColumn('notifications', 'sender_id')) {
                $table->unsignedBigInteger('sender_id')->nullable()->after('sender_type');
            }
        });

        try {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['model', 'listing_id', 'category', 'status'], 'notifications_recipient_cat_status_idx');
            });
        } catch (\Throwable) {
            // Index may already exist
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        try {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_recipient_cat_status_idx');
            });
        } catch (\Throwable) {
            // Ignore if missing
        }

        Schema::table('notifications', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'category',
                'priority',
                'event_key',
                'project_id',
                'task_id',
                'sender_type',
                'sender_id',
            ], static fn (string $col): bool => Schema::hasColumn('notifications', $col)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
