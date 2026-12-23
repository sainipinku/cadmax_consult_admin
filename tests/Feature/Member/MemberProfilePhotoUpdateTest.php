<?php

namespace Tests\Feature\Member;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Member;
use App\Models\SuperAdmin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberProfilePhotoUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::dropIfExists('super_admin_password_logs');
        Schema::dropIfExists('super_admins');
        Schema::dropIfExists('members');

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable()->unique();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('image')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->json('roles')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable()->unique();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('profile_image')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->json('roles')->nullable();
            $table->timestamps();
        });

        Schema::create('super_admin_password_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable()->unique();
            $table->string('email');
            $table->string('role')->nullable();
            $table->string('new_password')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Storage::fake('public');
        $this->withoutMiddleware(HandleInertiaRequests::class);
    }

    private function createMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Member',
            'username' => 'member_' . Str::lower(Str::random(6)),
            'email' => Str::lower(Str::random(8)) . '@example.test',
            'password' => Hash::make('OldPassword123!'),
            'status' => 1,
            'roles' => ['draftman'],
        ], $overrides));
    }

    private function createSuperAdmin(array $overrides = []): SuperAdmin
    {
        return SuperAdmin::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test SuperAdmin',
            'username' => 'super_' . Str::lower(Str::random(6)),
            'email' => Str::lower(Str::random(8)) . '@example.test',
            'password' => Hash::make('OldPassword123!'),
            'status' => 1,
            'roles' => ['super_admin'],
        ], $overrides));
    }

    private function fakeImage(string $name = 'avatar.jpg'): UploadedFile
    {
        if (function_exists('imagecreatetruecolor')) {
            return UploadedFile::fake()->image($name, 100, 100);
        }

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent(
            pathinfo($name, PATHINFO_FILENAME) . '.png',
            $png
        );
    }

    private function assertFlashSuccess(string $expectedMessage): void
    {
        $this->assertStringContainsString(
            $expectedMessage,
            serialize(session('flasher::envelopes', []))
        );
    }

    public function test_admin_guard_can_update_profile_photo(): void
    {
        $member = $this->createMember();
        Auth::guard('admin')->login($member);

        $response = $this->from('/member/profile')->post('/member/profile/photo/update', [
            'profile_photo' => $this->fakeImage('admin-avatar.jpg'),
        ]);

        $response->assertRedirect('/member/profile');
        $response->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image updated successfully.');

        $member->refresh();
        $this->assertNotEmpty($member->image);
        $this->assertStringStartsWith('profile_image/', $member->image);
        Storage::disk('public')->assertExists($member->image);
    }

    public function test_member_guard_can_update_and_remove_profile_photo(): void
    {
        $member = $this->createMember();
        Auth::guard('member')->login($member);

        $updateResponse = $this->from('/member/profile')->post('/member/profile/photo/update', [
            'profile_photo' => $this->fakeImage('member-avatar.jpg'),
        ]);

        $updateResponse->assertRedirect('/member/profile');
        $updateResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image updated successfully.');

        $member->refresh();
        $storedPath = $member->image;
        $this->assertNotEmpty($storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $removeResponse = $this->from('/member/profile')->post('/member/profile/photo/remove');

        $removeResponse->assertRedirect('/member/profile');
        $removeResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image removed successfully.');

        $member->refresh();
        $this->assertNull($member->image);
        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_callingteam_guard_can_update_profile_photo(): void
    {
        $member = $this->createMember(['roles' => ['calling_team']]);
        Auth::guard('callingteam')->login($member);

        $response = $this->from('/member/profile')->post('/member/profile/photo/update', [
            'profile_photo' => $this->fakeImage('callingteam-avatar.jpg'),
        ]);

        $response->assertRedirect('/member/profile');
        $response->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image updated successfully.');

        $member->refresh();
        $this->assertNotEmpty($member->image);
        $this->assertStringStartsWith('profile_image/', $member->image);
        Storage::disk('public')->assertExists($member->image);
    }

    public function test_superadmin_guard_can_update_remove_photo_and_update_profile(): void
    {
        $superAdmin = $this->createSuperAdmin();
        Auth::guard('superadmin')->login($superAdmin);

        $photoResponse = $this->from('/member/profile')->post('/member/profile/photo/update', [
            'profile_photo' => $this->fakeImage('superadmin-avatar.jpg'),
        ]);

        $photoResponse->assertRedirect('/member/profile');
        $photoResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image updated successfully.');

        $superAdmin->refresh();
        $storedPath = $superAdmin->profile_image;
        $this->assertNotEmpty($storedPath);
        $this->assertStringStartsWith('profile_image/', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $profileResponse = $this->from('/member/profile')->post('/member/profile-update', [
            'name' => 'Updated SuperAdmin',
            'username' => 'updated_super',
            'email' => 'updated.super@example.test',
        ]);

        $profileResponse->assertRedirect('/member/profile');
        $profileResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile updated successfully!');

        $superAdmin->refresh();
        $this->assertSame('Updated SuperAdmin', $superAdmin->name);
        $this->assertSame('updated_super', $superAdmin->username);
        $this->assertSame('updated.super@example.test', $superAdmin->email);

        $removeResponse = $this->from('/member/profile')->post('/member/profile/photo/remove');

        $removeResponse->assertRedirect('/member/profile');
        $removeResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile image removed successfully.');

        $superAdmin->refresh();
        $this->assertNull($superAdmin->profile_image);
        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_admin_guard_can_update_profile_and_password(): void
    {
        $member = $this->createMember([
            'password' => Hash::make('CurrentPass123!'),
        ]);
        Auth::guard('admin')->login($member);

        $profileResponse = $this->from('/member/profile')->post('/member/profile-update', [
            'name' => 'Updated Admin Member',
            'username' => 'updated_admin_member',
            'email' => 'updated.admin@example.test',
        ]);

        $profileResponse->assertRedirect('/member/profile');
        $profileResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Profile updated successfully!');

        $member->refresh();
        $this->assertSame('Updated Admin Member', $member->name);
        $this->assertSame('updated_admin_member', $member->username);
        $this->assertSame('updated.admin@example.test', $member->email);

        $passwordResponse = $this->from('/member/profile')->post('/member/profile/password/update', [
            'current_password' => 'CurrentPass123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ]);

        $passwordResponse->assertRedirect('/member/profile');
        $passwordResponse->assertSessionHasNoErrors();
        $this->assertFlashSuccess('Password updated successfully.');

        $member->refresh();
        $this->assertTrue(Hash::check('NewPassword456!', $member->password));
        $this->assertDatabaseHas('super_admin_password_logs', [
            'email' => 'updated.admin@example.test',
            'role' => 'admin',
        ]);
    }
}
