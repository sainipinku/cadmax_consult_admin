<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Services\Construction\ConstructionActivityService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait HandlesConstructionProjectCreation
{
    /**
     * Resolve scoped company, client, and next project code options for the Create Project modal.
     *
     * @return array{companies: mixed, clients: mixed, user_company_id: ?int, next_project_code: string}
     */
    protected function resolveProjectCreateMeta(?Model $actor = null): array
    {
        $actor = $actor ?? $this->constructionActor();
        $userCompanyId = $this->getAccessibleCompanyId($actor);
        $ownedCompanyIds = $this->getOwnedCompanyIds($actor);

        $companiesQuery = Company::orderBy('name');
        if ($actor instanceof SuperAdmin) {
            $companiesQuery->whereIn('id', $ownedCompanyIds);
        } elseif ($userCompanyId) {
            $companiesQuery->where('id', $userCompanyId);
        } else {
            $companiesQuery->whereIn('id', $ownedCompanyIds);
        }
        $companies = $companiesQuery->get(['id', 'name']);

        $clientIds = $this->getAccessibleClientIds($actor);
        $clientsQuery = Client::whereIn('id', $clientIds)->orderBy('name');
        if ($userCompanyId) {
            $clientsQuery->where('company_id', $userCompanyId);
        }
        $clients = $clientsQuery->get(['id', 'name', 'company_id']);

        return [
            'companies' => $companies,
            'clients' => $clients,
            'user_company_id' => $userCompanyId,
            'next_project_code' => Project::generateUniqueProjectCode(),
        ];
    }

    public function createMeta(): JsonResponse
    {
        $actor = $this->constructionActor();
        abort_unless(
            app(ConstructionAuthorizationService::class)->hasAnyPermission($actor, ['project.create']),
            403,
            'Unauthorized: You do not have permission (project.create) to create projects.'
        );

        return response()->json($this->resolveProjectCreateMeta($actor));
    }

    public function nextProjectCode(): JsonResponse
    {
        $actor = $this->constructionActor();
        abort_unless(
            app(ConstructionAuthorizationService::class)->hasAnyPermission($actor, ['project.create']),
            403,
            'Unauthorized: You do not have permission (project.create) to create projects.'
        );

        return response()->json([
            'code' => Project::generateUniqueProjectCode(),
        ]);
    }

    public function store(
        Request $request,
        ConstructionActivityService $activityService
    ) {
        $actor = $this->constructionActor();
        abort_unless(
            app(ConstructionAuthorizationService::class)->hasAnyPermission($actor, ['project.create']),
            403,
            'Unauthorized: You do not have permission (project.create) to create projects.'
        );
        $userCompanyId = $this->getAccessibleCompanyId($actor);

        if ($userCompanyId) {
            $request->merge(['company_id' => $userCompanyId]);
        } elseif ($actor instanceof SuperAdmin && $request->filled('company_id')) {
            abort_if(
                $this->getOtherSuperAdminCompanyIds($actor)->contains((int) $request->input('company_id')),
                403,
                'Unauthorized. You cannot create projects for another company account.'
            );
        }

        $validated = $request->validate([
            'company_id' => [
                'required',
                'exists:construction_companies,id',
            ],
            'client_id' => [
                'nullable',
                'exists:construction_clients,id',
            ],
            'project_code' => [
                'nullable',
                'string',
                'max:32',
                Rule::unique('construction_projects', 'project_code')->whereNull('deleted_at'),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'category' => [
                'nullable',
                'string',
                'max:100',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'project_address' => [
                'nullable',
                'string',
            ],
            'location_name' => [
                'nullable',
                'string',
                'max:500',
            ],
            'khasra_number' => [
                'nullable',
                'string',
                'max:255',
            ],
            'site_area' => [
                'nullable',
                'string',
                'max:255',
            ],
            'scope_of_work' => [
                'nullable',
                'string',
            ],
            'latitude' => [
                'nullable',
                'numeric',
                'between:-90,90',
            ],
            'longitude' => [
                'nullable',
                'numeric',
                'between:-180,180',
            ],
            'start_date' => [
                'nullable',
                'date',
            ],
            'expected_end_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
            'priority' => [
                'required',
                'in:low,medium,high,critical',
            ],
            'status' => [
                'nullable',
                'string',
                'max:32',
            ],
            'current_stage' => [
                'nullable',
                'string',
                'max:32',
            ],
            'client_review_status' => [
                'nullable',
                'in:pending,requested,approved,revision_requested,rejected',
            ],
            'client_revision_comment' => [
                'nullable',
                'string',
            ],
        ]);

        $projectCode = Project::generateUniqueProjectCode($validated['project_code'] ?? null);
        $projectSlug = Project::generateUniqueSlug($validated['name'] ?? 'project');
        $clientId = ! empty($validated['client_id']) ? $validated['client_id'] : null;

        $clientReviewStatus = ! empty($validated['client_review_status']) ? $validated['client_review_status'] : 'pending';
        $status = ! empty($validated['status']) ? $validated['status'] : 'draft';
        $currentStage = ! empty($validated['current_stage']) ? $validated['current_stage'] : 'budget_pending';
        $priority = ! empty($validated['priority']) ? $validated['priority'] : 'medium';

        $insertData = array_merge($validated, [
            'client_id' => $clientId,
            'project_code' => $projectCode,
            'slug' => $projectSlug,
            'status' => $status,
            'current_stage' => $currentStage,
            'client_review_status' => $clientReviewStatus,
            'priority' => $priority,
            'created_by_type' => $actor ? $actor::class : null,
            'created_by_id' => $actor?->getKey(),
        ]);

        try {
            $project = Project::create($insertData);
        } catch (\Illuminate\Database\UniqueConstraintViolationException|\Illuminate\Database\QueryException $e) {
            $insertData['project_code'] = Project::generateUniqueProjectCode();
            $insertData['slug'] = Project::generateUniqueSlug($validated['name'] ?? 'project');
            $project = Project::create($insertData);
        }

        // If created by a project-scoped member (not a company-wide admin), ensure immediate team access to the new project.
        if ($actor instanceof Member && ! $this->isCompanyAdminActor($actor)) {
            $projectAdminRole = ConstructionRole::where('slug', 'project_admin')
                ->where(function ($q) use ($project) {
                    $q->where('company_id', $project->company_id)->orWhereNull('company_id');
                })
                ->orderByRaw('company_id IS NULL ASC')
                ->first();

            ProjectTeamMember::firstOrCreate(
                [
                    'project_id' => $project->id,
                    'member_id' => $actor->getKey(),
                ],
                [
                    'role_id' => $projectAdminRole?->id,
                    'status' => 'active',
                ]
            );
        }

        ConstructionAuthorizationService::clearInMemoryCaches();
        ReferenceCatalogCache::bumpConstructionDashboardVersion();

        app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileProjectOnCreate(
            $project,
            $actor,
            $request->filled('senior_survey_member_id') ? (int) $request->input('senior_survey_member_id') : null
        );

        $activityService->log(
            module: 'project',
            action: 'created',
            actor: $actor,
            reference: $project,
            companyId: $project->company_id,
            projectId: $project->id,
            meta: [
                'project_code' => $project->project_code,
            ],
            request: $request
        );

        $showRoute = $request->routeIs('admin.construction.*')
            ? 'admin.construction.projects.show'
            : 'super.construction.projects.show';

        return redirect()
            ->route($showRoute, $project)
            ->with('success', 'Project created successfully.');
    }
}
