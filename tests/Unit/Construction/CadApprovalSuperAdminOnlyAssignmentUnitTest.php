<?php

namespace Tests\Unit\Construction;

use App\Models\Member;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Services\Construction\CadApprovalAssignmentService;
use Tests\TestCase;

class CadApprovalSuperAdminOnlyAssignmentUnitTest extends TestCase
{
    private function service(): CadApprovalAssignmentService
    {
        return app(CadApprovalAssignmentService::class);
    }

    private function project(int $companyId): Project
    {
        $project = new Project();
        $project->forceFill([
            'id' => 13,
            'company_id' => $companyId,
        ]);

        return $project;
    }

    private function superAdmin(int $id, ?int $companyId, array $extra = []): SuperAdmin
    {
        $sa = new SuperAdmin();
        $sa->forceFill(array_merge([
            'id' => $id,
            'company_id' => $companyId,
            'roles' => ['super_admin'],
            'status' => 1,
        ], $extra));

        return $sa;
    }

    private function memberAdmin(array $extra = []): Member
    {
        $member = new Member();
        $member->forceFill(array_merge([
            'id' => 42,
            'roles' => ['admin', 'project_admin'],
            'is_project_owner' => 1,
            'status' => 1,
        ], $extra));

        return $member;
    }

    public function test_company_super_admin_of_project_can_assign_approval(): void
    {
        session(['active_role' => null]);
        $this->assertTrue(
            $this->service()->canManageApprovalAssignment(
                $this->superAdmin(5, 10),
                $this->project(10)
            )
        );
    }

    public function test_root_project_owner_super_admin_can_assign_approval(): void
    {
        session(['active_role' => null]);
        $this->assertTrue(
            $this->service()->canManageApprovalAssignment(
                $this->superAdmin(1, null),
                $this->project(10)
            )
        );
    }

    public function test_cross_company_super_admin_cannot_assign_approval(): void
    {
        session(['active_role' => null]);
        $this->assertFalse(
            $this->service()->canManageApprovalAssignment(
                $this->superAdmin(7, 99),
                $this->project(10)
            )
        );
    }

    public function test_company_super_admin_with_restricted_active_role_cannot_assign_approval(): void
    {
        session(['active_role' => 'draftman']);
        $this->assertFalse(
            $this->service()->canManageApprovalAssignment(
                $this->superAdmin(5, 10),
                $this->project(10)
            )
        );
        session(['active_role' => null]);
    }

    public function test_company_admin_member_cannot_assign_approval_even_if_project_owner(): void
    {
        session(['active_role' => null]);
        $this->assertFalse(
            $this->service()->canManageApprovalAssignment(
                $this->memberAdmin(),
                $this->project(10)
            )
        );
    }
}
