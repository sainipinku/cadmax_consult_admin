<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Index definitions: [table, columns, index_name].
     *
     * @return array<int, array{0: string, 1: array<int, string>, 2: string}>
     */
    private function indexDefinitions(): array
    {
        return [
            ['construction_project_team_members', ['member_id', 'status', 'project_id'], 'cptm_member_status_proj_idx'],
            ['construction_member_role_assignments', ['member_id', 'status', 'project_id'], 'cmra_member_status_proj_idx'],
            ['construction_member_role_assignments', ['role_id', 'member_id', 'status'], 'cmra_role_member_status_idx'],
            ['construction_projects', ['company_id', 'current_stage', 'deleted_at'], 'cp_company_stage_del_idx'],
            ['construction_activity_logs', ['project_id', 'created_at'], 'cal_project_created_idx'],
            ['construction_activity_logs', ['company_id', 'created_at'], 'cal_company_created_idx'],
            ['construction_attendance_records', ['member_id', 'attendance_date'], 'car_member_att_date_idx'],
            ['construction_attendance_records', ['project_id', 'attendance_date', 'status'], 'car_proj_date_status_idx'],
            ['construction_survey_submissions', ['project_id', 'status', 'submitted_at'], 'css_proj_status_sub_idx'],
            ['construction_drafting_jobs', ['project_id', 'status', 'assigned_to_member_id'], 'cdj_proj_status_assn_idx'],
            ['construction_drawing_approvals', ['assigned_to_type', 'assigned_to_id', 'decision', 'project_id'], 'cda_assign_dec_proj_idx'],
            ['construction_execution_tasks', ['project_id', 'status', 'supervisor_member_id'], 'cet_proj_status_sup_idx'],
            ['construction_vehicle_assignments', ['driver_member_id', 'status', 'assigned_to'], 'cva_drv_status_to_idx'],
            ['construction_equipment_allocations', ['assigned_to_member_id', 'status', 'assigned_to'], 'cea_assn_status_to_idx'],
            ['employee_locations', ['member_id', 'captured_at'], 'el_member_captured_idx'],
            ['action_approval_requests', ['action', 'status', 'deleted_at'], 'aar_action_status_del_idx'],
            ['task_assignments', ['assigned_to', 'deleted_at', 'is_transferred', 'project_id'], 'ta_assn_del_trans_proj_idx'],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexDefinitions() as [$table, $columns, $indexName]) {
            $this->addIndexIfMissing($table, $columns, $indexName);
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexDefinitions()) as [$table, $_, $indexName]) {
            $this->dropIndexIfExists($table, $indexName);
        }
    }

    private function addIndexIfMissing(string $table, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column) {
            if (!Schema::hasColumn($table, $column)) {
                return;
            }
        }

        try {
            $existingNames = array_map(
                static fn (array $idx): string => (string) ($idx['name'] ?? ''),
                Schema::getIndexes($table)
            );
            if (in_array($indexName, $existingNames, true)) {
                return;
            }
        } catch (\Throwable) {
            // Continue safely if schema inspection is unavailable
        }

        Schema::table($table, static function (Blueprint $blueprint) use ($columns, $indexName): void {
            $blueprint->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        try {
            $existingNames = array_map(
                static fn (array $idx): string => (string) ($idx['name'] ?? ''),
                Schema::getIndexes($table)
            );
            if (!in_array($indexName, $existingNames, true)) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        Schema::table($table, static function (Blueprint $blueprint) use ($indexName): void {
            $blueprint->dropIndex($indexName);
        });
    }
};
