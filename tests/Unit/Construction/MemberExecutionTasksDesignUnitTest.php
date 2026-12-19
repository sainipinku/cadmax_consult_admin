<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class MemberExecutionTasksDesignUnitTest extends TestCase
{
    public function test_member_project_show_uses_execution_tasks_panel_matching_superadmin_design(): void
    {
        $memberShow = file_get_contents(resource_path('js/Pages/Member/Construction/Projects/Show.jsx'));
        $panel = file_get_contents(resource_path('js/Pages/Construction/Components/ExecutionTasksPanel.jsx'));

        $this->assertIsString($memberShow);
        $this->assertIsString($panel);

        $this->assertStringContainsString('ExecutionTasksPanel', $memberShow);
        $this->assertStringContainsString('resolvePermissionState', $memberShow);
        $this->assertStringContainsString('mergeProjectExecutionTasks', $memberShow);
        $this->assertStringContainsString('workflowSummary?.task_counts?.total', $memberShow);

        // Matches SuperAdmin Execution Tasks visual design & interactive actions
        foreach ([
            'et-stage',
            'et-header-card',
            'et-title-word',
            'et-task-card',
            'et-task-title',
            'et-task-progress-fill',
            'et-load-more-btn',
            'const TASKS_PER_PAGE = 10;',
            'grid-cols-1 gap-3 md:grid-cols-2',
            'Filter Tasks By Assigned Role',
            'Planned Schedule',
            'Checklists',
            'Progress',
            'View Details',
            'Mark Complete',
            'Update Status',
            'Add Checklist',
            'Update Task Progress & Status',
            'member.construction.projects.tasks.status',
            'member.construction.projects.tasks.update',
            'member.construction.projects.tasks.destroy',
            'member.construction.projects.tasks.transfer',
            'member.construction.projects.checklists.store',
            'member.construction.projects.checklists.toggle',
            'member.construction.projects.checklists.destroy',
            'mergeProjectExecutionTasks',
            'member.construction.documents.view',
            'member.construction.documents.download',
        ] as $expected) {
            $this->assertStringContainsString($expected, $panel, "ExecutionTasksPanel must include [{$expected}]");
        }
    }

    public function test_member_construction_controller_loads_tasks_checklists_visits_and_summary(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Member/ConstructionController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $this->assertIsString($controller);
        $this->assertIsString($routes);

        foreach ([
            'checklists.completedBy',
            'surveyVisits.checkedInBy',
            'scopeUnifiedTasksForRole',
            'checklistItems.completedBy',
            'draftingJobs',
            'drawingApprovals',
            'TaskMirrorSyncService',
            'workflowSummary',
            "'roles'",
            'updateProjectTaskStatus',
            'updateProjectTask',
            'destroyProjectTask',
            'transferProjectTask',
            'storeChecklistItem',
            'toggleChecklistItem',
            'destroyChecklistItem',
            'TaskComment::buildForTransition',
        ] as $expected) {
            $this->assertStringContainsString($expected, $controller);
        }

        foreach ([
            'projects.tasks.status',
            'projects.tasks.update',
            'projects.tasks.destroy',
            'projects.tasks.transfer',
            'projects.checklists.store',
            'projects.checklists.update',
            'projects.checklists.toggle',
            'projects.checklists.destroy',
            'projects.scope-of-work.update',
        ] as $expectedRoute) {
            $this->assertStringContainsString($expectedRoute, $routes);
        }
    }

    public function test_member_and_superadmin_project_details_pages_match_with_team_assignment_billing_and_self_activity_gating(): void
    {
        $memberShow = file_get_contents(resource_path('js/Pages/Member/Construction/Projects/Show.jsx'));
        $superShow = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Projects/Show.jsx'));
        $scopeSection = file_get_contents(resource_path('js/Pages/Construction/Components/ScopeAndSurveyQueueSection.jsx'));
        $checklistManager = file_get_contents(resource_path('js/Pages/Construction/Components/DynamicChecklistManager.jsx'));
        $memberController = file_get_contents(app_path('Http/Controllers/Member/ConstructionController.php'));
        $superController = file_get_contents(app_path('Http/Controllers/SuperAdmin/Construction/ProjectController.php'));
        $adminController = file_get_contents(app_path('Http/Controllers/Admin/Construction/ProjectController.php'));

        $this->assertIsString($memberShow);
        $this->assertIsString($superShow);
        $this->assertIsString($scopeSection);
        $this->assertIsString($checklistManager);

        foreach ([
            '<WorkflowTracker',
            '<StatCard compact',
            '<ScopeAndSurveyQueueSection',
            '<AssignedTeamCard',
            '<ExecutionTasksPanel',
            '<DynamicChecklistManager',
            'namespace="member"',
            'Daily Progress & Attendance',
            'Procurement Snapshot',
            '<ProjectActivityLog activityLog={activityLog}',
        ] as $expectedSection) {
            $this->assertStringContainsString($expectedSection, $memberShow, "Member Show.jsx must include [{$expectedSection}]");
        }

        // Non-admin member project show must never render Team Assignment or Billing & Handover,
        // and must gate Dynamic Checklist Manager strictly by admin/checklist permission
        $this->assertStringNotContainsString('Team Assignment', $memberShow);
        $this->assertStringNotContainsString('Billing & Handover', $memberShow);
        $this->assertStringNotContainsString('indigo-', $memberShow);
        $this->assertStringContainsString('{showDynamicChecklistManager && (', $memberShow);
        $this->assertStringContainsString('{showDynamicChecklistManager && (', $superShow);
        $adminShow = file_get_contents(resource_path('js/Pages/Admin/Construction/Projects/Show.jsx'));
        $this->assertIsString($adminShow);
        $this->assertStringContainsString('{showDynamicChecklistManager && (', $adminShow);

        // SuperAdmin Show.jsx also gates Team Assignment and Billing & Handover for non-admin / restricted actors
        $this->assertStringContainsString('showBillingAndHandover', $superShow);
        $this->assertStringContainsString('(canAddTeamMember && !isEmployeeView && !isRestrictedRole)', $superShow);

        // Shared Scope of Work + Survey Plans + Survey Submission Queue component parity
        foreach ([
            'Scope of Work',
            'Defined Project Scope',
            'Linked Survey Plans',
            'SurveyPlanCard',
            'SurveyVisitCard',
            'View More Details',
            'SurveySubmissionQueueCard',
            'ExpandableLocationMapCard',
            'FieldNotesDisplay',
        ] as $expectedScope) {
            $this->assertStringContainsString($expectedScope, $scopeSection, "ScopeAndSurveyQueueSection must include [{$expectedScope}]");
        }

        // DynamicChecklistManager supports member routes
        $this->assertStringContainsString('member.construction.projects', $checklistManager);

        // Controllers load survey data and restrict activityLog to self for non-admin / member actors
        foreach ([
            'surveyPlans',
            'surveySubmissions',
            'SurveySubmission::preloadProjectSubmissionChecklists',
            'materialStocks',
            'materialIssues',
            'purchaseRequests',
            'purchaseOrders',
            'materialReceipts',
            'updateChecklistItem',
            'updateScopeOfWork',
            "where('actor_id', \$actor->getKey())",
        ] as $expectedCtrl) {
            $this->assertStringContainsString($expectedCtrl, $memberController);
        }

        $this->assertStringContainsString('$isRestrictedMemberActor', $superController);
        $this->assertStringContainsString('$isRestrictedMemberActor', $adminController);
        $this->assertStringContainsString("where('actor_id', \$actor->getKey())", $superController);
        $this->assertStringContainsString("where('actor_id', \$actor->getKey())", $adminController);
    }

    public function test_draft_person_cad_submission_clarification_and_approval_flow_is_wired(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        $memberController = file_get_contents(app_path('Http/Controllers/Member/ConstructionController.php'));
        $memberShow = file_get_contents(resource_path('js/Pages/Member/Construction/Projects/Show.jsx'));
        $panel = file_get_contents(resource_path('js/Pages/Construction/Components/ExecutionTasksPanel.jsx'));

        $this->assertIsString($routes);
        $this->assertIsString($memberController);
        $this->assertIsString($memberShow);
        $this->assertIsString($panel);

        foreach ([
            "->name('projects.tasks-v2.submit-draft')",
            "->name('projects.tasks-v2.review-survey')",
            "->name('projects.drafting-jobs.review')",
            "->name('projects.drawing-approvals.assign-admin')",
        ] as $routeNeedle) {
            $this->assertStringContainsString($routeNeedle, $routes, "Member route [{$routeNeedle}] must be registered.");
        }

        foreach ([
            'public function submitProjectDraftDrawing(',
            'public function reviewProjectSurvey(',
            'public function reviewProjectDraftingJob(',
            'private function ensureDraftingJobForTask(',
            "'companyApprovalAdmins' => \$companyApprovalAdmins",
            "'canAssignApprovalAdmin' => \$canAssignApprovalAdmin",
            "\$decision === 'revision_requested'",
            "'assignment_role' => \$assignmentRole",
            "pluck('survey_visit_id')",
        ] as $ctrlNeedle) {
            $this->assertStringContainsString($ctrlNeedle, $memberController, "Member controller missing [{$ctrlNeedle}].");
        }

        $this->assertStringNotContainsString(
            "SurveySubmission::whereIn('id', \$linkedSubIds)\n                    ->whereNotNull('execution_task_id')",
            $memberController
        );

        $this->assertStringContainsString('companyApprovalAdmins={companyApprovalAdmins}', $memberShow);
        $this->assertStringContainsString('canAssignApprovalAdmin={canAssignApprovalAdmin}', $memberShow);

        foreach ([
            'isCurrentUserDraftPerson',
            'shouldShowDraftUploadForm',
            'Submit CAD Drawing',
            'Submit CAD Drawing Files (DWG / PDF / Image)',
            'drawing_title',
            'drawing_no',
            'drawing_type',
            'khasra_number',
            'site_area',
            'dwg_file',
            'pdf_file',
            'Request Clarification from Surveyor',
            'member.construction.projects.tasks-v2.submit-draft',
            'member.construction.projects.tasks-v2.review-survey',
            'member.construction.projects.drafting-jobs.review',
            'member.construction.projects.drawing-approvals.assign-admin',
            '<AssignApprovalAdminButton',
            '<CadReviewModal',
        ] as $uiNeedle) {
            $this->assertStringContainsString($uiNeedle, $panel, "ExecutionTasksPanel missing [{$uiNeedle}].");
        }
    }
}
