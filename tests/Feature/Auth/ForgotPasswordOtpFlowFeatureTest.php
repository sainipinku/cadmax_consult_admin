<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\Member;
use App\Models\SuperAdmin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForgotPasswordOtpFlowFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '123456789012345',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'app_id' => '112233445566778',
            'app_secret' => 'test-app-secret',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en',
            'otp_include_button' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createActiveMember(?string $phone = null): Member
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "Auth OTP Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => "SA {$suffix}",
            'email' => "sa-otp-{$suffix}@example.com",
            'phone' => '98' . random_int(10000000, 99999999),
            'whatsapp_phone' => '98' . random_int(10000000, 99999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        return Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "OTP Member {$suffix}",
            'username' => "otp_user_{$suffix}",
            'slug' => "otp-user-{$suffix}",
            'email' => "member-otp-{$suffix}@example.com",
            'phone' => $phone ?? ('98' . random_int(10000000, 99999999)),
            'password' => Hash::make('OldPassword@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [1],
        ]);
    }

    public function test_members_table_has_reset_otp_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('members', 'reset_otp'));
        $this->assertTrue(Schema::hasColumn('members', 'reset_otp_expires_at'));
        $this->assertTrue(Schema::hasColumn('members', 'reset_otp_verified_at'));
    }

    public function test_forgot_password_resend_verify_and_reset_password_end_to_end_flow(): void
    {
        Config::set('app.debug', true);
        Carbon::setTestNow(Carbon::parse('2026-11-26 12:00:00'));
        $member = $this->createActiveMember();

        Http::fake([
            'https://graph.facebook.com/v25.0/998877665544332/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '91' . $member->phone, 'wa_id' => '91' . $member->phone]],
                'messages' => [['id' => 'wamid.reset1', 'message_status' => 'accepted']],
            ], 200),
        ]);

        // 1. Hit forgot-password POST -> sends dynamic 6-digit reset_otp via WhatsApp with +5 min expiry, never exposing otp
        $forgotRes = $this->postJson('/api/auth/forgot-password', [
            'identifier' => $member->email,
        ]);

        $forgotRes->assertOk()
            ->assertJson([
                'success' => true,
                'expires_in_seconds' => 300,
                'expires_in' => 300,
            ])
            ->assertJsonMissingPath('otp');

        $member->refresh();
        $firstOtp = (string) $member->reset_otp;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $firstOtp);
        $this->assertNotNull($member->reset_otp_expires_at);
        $this->assertSame('2026-11-26 12:05:00', $member->reset_otp_expires_at->format('Y-m-d H:i:s'));
        $this->assertNull($member->reset_otp_verified_at);

        Http::assertSent(function (ClientRequest $request) use ($member, $firstOtp) {
            return $request['to'] === '91' . $member->phone
                && $request['template']['name'] === 'track_my_survey_otp'
                && $request['template']['language']['code'] === 'en'
                && ($request['template']['components'][0]['parameters'][0]['text'] ?? null) === $firstOtp
                && ($request['template']['components'][1]['parameters'][0]['text'] ?? null) === $firstOtp;
        });

        // 2. Hit resend OTP API with +91 formatted phone after 90 seconds -> sends new WhatsApp OTP and resets +5 min expiry
        Carbon::setTestNow(Carbon::parse('2026-11-26 12:01:30'));
        $resendRes = $this->postJson('/api/auth/forgot-password/resend-otp', [
            'identifier' => '+91 ' . $member->phone,
        ]);

        $resendRes->assertOk()
            ->assertJson([
                'success' => true,
                'expires_in_seconds' => 300,
                'expires_in' => 300,
            ])
            ->assertJsonMissingPath('otp');

        $member->refresh();
        $secondOtp = (string) $member->reset_otp;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $secondOtp);
        $this->assertSame('2026-11-26 12:06:30', $member->reset_otp_expires_at->format('Y-m-d H:i:s'));

        // 3. Cannot reset password BEFORE verify-otp is completed
        $prematureReset = $this->postJson('/api/auth/reset-password', [
            'identifier' => $member->email,
            'new_password' => 'NewPassword@456',
            'new_password_confirmation' => 'NewPassword@456',
        ]);
        $prematureReset->assertStatus(422);

        // 4. Wrong OTP fails verification
        $wrongOtpRes = $this->postJson('/api/auth/forgot-password/verify-otp', [
            'identifier' => $member->email,
            'otp' => $secondOtp === '999999' ? '111111' : '999999',
        ]);
        $wrongOtpRes->assertStatus(422)
            ->assertJson(['success' => false]);

        // 5. Valid dynamic OTP verifies cleanly within 5 minutes and issues reset_token
        $verifyRes = $this->postJson('/api/auth/forgot-password/verify-otp', [
            'identifier' => '+91-' . $member->phone,
            'otp' => $secondOtp,
        ]);
        $verifyRes->assertOk()
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure(['reset_token', 'expires_in_seconds']);

        $resetToken = $verifyRes->json('reset_token');
        $member->refresh();
        $this->assertNull($member->reset_otp);
        $this->assertNotNull($member->reset_otp_verified_at);

        // 6. Mismatched confirm password fails validation
        $mismatchRes = $this->postJson('/api/auth/reset-password', [
            'identifier' => $member->email,
            'reset_token' => $resetToken,
            'new_password' => 'NewPassword@456',
            'new_password_confirmation' => 'Different@999',
        ]);
        $mismatchRes->assertStatus(422)
            ->assertJsonValidationErrors('new_password');

        // 7. Reset password with matching new_password & new_password_confirmation succeeds and updates password
        $resetRes = $this->postJson('/api/auth/reset-password', [
            'identifier' => $member->email,
            'reset_token' => $resetToken,
            'new_password' => 'NewPassword@456',
            'new_password_confirmation' => 'NewPassword@456',
        ]);
        $resetRes->assertOk()
            ->assertJson(['success' => true]);

        $member->refresh();
        $this->assertTrue(Hash::check('NewPassword@456', $member->password));
        $this->assertFalse(Hash::check('OldPassword@123', $member->password));
        $this->assertNull($member->reset_otp);
        $this->assertNull($member->reset_otp_verified_at);
        $this->assertNull($member->reset_password_token);

        // Member can immediately log in with the new password
        $loginRes = $this->postJson('/api/auth/login', [
            'identifier' => $member->email,
            'password' => 'NewPassword@456',
        ]);
        $loginRes->assertOk()->assertJson(['success' => true]);
    }

    public function test_verify_otp_rejects_expired_reset_otp_after_five_minutes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 14:00:00'));
        $member = $this->createActiveMember();

        Http::fake([
            '*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.resetexp']],
            ], 200),
        ]);

        $this->postJson('/api/auth/forgot-password', [
            'identifier' => $member->email,
        ])->assertOk();

        $sentOtp = (string) $member->refresh()->reset_otp;

        // Advance time past the 5-minute expiration window
        Carbon::setTestNow(Carbon::parse('2026-11-26 14:05:01'));

        $expiredRes = $this->postJson('/api/auth/forgot-password/verify-otp', [
            'identifier' => $member->email,
            'otp' => $sentOtp,
        ]);
        $expiredRes->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_forgot_password_returns_502_and_clears_reset_otp_when_whatsapp_fails(): void
    {
        $member = $this->createActiveMember();

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'message' => '(#131030) Recipient phone number not in allowed list',
                    'type' => 'OAuthException',
                    'code' => 131030,
                    'fbtrace_id' => 'ResetTrace131030',
                ],
            ], 400),
        ]);

        $this->postJson('/api/auth/forgot-password', [
            'phone' => $member->phone,
        ])->assertStatus(502)
            ->assertJson([
                'success' => false,
                'message' => 'Unable to send OTP via WhatsApp right now. Please try again later.',
            ]);

        $member->refresh();
        $this->assertNull($member->reset_otp);
        $this->assertNull($member->reset_otp_expires_at);
    }

    public function test_forgot_password_rejects_member_without_valid_indian_phone(): void
    {
        Http::fake();
        $member = $this->createActiveMember('5123456789');

        $this->postJson('/api/auth/forgot-password', [
            'email' => $member->email,
        ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'INVALID_MEMBER_PHONE',
            ]);

        Http::assertNothingSent();
    }

    public function test_resend_reset_otp_uses_phone_when_postman_placeholder_identifier_is_sent(): void
    {
        $member = $this->createActiveMember('9680348264');

        Http::fake([
            '*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.placeholder123']],
            ], 200),
        ]);

        $this->postJson('/api/auth/forgot-password/resend-otp', [
            'identifier' => 'number',
            'email' => null,
            'phone' => '9680348264',
        ])->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        Http::assertSent(fn (ClientRequest $request) => $request['to'] === '919680348264');
    }

    public function test_api_json_documents_forgot_password_otp_endpoints(): void
    {
        $filePath = base_path('api.json');
        $this->assertFileExists($filePath);

        $data = json_decode((string) file_get_contents($filePath), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('/auth/forgot-password', $data['paths'] ?? []);
        $this->assertArrayHasKey('/auth/forgot-password/resend-otp', $data['paths'] ?? []);
        $this->assertArrayHasKey('/auth/forgot-password/verify-otp', $data['paths'] ?? []);
        $this->assertArrayHasKey('/auth/reset-password', $data['paths'] ?? []);

        $this->assertNotEmpty($data['paths']['/auth/forgot-password']['post']['requestBody'] ?? null);
        $this->assertNotEmpty($data['paths']['/auth/forgot-password/resend-otp']['post']['requestBody'] ?? null);
        $this->assertNotEmpty($data['paths']['/auth/forgot-password/verify-otp']['post']['requestBody'] ?? null);
        $this->assertNotEmpty($data['paths']['/auth/reset-password']['post']['requestBody'] ?? null);
    }
}
