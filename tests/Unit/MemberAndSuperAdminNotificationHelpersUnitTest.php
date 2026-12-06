<?php

namespace Tests\Unit;

use App\Models\FcmToken;
use App\Models\Member;
use App\Models\SuperAdmin;
use Tests\TestCase;

class MemberAndSuperAdminNotificationHelpersUnitTest extends TestCase
{
    public function test_member_and_super_admin_fcm_relations_scope_by_guard(): void
    {
        $member = new Member();
        $memberWheres = $member->notify_tokens()->getQuery()->getQuery()->wheres;
        $memberLatestWheres = $member->fcm_token()->getQuery()->getQuery()->wheres;

        $this->assertTrue($this->hasWhereClause($memberWheres, 'guard', 'member'));
        $this->assertTrue($this->hasWhereClause($memberLatestWheres, 'guard', 'member'));

        $superAdmin = new SuperAdmin();
        $superWheres = $superAdmin->notify_tokens()->getQuery()->getQuery()->wheres;
        $superLatestWheres = $superAdmin->fcm_token()->getQuery()->getQuery()->wheres;

        $this->assertTrue($this->hasWhereClause($superWheres, 'guard', 'superadmin'));
        $this->assertTrue($this->hasWhereClause($superLatestWheres, 'guard', 'superadmin'));
    }

    public function test_member_allows_mass_assignment_of_fcm_token_and_preserves_relation_json_serialization(): void
    {
        $member = new Member();
        $this->assertContains('fcm_token', $member->getFillable());

        $member->forceFill(['fcm_token' => 'column-token-123']);
        $relationToken = new FcmToken([
            'user_id' => 1,
            'guard' => 'member',
            'token' => 'column-token-123',
        ]);
        $member->setRelation('fcm_token', $relationToken);

        $serialized = $member->toArray();
        $this->assertSame('column-token-123', $member->getAttributes()['fcm_token']);
        $this->assertIsArray($serialized['fcm_token']);
        $this->assertSame('column-token-123', $serialized['fcm_token']['token']);
    }

    public function test_member_and_super_admin_have_mark_unread_methods(): void
    {
        $this->assertTrue(method_exists(Member::class, 'markAppNotificationAsUnread'));
        $this->assertTrue(method_exists(SuperAdmin::class, 'markNotificationAsUnread'));
    }

    private function hasWhereClause(array $wheres, string $column, string $value): bool
    {
        foreach ($wheres as $where) {
            $col = (string) ($where['column'] ?? '');
            if (($col === $column || str_ends_with($col, '.' . $column)) && ($where['value'] ?? null) === $value) {
                return true;
            }
        }

        return false;
    }
}
