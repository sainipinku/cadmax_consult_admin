<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionDocument;
use App\Models\ConstructionRole;
use App\Models\DraftingJob;
use App\Models\DrawingRevision;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Services\Construction\CompanyRoleProvisioningService;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CadDrawingOptionalAndImageUploadFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private function createProjectFixture(string $suffix): array
    {
        $this->seed(FoundationSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);

        $company = Company::create([
            'name' => "CAD Test Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => "SA {$suffix}",
            'email' => "sa_{$suffix}@cadmax.test",
            'username' => "sa_{$suffix}",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('password'),
            'status' => 1,
            'company_id' => $company->id,
        ]);

        $client = Client::create([
            'company_id' => $company->id,
            'name' => "Client {$suffix}",
            'client_code' => "CLI-{$suffix}",
            'status' => 'active',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'name' => "Project {$suffix}",
            'slug' => "project-{$suffix}",
            'project_code' => "PRJ-{$suffix}",
            'status' => 'active',
            'current_stage' => 'drafting',
        ]);

        $projectAdminLegacy = Role::firstOrCreate(
            ['slug' => 'project_admin'],
            ['name' => 'Project Admin', 'is_default' => 1, 'status' => 1, 'created_by' => 1]
        );
        $provisioned = app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);
        $projectAdminRole = $provisioned['project_admin']
            ?? ConstructionRole::where('company_id', $company->id)->where('slug', 'project_admin')->firstOrFail();

        $adminMember = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "Admin {$suffix}",
            'username' => "admin_{$suffix}",
            'slug' => "admin-{$suffix}",
            'email' => "admin_{$suffix}@cadmax.test",
            'phone' => '9' . random_int(100000000, 999999999),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [$projectAdminLegacy->id],
            'designation' => ['Admin'],
            'password' => Hash::make('password'),
        ]);
        MemberRoleAssignment::create([
            'member_id' => $adminMember->id,
            'project_id' => null,
            'role_id' => $projectAdminRole->id,
            'status' => 1,
        ]);

        $task = Task::create([
            'project_id' => $project->id,
            'member_id' => $adminMember->id,
            'task_code' => "TSK-{$suffix}",
            'title' => "Survey Task {$suffix}",
            'status' => 'in_progress',
        ]);
        $surveyPlan = SurveyPlan::create([
            'project_id' => $project->id,
            'survey_code' => "SP-{$suffix}",
            'title' => "Survey Plan {$suffix}",
            'status' => 1,
        ]);
        $surveyVisit = SurveyVisit::create([
            'project_id' => $project->id,
            'survey_plan_id' => $surveyPlan->id,
            'task_id' => $task->id,
            'member_id' => $adminMember->id,
            'checked_in_by_member_id' => $adminMember->id,
            'status' => 1,
        ]);
        $surveySubmission = SurveySubmission::create([
            'project_id' => $project->id,
            'survey_visit_id' => $surveyVisit->id,
            'submitted_by_member_id' => $adminMember->id,
            'status' => SurveySubmission::STATUS_APPROVED,
        ]);

        $draftingJob = DraftingJob::create([
            'project_id' => $project->id,
            'survey_submission_id' => $surveySubmission->id,
            'assigned_to_member_id' => $adminMember->id,
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);

        return compact('company', 'superAdmin', 'adminMember', 'project', 'draftingJob');
    }

    public function test_submit_draft_drawing_via_tasks_v2_succeeds_with_only_pdf_file_making_dwg_optional(): void
    {
        Storage::fake('public');
        $suffix = Str::lower(Str::random(6));
        $f = $this->createProjectFixture($suffix);

        $response = $this->actingAs($f['superAdmin'], 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'PDF Only Drawing',
                'drawing_no' => "DWG-{$suffix}-01",
                'drawing_type' => 'topographic',
                'revision_no' => 1,
                'pdf_file' => UploadedFile::fake()->create('sheet.pdf', 120, 'application/pdf'),
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $revision = DrawingRevision::where('drafting_job_id', $f['draftingJob']->id)->latest('id')->first();
        $this->assertNotNull($revision);
        $this->assertNull($revision->dwg_document_id);
        $this->assertNotNull($revision->pdf_document_id);
    }

    public function test_submit_draft_drawing_via_tasks_v2_accepts_image_in_dwg_file_and_sets_preview_image_path(): void
    {
        Storage::fake('public');
        $suffix = Str::lower(Str::random(6));
        $f = $this->createProjectFixture($suffix);

        $response = $this->actingAs($f['adminMember'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Image Only Drawing',
                'drawing_no' => "DWG-{$suffix}-02",
                'drawing_type' => 'topographic',
                'revision_no' => 1,
                'dwg_file' => UploadedFile::fake()->image('site-drawing.png', 1024, 768),
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $revision = DrawingRevision::where('drafting_job_id', $f['draftingJob']->id)->latest('id')->first();
        $this->assertNotNull($revision);
        $this->assertNotNull($revision->dwg_document_id);
        $this->assertNull($revision->pdf_document_id);

        $doc = ConstructionDocument::findOrFail($revision->dwg_document_id);
        $this->assertStringStartsWith('image/', (string) $doc->mime_type);
        $this->assertEquals($doc->path, $revision->preview_image_path);
        Storage::disk('public')->assertExists($doc->path);

        // Company Admin can view and download the uploaded image document
        $this->actingAs($f['adminMember'], 'admin')
            ->get(route('super.construction.documents.view', $doc->id))
            ->assertOk();
        $this->actingAs($f['adminMember'], 'admin')
            ->get(route('super.construction.documents.download', $doc->id))
            ->assertOk();

        // Cross-company member is denied (403)
        auth('admin')->logout();
        $otherSuffix = Str::lower(Str::random(6));
        $other = $this->createProjectFixture($otherSuffix);
        $this->actingAs($other['adminMember'], 'admin')
            ->get(route('super.construction.documents.view', $doc->id))
            ->assertForbidden();
    }

    public function test_submit_draft_revision_in_drafting_controller_accepts_image_in_dwg_file_and_rejects_disallowed_executable(): void
    {
        Storage::fake('public');
        $suffix = Str::lower(Str::random(6));
        $f = $this->createProjectFixture($suffix);

        // Image in dwg_file succeeds cleanly via super drafting revision store
        $okResponse = $this->actingAs($f['adminMember'], 'admin')
            ->post(route('super.construction.drafting.revisions.store', $f['draftingJob']->id), [
                'notes' => 'Uploaded CAD site image',
                'dwg_file' => UploadedFile::fake()->image('layout-photo.jpg', 800, 600),
                'status' => 'submitted',
            ]);

        $okResponse->assertSessionHasNoErrors();
        $okResponse->assertRedirect();

        $revision = DrawingRevision::where('drafting_job_id', $f['draftingJob']->id)->latest('id')->first();
        $this->assertNotNull($revision);
        $this->assertNotNull($revision->dwg_document_id);
        $this->assertNotNull($revision->preview_image_path);

        // Disallowed executable file extension is rejected cleanly
        $badResponse = $this->actingAs($f['adminMember'], 'admin')
            ->post(route('super.construction.projects.tasks-v2.submit-draft', $f['project']->id), [
                'drafting_job_id' => $f['draftingJob']->id,
                'drawing_title' => 'Bad Upload',
                'drawing_no' => "DWG-{$suffix}-BAD",
                'drawing_type' => 'topographic',
                'dwg_file' => UploadedFile::fake()->create('exploit.php', 10, 'application/x-php'),
            ]);

        $badResponse->assertSessionHasErrors('dwg_file');
    }
}
