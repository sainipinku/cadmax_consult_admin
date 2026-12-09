<?php

namespace App\Http\Controllers\SuperAdmin\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    use ResolvesConstructionActor;

    public function index(): Response
    {
        $actor = $this->constructionActor();
        $companyIds = $this->getOwnedCompanyIds($actor);

        return Inertia::render('SuperAdmin/Construction/Companies/Index', [
            'companies' => Company::whereIn('id', $companyIds)->latest()->get(),
        ]);
    }

    public function store(Request $request, ConstructionActivityService $activityService): RedirectResponse
    {
        $actor = $this->constructionActor();

        if ($request->filled('phone')) {
            $request->merge(['phone' => substr(preg_replace('/\D/', '', (string) $request->input('phone')), 0, 10)]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'digits:10'],
            'gst_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'status' => ['required', 'in:active,inactive'],
        ], [
            'phone.digits' => 'The phone number must be exactly 10 digits.',
        ]);

        $company = Company::create([
            ...$validated,
            'created_by_type' => $actor ? $actor::class : null,
            'created_by_id' => $actor?->getKey(),
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);

        $activityService->log(
            module: 'company',
            action: 'created',
            actor: $actor,
            reference: $company,
            companyId: $company->id,
            meta: ['name' => $company->name],
            request: $request
        );

        return back()->with('success', 'Company created successfully.');
    }

    public function update(Request $request, Company $company, ConstructionActivityService $activityService): RedirectResponse
    {
        $actor = $this->constructionActor();
        $this->ensureCompanyAccess($company, $actor);

        if ($request->filled('phone')) {
            $request->merge(['phone' => substr(preg_replace('/\D/', '', (string) $request->input('phone')), 0, 10)]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'digits:10'],
            'gst_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'status' => ['required', 'in:active,inactive'],
        ], [
            'phone.digits' => 'The phone number must be exactly 10 digits.',
        ]);

        $company->update($validated);

        $activityService->log(
            module: 'company',
            action: 'updated',
            actor: $actor,
            reference: $company,
            companyId: $company->id,
            meta: ['name' => $company->name],
            request: $request
        );

        return back()->with('success', 'Company updated successfully.');
    }
}
