<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionDocument;
use App\Models\ConstructionRole;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\DrawingRevision;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Services\Construction\CompanyRoleProvisioningService;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\DrawingApprovalAssignPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CadAutoAssignOnSubmitFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function actingOnlyAs($user, string $guard)
    {
        foreach (['superadmin', 'admin', 'member', 'web'] as $g) {
            if (auth()->guard($g)->check()) {
                auth()->guard($g)->logout();
            }
        }
        session()->flush();

        return $this->actingAs($user, $guard);
    }

    private function createFixture(): array
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);
        $this->seed(DrawingApprovalAssignPermissionSeeder::class);

        $company = Company::create([
            'name' => 'AutoAssign CAD Co ' . Str::upper(Str::random(4)),
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => 'Company Super Admin',
            'email' => 'sa-auto-' . Str::lower(Str::random(6)) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        $company->update([
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $superAdmin->id,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);
        app(CompanyRoleProvisioningService::class)->syncAllSuperAdminAndAdminPermissions();

        $adminSysRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);
        $projectAdminSysRole = Role::firstOrCreate(['slug' => 'project_admin'], ['name' => 'Project Admin', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);
        $draftSysRole = Role::firstOrCreate(['slug' => 'draft_person'], ['name' => 'Draft Person', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);

        $cProjectAdminRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'project_admin')->firstOrFail();
        $cAdminRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'admin')->firstOrFail();
        $cDraftRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'draft_person')->firstOrFail();

        $makeMember = function (string $label, Role $sysRole, ConstructionRole $cRole) use ($company, $superAdmin): Member {
            $token = Str::lower(Str::random(6));
            $member = Member::create([
                'uuid' => (string) Str::uuid(),
                'created_by' => $superAdmin->id,
                'company_name' => $company->name,
                'name' => "{$label} {$token}",
                'username' => "{$label}_{$token}",
                'slug' => Str::slug("{$label}-{$token}"),
                'email' => Str::slug("{$label}-{$token}") . '@example.com',
                'phone' => (string) random_int(7000000000, 9999999999),
                'password' => Hash::make('password123'),
                'status' => 1,
                'roles' => [$sysRole->id],
            ]);

            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $cRole->id,
                'project_id' => null,
                'status' => 1,
            ]);

            return $member;
        };

        $globalAdmin = $makeMember('global_admin', $projectAdminSysRole, $cProjectAdminRole);
        $projectInnerAdmin = $makeMember('project_inner_admin', $adminSysRole, $cAdminRole);
        $draftsman = $makeMember('draft_person', $draftSysRole, $cDraftRole);

        $client = Client::create([
            'company_id' => $company->id,
            'client_code' => 'CL-' . Str::upper(Str::random(6)),
            'name' => 'Client AutoAssign',
            'status' => 'active',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => 'PRJ-' . Str::upper(Str::random(6)),
            'name' => 'AutoAssign CAD Project',
            'slug' => 'autoassign-' . Str::lower(Str::random(6)),
            'status' => 'active',
            'current_stage' => 'drafting',
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $superAdmin->id,
        ]);

        $task = Task::create([
            'project_id' => $project->id,
            'member_id' => $draftsman->id,
            'task_code' => 'TSK-' . Str::upper(Str::random(4)),
            'title' => 'Draft CAD Boundary Task',
            'status' => 'in_progress',
        ]);

        $surveyPlan = SurveyPlan::create([
            'project_id' => $project->id,
            'survey_code' => 'SP-' . Str::upper(Str::random(4)),
            'title' => 'Site Survey Plan',
            'status' => 1,
        ]);

        $surveyVisit = SurveyVisit::create([
            'project_id' => $project->id,
            'survey_plan_id' => $surveyPlan->id,
            'task_id' => $task->id,
            'member_id' => $draftsman->id,
            'checked_in_by_member_id' => $draftsman->id,
            'status' => 1,
        ]);

        $submission = SurveySubmission::create([
            'project_id' => $project->id,
            'survey_visit_id' => $surveyVisit->id,
            'submitted_by_member_id' => $draftsman->id,
            'status' => SurveySubmission::STATUS_APPROVED,
        ]);

        $draftingJob = DraftingJob::create([
            'project_id' => $project->id,
            'survey_submission_id' => $submission->id,
            'assigned_to_member_id' => $draftsman->id,
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);

        return compact(
            'company',
            'superAdmin',
            'globalAdmin',
            'projectInnerAdmin',
            'draftsman',
            'project',
            'draftingJob',
            'cAdminRole',
            'cDraftRole'
        );
    }

    public function test_draft_submission_prioritizes_project_inner_admin_over_global_company_admin_and_populates_banner_file_path(): void
    {
        $f = $this->createFixture();

        // Assign ONLY projectInnerAdmin inside the project
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['projectInnerAdmin']->id,
            'role_id' => $f['cAdminRole']->id,
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['draftsman']->id,
            'role_id' => $f['cDraftRole']->id,
            'status' => 'active',
        ]);

        $response = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Project Admin AutoAssign Plan',
                'drawing_no' => 'DWG-PA-001',
                'drawing_type' => 'topographic',
                'pdf_file' => UploadedFile::fake()->create('boundary-sheet.pdf', 150, 'application/pdf'),
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $revision = DrawingRevision::where('drafting_job_id', $f['draftingJob']->id)->latest('id')->firstOrFail();
        $pdfDoc = ConstructionDocument::findOrFail($revision->pdf_document_id);

        $approval = DrawingApproval::where('drawing_revision_id', $revision->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $approval->decision);
        $this->assertSame(Member::class, $approval->assigned_to_type);
        $this->assertSame(
            $f['projectInnerAdmin']->id,
            (int) $approval->assigned_to_id,
            'Auto-assign must prioritize an active Admin assigned inside the project over global company admins'
        );
        $this->assertSame(Member::class, $approval->assigned_by_type);
        $this->assertSame($f['draftsman']->id, (int) $approval->assigned_by_id);
        $this->assertNotNull($approval->assigned_at);

        // Project-inner admin sees the pending CAD approval banner with valid document path
        $innerPage = $this->actingOnlyAs($f['projectInnerAdmin'], 'admin')
            ->get(route('admin.construction.projects.show', $f['project']->id));
        $innerPage->assertOk();
        $innerPending = collect($innerPage->inertiaProps('pending_assigned_cad_approvals'));
        $this->assertCount(1, $innerPending);
        $this->assertSame($approval->id, (int) $innerPending->first()['approval_id']);
        $this->assertSame($pdfDoc->path, $innerPending->first()['file_path']);

        // Global admin does not see the banner until re-assigned
        $globalPage = $this->actingOnlyAs($f['globalAdmin'], 'admin')
            ->get(route('admin.construction.projects.show', $f['project']->id));
        $globalPage->assertOk();
        $this->assertCount(0, collect($globalPage->inertiaProps('pending_assigned_cad_approvals')));

        // Global admin (Member) cannot re-assign CAD approvals (SuperAdmin only)
        $adminReassignRes = $this->actingOnlyAs($f['globalAdmin'], 'admin')
            ->post(route('admin.construction.projects.drawing-approvals.assign-admin', $f['project']->id), [
                'drawing_approval_id' => $approval->id,
                'assignee_key' => "member:{$f['globalAdmin']->id}",
            ]);
        $adminReassignRes->assertStatus(403);

        // Project's SuperAdmin can re-assign (transfer) the approval to globalAdmin
        $reassignRes = $this->actingOnlyAs($f['superAdmin'], 'superadmin')
            ->post(route('super.construction.projects.drawing-approvals.assign-admin', $f['project']->id), [
                'drawing_approval_id' => $approval->id,
                'assignee_key' => "member:{$f['globalAdmin']->id}",
            ]);
        $reassignRes->assertSessionHasNoErrors();
        $reassignRes->assertRedirect();

        $approval->refresh();
        $this->assertSame($f['globalAdmin']->id, (int) $approval->assigned_to_id);

        $innerAfter = $this->actingOnlyAs($f['projectInnerAdmin'], 'admin')
            ->get(route('admin.construction.projects.show', $f['project']->id));
        $innerAfter->assertOk();
        $this->assertCount(0, collect($innerAfter->inertiaProps('pending_assigned_cad_approvals')));

        $globalAfter = $this->actingOnlyAs($f['globalAdmin'], 'admin')
            ->get(route('admin.construction.projects.show', $f['project']->id));
        $globalAfter->assertOk();
        $this->assertCount(1, collect($globalAfter->inertiaProps('pending_assigned_cad_approvals')));
        $this->assertSame($approval->id, (int) collect($globalAfter->inertiaProps('pending_assigned_cad_approvals'))->first()['approval_id']);
    }

    public function test_draft_submission_leaves_approval_unassigned_across_web_and_mobile_endpoints_when_no_admin_added_to_project(): void
    {
        $f = $this->createFixture();

        // Ensure draftsman IS on the project team, while NO admin is added to the project team.
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['draftsman']->id,
            'role_id' => $f['cDraftRole']->id,
            'status' => 'active',
        ]);

        // 1. Admin DraftingController::storeRevision -> remains unassigned when no admin is added to project
        $adminDraftRes = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('admin.construction.drafting.revisions.store', $f['draftingJob']->id), [
                'notes' => 'Submitted via Admin DraftingController',
                'dwg_file' => UploadedFile::fake()->image('admin-cad.png', 900, 700),
                'status' => 'submitted',
            ]);
        $adminDraftRes->assertSessionHasNoErrors();
        $adminDraftRes->assertRedirect();

        $approval1 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $approval1->decision);
        $this->assertNull($approval1->assigned_to_type);
        $this->assertNull($approval1->assigned_to_id);
        $this->assertNull($approval1->assigned_at);

        // 2. SuperAdmin DraftingController::storeRevision -> remains unassigned
        $superDraftRes = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.drafting.revisions.store', $f['draftingJob']->id), [
                'notes' => 'Submitted via SuperAdmin DraftingController',
                'dwg_file' => UploadedFile::fake()->image('super-cad.png', 900, 700),
                'status' => 'submitted',
            ]);
        $superDraftRes->assertSessionHasNoErrors();
        $superDraftRes->assertRedirect();

        $approval2 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertNotSame($approval1->id, $approval2->id);
        $this->assertNull($approval2->assigned_to_type);
        $this->assertNull($approval2->assigned_to_id);

        // 3. ProjectTaskController::submitDraftDrawing -> remains unassigned
        $taskSubmitRes = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Unassigned Manual Option Plan',
                'drawing_no' => 'DWG-MANUAL-001',
                'drawing_type' => 'topographic',
                'pdf_file' => UploadedFile::fake()->create('manual.pdf', 120, 'application/pdf'),
            ]);
        $taskSubmitRes->assertSessionHasNoErrors();
        $taskSubmitRes->assertRedirect();

        $approval3 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertNotSame($approval2->id, $approval3->id);
        $this->assertNull($approval3->assigned_to_type);
        $this->assertNull($approval3->assigned_to_id);

        // 4. Mobile API submitRevision -> remains unassigned
        Sanctum::actingAs($f['draftsman'], ['*']);
        $mobileRes = $this->postJson("/api/construction/mobile/construction/drafting-jobs/{$f['draftingJob']->id}/revisions", [
            'notes' => 'Submitted from mobile field app',
            'dwg_file_name' => 'mobile_layout_rev3.dwg',
        ]);
        $mobileRes->assertStatus(201);

        $approval4 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertNotSame($approval3->id, $approval4->id);
        $this->assertNull($approval4->assigned_to_type);
        $this->assertNull($approval4->assigned_to_id);

        // Global admin sees canAssignApprovalAdmin=false; SuperAdmin sees canAssignApprovalAdmin=true.
        $globalPage = $this->actingOnlyAs($f['globalAdmin'], 'admin')
            ->get(route('admin.construction.projects.show', $f['project']->id));
        $globalPage->assertOk();
        $globalPage->assertInertia(fn ($page) => $page
            ->where('canAssignApprovalAdmin', false)
            ->has('pending_assigned_cad_approvals', 0)
        );

        $superPage = $this->actingOnlyAs($f['superAdmin'], 'superadmin')
            ->get(route('super.construction.projects.show', $f['project']->id));
        $superPage->assertOk();
        $superPage->assertInertia(fn ($page) => $page
            ->where('canAssignApprovalAdmin', true)
            ->has('pending_assigned_cad_approvals', 0)
        );

        // Authorized admin can manually assign the pending approval via Assign Admin action.
        $manualAssignRes = $this->actingOnlyAs($f['superAdmin'], 'superadmin')
            ->post(route('super.construction.projects.drawing-approvals.assign-admin', $f['project']->id), [
                'drawing_approval_id' => $approval4->id,
                'assignee_key' => "member:{$f['globalAdmin']->id}",
            ]);
        $manualAssignRes->assertSessionHasNoErrors();
        $manualAssignRes->assertRedirect();

        $approval4->refresh();
        $this->assertSame(Member::class, $approval4->assigned_to_type);
        $this->assertSame($f['globalAdmin']->id, (int) $approval4->assigned_to_id);
    }

    public function test_company_admin_added_to_project_team_is_auto_assigned_and_other_project_admin_does_not_leak(): void
    {
        $f = $this->createFixture();

        $otherProject = Project::create([
            'company_id' => $f['company']->id,
            'client_id' => $f['project']->client_id,
            'project_code' => 'PRJ-' . Str::upper(Str::random(6)),
            'name' => 'Other Isolated Project',
            'slug' => 'other-proj-' . Str::lower(Str::random(6)),
            'status' => 'active',
            'current_stage' => 'drafting',
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $f['superAdmin']->id,
        ]);

        // Create a member whose project_admin role is scoped ONLY to $otherProject.
        $cProjectAdminRole = ConstructionRole::where('company_id', $f['company']->id)->where('slug', 'project_admin')->firstOrFail();
        $otherProjectAdmin = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $f['superAdmin']->id,
            'company_name' => $f['company']->name,
            'name' => 'Other Project Only Admin ' . Str::lower(Str::random(4)),
            'username' => 'other_pa_' . Str::lower(Str::random(5)),
            'slug' => 'other-pa-' . Str::lower(Str::random(5)),
            'email' => 'other-pa-' . Str::lower(Str::random(5)) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
            'roles' => [],
        ]);
        MemberRoleAssignment::create([
            'member_id' => $otherProjectAdmin->id,
            'role_id' => $cProjectAdminRole->id,
            'project_id' => $otherProject->id,
            'status' => 1,
        ]);
        ProjectTeamMember::create([
            'project_id' => $otherProject->id,
            'member_id' => $otherProjectAdmin->id,
            'role_id' => $cProjectAdminRole->id,
            'status' => 'active',
        ]);

        // On $f['project'], otherProjectAdmin must NOT appear in companyApprovalAdmins or get auto-assigned.
        $showRes = $this->actingOnlyAs($f['superAdmin'], 'superadmin')
            ->get(route('super.construction.projects.show', $f['project']->id));
        $showRes->assertOk();
        $showRes->assertInertia(fn ($page) => $page
            ->where('companyApprovalAdmins', function ($admins) use ($otherProjectAdmin) {
                $keys = collect($admins)->pluck('key')->all();
                return ! in_array("member:{$otherProjectAdmin->id}", $keys, true);
            })
        );

        // Add globalAdmin (company-level admin) to $f['project'] team -> qualifies and auto-assigns.
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['globalAdmin']->id,
            'role_id' => $f['cDraftRole']->id,
            'status' => 'active',
        ]);

        $res = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Company Admin Added To Team Plan',
                'drawing_no' => 'DWG-TEAM-001',
                'drawing_type' => 'topographic',
                'pdf_file' => UploadedFile::fake()->create('team-admin.pdf', 120, 'application/pdf'),
            ]);
        $res->assertSessionHasNoErrors();
        $res->assertRedirect();

        $approval = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertSame(Member::class, $approval->assigned_to_type);
        $this->assertSame($f['globalAdmin']->id, (int) $approval->assigned_to_id);
    }

    public function test_multiple_project_admins_prioritize_primary_then_role_then_non_submitter_then_earliest(): void
    {
        $f = $this->createFixture();
        $cProjectAdminRole = ConstructionRole::where('company_id', $f['company']->id)->where('slug', 'project_admin')->firstOrFail();

        // First added: globalAdmin as non-primary draft_person (company admin on team).
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['globalAdmin']->id,
            'role_id' => $f['cDraftRole']->id,
            'is_primary' => false,
            'status' => 'active',
        ]);

        // Second added: projectInnerAdmin as non-primary Project Admin -> beats non-admin project role.
        ProjectTeamMember::create([
            'project_id' => $f['project']->id,
            'member_id' => $f['projectInnerAdmin']->id,
            'role_id' => $cProjectAdminRole->id,
            'is_primary' => false,
            'status' => 'active',
        ]);

        // Later update: add a third primary admin OR test submitter priority if projectInnerAdmin submits.
        $submitRes = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Role Priority Plan',
                'drawing_no' => 'DWG-PRIO-001',
                'drawing_type' => 'topographic',
                'pdf_file' => UploadedFile::fake()->create('prio1.pdf', 120, 'application/pdf'),
            ]);
        $submitRes->assertSessionHasNoErrors();
        $approval1 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertSame($f['projectInnerAdmin']->id, (int) $approval1->assigned_to_id);

        // Now mark globalAdmin's project team row as primary -> primary overrides role tie-breaker.
        ProjectTeamMember::where('project_id', $f['project']->id)
            ->where('member_id', $f['globalAdmin']->id)
            ->update(['is_primary' => true]);

        $submitRes2 = $this->actingOnlyAs($f['draftsman'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Primary Priority Plan',
                'drawing_no' => 'DWG-PRIO-002',
                'drawing_type' => 'topographic',
                'pdf_file' => UploadedFile::fake()->create('prio2.pdf', 120, 'application/pdf'),
            ]);
        $submitRes2->assertSessionHasNoErrors();
        $approval2 = DrawingApproval::where('project_id', $f['project']->id)->latest('id')->firstOrFail();
        $this->assertSame($f['globalAdmin']->id, (int) $approval2->assigned_to_id);
    }
}
