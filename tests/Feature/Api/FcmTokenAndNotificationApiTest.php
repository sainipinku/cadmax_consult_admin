<?php

namespace Tests\Feature\Api;

use App\Models\FcmToken;
use App\Models\Member;
use App\Models\Notification;
use App\Models\SuperAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class FcmTokenAndNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(array $overrides = []): Member
    {
        $suffix = Str::lower(Str::random(6));

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'roles' => json_encode(['super_admin']),
            'name' => "SA {$suffix}",
            'email' => "sa-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
        ]);

        return Member::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'name' => "Member {$suffix}",
            'username' => "user_{$suffix}",
            'slug' => "user-{$suffix}",
            'email' => "member-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [1],
        ], $overrides));
    }

    public function test_login_and_verify_otp_register_fcm_token_and_logout_clears_device_token(): void
    {
        $phone = '98' . random_int(10000000, 99999999);
        $member = $this->createMember(['phone' => $phone]);

        $loginRes = $this->postJson('/api/auth/login', [
            'identifier' => $phone,
            'password' => 'Secret@123',
            'device_name' => 'pixel-8',
            'device_id' => 'device-abc-1',
            'fcm_token' => 'fcm-token-device-1',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('member.fcm_token.token', 'fcm-token-device-1');

        $this->assertDatabaseHas('fcm_tokens', [
            'user_id' => $member->id,
            'guard' => 'member',
            'device_id' => 'device-abc-1',
            'token' => 'fcm-token-device-1',
            'deleted_at' => null,
        ]);

        // Second device via verify-otp preserves both devices
        $member->forceFill([
            'otp' => '246810',
            'otp_expire' => now()->addMinutes(5),
        ])->save();

        $verifyRes = $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'otp' => '246810',
            'device_name' => 'ipad-pro',
            'device_id' => 'device-abc-2',
            'fcm_token' => 'fcm-token-device-2',
        ]);

        $verifyRes->assertOk();
        $this->assertSame(2, $member->notify_tokens()->count());

        $bearer = $verifyRes->json('token');
        $this->withToken($bearer)->postJson('/api/auth/logout', [
            'device_id' => 'device-abc-2',
        ])->assertOk();

        $this->assertSame(1, $member->notify_tokens()->count());
        $this->assertDatabaseHas('fcm_tokens', [
            'user_id' => $member->id,
            'device_id' => 'device-abc-1',
            'deleted_at' => null,
        ]);
    }

    public function test_mobile_app_login_payload_without_device_id_saves_fcm_and_empty_logout_clears_last_session_token(): void
    {
        $phone = '98' . random_int(10000000, 99999999);
        $member = $this->createMember(['phone' => $phone]);

        $loginRes = $this->postJson('/api/auth/login', [
            'identifier' => '+91 ' . $phone,
            'phone' => '+91 ' . $phone,
            'password' => 'Secret@123',
            'device_name' => 'Mobile App',
            'fcm_token' => 'flutter-device-fcm-token',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('member.fcm_token.token', 'flutter-device-fcm-token');

        $this->assertDatabaseHas('fcm_tokens', [
            'user_id' => $member->id,
            'guard' => 'member',
            'token' => 'flutter-device-fcm-token',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'fcm_token' => 'flutter-device-fcm-token',
        ]);

        $bearer = $loginRes->json('token');
        $this->withToken($bearer)->postJson('/api/auth/logout')->assertOk();

        $this->assertSame(0, $member->notify_tokens()->count());
        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'fcm_token' => null,
        ]);
    }

    public function test_fcm_token_endpoints_support_multi_device_and_shared_device_reassignment(): void
    {
        $memberA = $this->createMember();
        $memberB = $this->createMember();

        $this->actingAs($memberA, 'sanctum')->postJson('/api/fcm-token', [
            'token' => 'shared-device-fcm-token',
            'device_id' => 'shared-device-1',
        ])->assertOk();

        // Member B logs in on the same physical device token -> old owner token is soft-deleted
        $this->actingAs($memberB, 'sanctum')->postJson('/api/fcm-token', [
            'token' => 'shared-device-fcm-token',
            'device_id' => 'shared-device-1',
        ])->assertOk();

        $this->assertSame(0, $memberA->notify_tokens()->count());
        $this->assertSame(1, $memberB->notify_tokens()->count());
        $this->assertDatabaseHas('members', ['id' => $memberA->id, 'fcm_token' => null]);
        $this->assertDatabaseHas('members', ['id' => $memberB->id, 'fcm_token' => 'shared-device-fcm-token']);

        $this->actingAs($memberB, 'sanctum')->deleteJson('/api/fcm-token', [
            'token' => 'shared-device-fcm-token',
        ])->assertOk();

        $this->assertSame(0, $memberB->notify_tokens()->count());
    }

    public function test_mobile_notifications_read_unread_and_clear_flow_and_idor_isolation(): void
    {
        $member = $this->createMember();
        $otherMember = $this->createMember();

        $n1 = Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'type' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'New Task 1', 'message' => 'Survey A', 'task_id' => 11],
        ]);
        $n2 = Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'type' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'New Task 2', 'message' => 'Survey B', 'task_id' => 12],
        ]);
        $otherNotif = Notification::create([
            'model' => 'member',
            'listing_id' => $otherMember->id,
            'type' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'Other Task'],
        ]);

        $this->actingAs($member, 'sanctum')->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 2]);

        $this->actingAs($member, 'sanctum')->patchJson("/api/notifications/{$n1->uuid}/read")
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 1]);

        $this->actingAs($member, 'sanctum')->patchJson("/api/notifications/{$n1->uuid}/unread")
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 2]);

        $n1->refresh();
        $this->assertSame('unread', $n1->status);
        $this->assertNull($n1->viewed_at);

        // Cannot touch another member's notification
        $this->actingAs($member, 'sanctum')->patchJson("/api/notifications/{$otherNotif->uuid}/read")
            ->assertStatus(404);

        $this->actingAs($member, 'sanctum')->patchJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 0]);

        $this->actingAs($member, 'sanctum')->deleteJson("/api/notifications/{$n1->uuid}")
            ->assertOk();
        $this->assertSoftDeleted('notifications', ['id' => $n1->id]);

        $this->actingAs($member, 'sanctum')->deleteJson('/api/notifications/clear-all')
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 0]);
        $this->assertSoftDeleted('notifications', ['id' => $n2->id]);
    }
}
