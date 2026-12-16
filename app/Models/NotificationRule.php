<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationRule extends Model
{
    public const DEFAULTS = [
        'geofence_radius_meters' => 250,
        'gps_max_accuracy_meters' => 150,
        'gps_signal_lost_minutes' => 15,
        'gps_no_movement_minutes' => 45,
        'gps_no_movement_radius_meters' => 30,
        'gps_unusual_speed_kmh' => 120,
        'assignment_acceptance_timeout_minutes' => 60,
        'task_not_started_grace_minutes' => 30,
        'task_overdue_escalation_minutes' => 120,
        'daily_report_cutoff_time' => '19:00',
        'attendance_cutoff_time' => '10:30',
        'approval_sla_hours' => 24,
        'approval_escalation_hours' => 48,
        'project_deadline_warning_days' => 3,
        'project_starting_soon_days' => 2,
        'project_inactivity_days' => 5,
        'vehicle_doc_expiry_warning_days' => 15,
        'trip_delay_grace_minutes' => 30,
        'duplicate_cooldown_minutes' => 30,
        'escalate_critical_to_admin' => true,
        'email_critical_escalations' => true,
        'email_admin_summaries' => false,
    ];

    protected $fillable = [
        'company_id',
        'project_id',
        'geofence_radius_meters',
        'gps_max_accuracy_meters',
        'gps_signal_lost_minutes',
        'gps_no_movement_minutes',
        'gps_no_movement_radius_meters',
        'gps_unusual_speed_kmh',
        'assignment_acceptance_timeout_minutes',
        'task_not_started_grace_minutes',
        'task_overdue_escalation_minutes',
        'daily_report_cutoff_time',
        'attendance_cutoff_time',
        'approval_sla_hours',
        'approval_escalation_hours',
        'project_deadline_warning_days',
        'project_starting_soon_days',
        'project_inactivity_days',
        'vehicle_doc_expiry_warning_days',
        'trip_delay_grace_minutes',
        'duplicate_cooldown_minutes',
        'escalate_critical_to_admin',
        'email_critical_escalations',
        'email_admin_summaries',
        'updated_by_type',
        'updated_by_id',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'project_id' => 'integer',
        'geofence_radius_meters' => 'integer',
        'gps_max_accuracy_meters' => 'integer',
        'gps_signal_lost_minutes' => 'integer',
        'gps_no_movement_minutes' => 'integer',
        'gps_no_movement_radius_meters' => 'integer',
        'gps_unusual_speed_kmh' => 'integer',
        'assignment_acceptance_timeout_minutes' => 'integer',
        'task_not_started_grace_minutes' => 'integer',
        'task_overdue_escalation_minutes' => 'integer',
        'approval_sla_hours' => 'integer',
        'approval_escalation_hours' => 'integer',
        'project_deadline_warning_days' => 'integer',
        'project_starting_soon_days' => 'integer',
        'project_inactivity_days' => 'integer',
        'vehicle_doc_expiry_warning_days' => 'integer',
        'trip_delay_grace_minutes' => 'integer',
        'duplicate_cooldown_minutes' => 'integer',
        'escalate_critical_to_admin' => 'boolean',
        'email_critical_escalations' => 'boolean',
        'email_admin_summaries' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
