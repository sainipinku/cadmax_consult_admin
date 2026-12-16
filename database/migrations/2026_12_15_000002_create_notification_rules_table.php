<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('project_id')->nullable()->index();

            // GPS & Geofence thresholds (nullable on project overrides to inherit from company/defaults)
            $table->unsignedInteger('geofence_radius_meters')->nullable()->default(250);
            $table->unsignedInteger('gps_max_accuracy_meters')->nullable()->default(150);
            $table->unsignedInteger('gps_signal_lost_minutes')->nullable()->default(15);
            $table->unsignedInteger('gps_no_movement_minutes')->nullable()->default(45);
            $table->unsignedInteger('gps_no_movement_radius_meters')->nullable()->default(30);
            $table->unsignedInteger('gps_unusual_speed_kmh')->nullable()->default(120);

            // Assignment, task & report cutoffs
            $table->unsignedInteger('assignment_acceptance_timeout_minutes')->nullable()->default(60);
            $table->unsignedInteger('task_not_started_grace_minutes')->nullable()->default(30);
            $table->unsignedInteger('task_overdue_escalation_minutes')->nullable()->default(120);
            $table->string('daily_report_cutoff_time', 8)->nullable()->default('19:00');
            $table->string('attendance_cutoff_time', 8)->nullable()->default('10:30');
            $table->unsignedInteger('approval_sla_hours')->nullable()->default(24);
            $table->unsignedInteger('approval_escalation_hours')->nullable()->default(48);

            // Project, vehicle & deduplication rules
            $table->unsignedInteger('project_deadline_warning_days')->nullable()->default(3);
            $table->unsignedInteger('project_starting_soon_days')->nullable()->default(2);
            $table->unsignedInteger('project_inactivity_days')->nullable()->default(5);
            $table->unsignedInteger('vehicle_doc_expiry_warning_days')->nullable()->default(15);
            $table->unsignedInteger('trip_delay_grace_minutes')->nullable()->default(30);
            $table->unsignedInteger('duplicate_cooldown_minutes')->nullable()->default(30);

            // Escalation & email policy flags
            $table->boolean('escalate_critical_to_admin')->nullable()->default(true);
            $table->boolean('email_critical_escalations')->nullable()->default(true);
            $table->boolean('email_admin_summaries')->nullable()->default(false);

            $table->string('updated_by_type')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'project_id'], 'notification_rules_company_project_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_rules');
    }
};
