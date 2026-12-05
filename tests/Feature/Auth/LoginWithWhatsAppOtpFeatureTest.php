<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\Member;
use App\Models\SuperAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginWithWhatsAppOtpFeatureTest extends TestCase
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
            'otp_lang' => 'en_US',
        ]);
    }

    private function createMember(?string $phone = null, int $status = Member::STATUS_ACTIVE): Member
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "WA OTP Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => "SA {$suffix}",
            'email' => "sa-wa-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        return Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "WA Member {$suffix}",
            'username' => "wa_user_{$suffix}",
            'slug' => "wa-user-{$suffix}",
            'email' => "member-wa-{$suffix}@example.com",
            'phone' => $phone ?? (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => $status,
            'roles' => [1],
        ]);
    }

    public function test_send_otp_sends_real_random_otp_via_meta_and_hides_otp_even_in_debug_mode(): void
    {
        Config::set('app.debug', true);

        $phone = '98' . random_int(10000000, 99999999);
        $member = $this->createMember($phone);

        Http::fake([
            'https://graph.facebook.com/v25.0/998877665544332/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '91' . $phone, 'wa_id' => '91' . $phone]],
                'messages' => [['id' => 'wamid.test123', 'message_status' => 'accepted']],
            ], 200),
        ]);

        $response = $this->postJson('/api/auth/send-otp', [
            'phone' => $phone,
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonMissingPath('otp')
            ->assertJsonMissingPath('otp_expire_at');

        $member->refresh();
        $this->assertNotNull($member->otp);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $member->otp);
        $this->assertNotNull($member->otp_expire);
        $this->assertTrue($member->otp_expire->isFuture());

        $sentOtp = (string) $member->otp;

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) use ($phone, $sentOtp) {
            return $request['to'] === '91' . $phone
                && $request['template']['name'] === 'track_my_survey_otp'
                && $request['template']['language']['code'] === 'en_US'
                && ($request['template']['components'][0]['parameters'][0]['text'] ?? null) === $sentOtp
                && ($request['template']['components'][1]['parameters'][0]['text'] ?? null) === $sentOtp;
        });

        // Verify login with OTP end-to-end using +91 normalized format
        $verifyRes = $this->postJson('/api/auth/verify-otp', [
            'phone' => '+91 ' . $phone,
            'otp' => $sentOtp,
            'device_name' => 'android-field-app',
        ]);

        $verifyRes->assertOk()
            ->assertJson([
                'success' => true,
                'token_type' => 'Bearer',
            ])
            ->assertJsonStructure(['token', 'member']);

        $member->refresh();
        $this->assertNull($member->otp);
        $this->assertNull($member->otp_expire);
        $this->assertNotNull($member->phone_verify_at);

        // Reuse attempt fails
        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'otp' => $sentOtp,
        ])->assertStatus(422);
    }

    public function test_send_otp_normalizes_prefixed_input_for_ten_digit_database_member_and_rejects_invalid_numbers(): void
    {
        $localPhone = '87' . random_int(10000000, 99999999);
        $this->createMember($localPhone);

        Http::fake([
            '*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.prefix123', 'message_status' => 'accepted']],
            ], 200),
        ]);

        $this->postJson('/api/auth/send-otp', [
            'phone' => '+91-' . $localPhone,
        ])->assertOk();

        Http::assertSent(fn (ClientRequest $request) => $request['to'] === '91' . $localPhone);

        Http::fake();
        $this->postJson('/api/auth/send-otp', [
            'phone' => '5123456789',
        ])->assertStatus(422);

        $this->postJson('/api/auth/send-otp', [
            'phone' => '+14155552671',
        ])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_send_otp_returns_502_and_clears_otp_when_meta_rejects_or_template_pending_review(): void
    {
        $phone = '76' . random_int(10000000, 99999999);
        $member = $this->createMember($phone);

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'message' => '(#132001) Template name does not exist in the translation',
                    'type' => 'OAuthException',
                    'code' => 132001,
                    'fbtrace_id' => 'PendingTplTrace99',
                ],
            ], 404),
        ]);

        $res = $this->postJson('/api/auth/send-otp', [
            'phone' => $phone,
        ]);

        $res->assertStatus(502)
            ->assertJson([
                'success' => false,
            ])
            ->assertJsonMissingPath('otp');

        $member->refresh();
        $this->assertNull($member->otp);
        $this->assertNull($member->otp_expire);
    }

    public function test_send_otp_preserves_account_status_guards_without_calling_meta(): void
    {
        Http::fake();

        $unknownPhone = '91' . random_int(6000000000, 9999999999);
        $this->postJson('/api/auth/send-otp', [
            'phone' => $unknownPhone,
        ])->assertStatus(404);

        $pendingPhone = '92' . random_int(10000000, 99999999);
        $this->createMember($pendingPhone, Member::STATUS_PENDING);
        $this->postJson('/api/auth/send-otp', [
            'phone' => $pendingPhone,
        ])->assertStatus(403)->assertJson(['error_code' => 'PENDING_APPROVAL']);

        $rejectedPhone = '93' . random_int(10000000, 99999999);
        $this->createMember($rejectedPhone, Member::STATUS_REJECTED);
        $this->postJson('/api/auth/send-otp', [
            'phone' => $rejectedPhone,
        ])->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_verify_otp_rejects_wrong_and_expired_codes(): void
    {
        $phone = '89' . random_int(10000000, 99999999);
        $member = $this->createMember($phone);
        $member->forceFill([
            'otp' => '654321',
            'otp_expire' => now()->addMinutes(5),
        ])->save();

        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'otp' => '000000',
        ])->assertStatus(422);

        $member->forceFill([
            'otp_expire' => now()->subMinute(),
        ])->save();

        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'otp' => '654321',
        ])->assertStatus(422);
    }

    public function test_register_endpoint_does_not_call_whatsapp_meta_send_api(): void
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "Reg Co {$suffix}",
            'status' => 'active',
        ]);
        SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => "SA {$suffix}",
            'email' => "sa-reg-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        Http::fake();

        $phone = '74' . random_int(10000000, 99999999);
        $this->postJson('/api/auth/register', [
            'name' => "Reg Member {$suffix}",
            'phone' => $phone,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'terms_agreed' => 1,
        ])->assertStatus(201);

        Http::assertNothingSent();
    }

    public function test_send_otp_logs_error_when_whatsapp_config_is_missing_or_meta_fails(): void
    {
        $phone = '77' . random_int(10000000, 99999999);
        $member = $this->createMember($phone);

        Config::set('services.whatsapp.token', '');

        Log::spy();

        $this->postJson('/api/auth/send-otp', [
            'phone' => $phone,
        ])->assertStatus(502)
            ->assertJson([
                'success' => false,
                'message' => 'Unable to send OTP via WhatsApp right now. Please try again later.',
            ]);

        Log::shouldHaveReceived('error')->atLeast()->once();

        $member->refresh();
        $this->assertNull($member->otp);
        $this->assertNull($member->otp_expire);
    }
}
