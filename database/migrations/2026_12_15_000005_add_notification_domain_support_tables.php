<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('construction_projects') && ! Schema::hasColumn('construction_projects', 'geofence_radius_meters')) {
            Schema::table('construction_projects', function (Blueprint $table) {
                $table->unsignedInteger('geofence_radius_meters')->nullable()->after('longitude');
            });
        }

        if (! Schema::hasTable('vehicle_issues')) {
            Schema::create('vehicle_issues', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->unsignedBigInteger('project_id')->nullable()->index();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->unsignedBigInteger('reported_by_member_id')->index();
                $table->string('issue_type', 64)->default('mechanical');
                $table->string('severity', 24)->default('high');
                $table->string('title', 191)->nullable();
                $table->text('description');
                $table->string('status', 32)->default('open')->index();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('notification_app_versions')) {
            Schema::create('notification_app_versions', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 24)->default('all')->index();
                $table->string('version_code', 32);
                $table->string('version_name', 64);
                $table->boolean('is_mandatory')->default(false);
                $table->text('release_notes')->nullable();
                $table->timestamp('broadcasted_at')->nullable();
                $table->string('created_by_type')->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_app_versions');
        Schema::dropIfExists('vehicle_issues');

        if (Schema::hasTable('construction_projects') && Schema::hasColumn('construction_projects', 'geofence_radius_meters')) {
            Schema::table('construction_projects', function (Blueprint $table) {
                $table->dropColumn('geofence_radius_meters');
            });
        }
    }
};
