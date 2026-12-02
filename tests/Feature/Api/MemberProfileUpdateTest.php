<?php

namespace Tests\Feature\Api;

use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\GeocodingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class MemberProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function createMember(array $overrides = []): Member
    {
        $suffix = Str::lower(Str::random(6));

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'roles' => json_encode(['super_admin']),
            'name' => "Super Admin {$suffix}",
            'email' => "sa-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
        ]);

        return Member::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'name' => "Profile Member {$suffix}",
            'username' => "member_{$suffix}",
            'slug' => "member-{$suffix}",
            'email' => "member-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [1],
        ], $overrides));
    }

    public function test_unauthenticated_put_profile_returns_401(): void
    {
        $this->putJson('/api/profile', ['name' => 'Nobody'])
            ->assertStatus(401);
    }

    public function test_authenticated_member_can_update_profile_via_bearer_token(): void
    {
        $member = $this->createMember([
            'phone_verify_at' => now(),
            'candidate_profile' => [
                'education' => [['degree' => 'Diploma']],
            ],
        ]);
        $token = $member->createToken('postman-test')->plainTextToken;

        $response = $this->withToken($token)->putJson('/api/profile', [
            'name' => 'Updated Via Token',
            'dob' => '1994-08-15',
            'gender' => 'female',
            'job_title' => 'Senior Surveyor',
            'overview' => 'Survey lead',
            'is_fresher' => false,
            'experience' => '6 years',
            'skills' => ['Total Station', 'AutoCAD'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('member.name', 'Updated Via Token')
            ->assertJsonPath('member.gender', 'female');

        $member->refresh();
        $this->assertSame('Updated Via Token', $member->name);
        $this->assertSame('Senior Surveyor', $member->candidate_profile['job_title']);
        $this->assertSame(['Total Station', 'AutoCAD'], $member->candidate_profile['skills']);
        $this->assertSame([['degree' => 'Diploma']], $member->candidate_profile['education']);
    }

    public function test_authenticated_member_can_update_coordinates_and_reverse_geocode(): void
    {
        $member = $this->createMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldReceive('reverseGeocodeResult')
            ->once()
            ->with(19.07609, 72.877426)
            ->andReturn(['formatted_address' => 'Mumbai, Maharashtra, India']);
        $this->app->instance(GeocodingService::class, $geocoding);

        $response = $this->actingAs($member, 'sanctum')->putJson('/api/profile', [
            'latitude' => '19.076090',
            'longitude' => '72.877426',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('member.current_address', 'Mumbai, Maharashtra, India');

        $member->refresh();
        $this->assertEqualsWithDelta(19.07609, (float) $member->latitude, 0.000001);
        $this->assertEqualsWithDelta(72.877426, (float) $member->longitude, 0.000001);
        $this->assertSame('Mumbai, Maharashtra, India', $member->current_address);
    }

    public function test_authenticated_member_can_update_current_address_and_forward_geocode(): void
    {
        $member = $this->createMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldReceive('geocodeAddress')
            ->once()
            ->with('Pune, India')
            ->andReturn([
                'latitude' => 18.520430,
                'longitude' => 73.856744,
                'formatted_address' => 'Pune, Maharashtra, India',
            ]);
        $this->app->instance(GeocodingService::class, $geocoding);

        $response = $this->actingAs($member, 'sanctum')->putJson('/api/profile', [
            'current_address' => 'Pune, India',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('member.current_address', 'Pune, Maharashtra, India');

        $member->refresh();
        $this->assertEqualsWithDelta(18.52043, (float) $member->latitude, 0.000001);
        $this->assertEqualsWithDelta(73.856744, (float) $member->longitude, 0.000001);
    }

    public function test_changing_phone_resets_phone_verify_at_and_enforces_uniqueness(): void
    {
        $existing = $this->createMember([
            'email' => 'taken@example.com',
            'phone' => '9111111111',
        ]);

        $member = $this->createMember([
            'phone' => '9222222222',
            'phone_verify_at' => now(),
        ]);

        $this->actingAs($member, 'sanctum')->putJson('/api/profile', [
            'email' => $existing->email,
            'phone' => $existing->phone,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'phone']);

        $this->actingAs($member, 'sanctum')->putJson('/api/profile', [
            'phone' => '9333333333',
        ])->assertOk();

        $member->refresh();
        $this->assertSame('9333333333', $member->phone);
        $this->assertNull($member->phone_verify_at);
    }

    public function test_authenticated_member_can_upload_profile_image_on_update(): void
    {
        Storage::fake('public');
        $member = $this->createMember();

        $response = $this->actingAs($member, 'sanctum')->post('/api/profile', [
            '_method' => 'PUT',
            'name' => 'Avatar Updated',
            'image' => UploadedFile::fake()->image('avatar.jpg'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('member.name', 'Avatar Updated');

        $member->refresh();
        $this->assertNotNull($member->image);
        Storage::disk('public')->assertExists($member->image);
    }
}
