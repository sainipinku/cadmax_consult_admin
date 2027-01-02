<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActionTypeEnum;
use App\Exceptions\WhatsAppSendException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForgotPasswordOtpRequest;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\FcmTokenService;
use App\Services\WhatsAppOtpService;
use App\Support\IndianPhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /**
     * Register New Member
     *
     * Registers a new construction team member or contractor into the system. The account is created in a pending state until approved by a super admin.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'unique:members,phone'],
            'email' => ['nullable', 'email', 'max:255', 'unique:members,email'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(6)],
            'password_confirmation' => ['required', 'string', 'min:6'],
            'terms_agreed' => ['required', 'boolean', 'in:1'],
            'alternate_number' => ['nullable', 'string', 'max:20'],
            'aadhaar_number' => ['nullable', 'string', 'max:20', 'unique:employees,aadhaar_number'],
            'pan_number' => ['nullable', 'string', 'max:20', 'unique:employees,pan_number'],
        ]);

        $creatorId = SuperAdmin::query()->value('id');
        if (! $creatorId) {
            return response()->json([
                'success' => false,
                'message' => 'Super admin not configured. System setup incomplete.',
            ], 500);
        }

        $usernameBase = 'user' . preg_replace('/\D+/', '', $validated['phone']);
        $username = $this->makeUnique('members', 'username', substr($usernameBase, 0, 20));

        $slugBase = 'member-' . preg_replace('/\D+/', '', $validated['phone']);
        $slug = $this->makeUnique('members', 'slug', Str::slug($slugBase));

        $member = null;
        $employee = null;

        DB::transaction(function () use ($validated, $creatorId, $username, $slug, $request, &$member, &$employee) {
            $member = Member::create([
                'uuid' => (string) Str::uuid(),
                'created_by' => $creatorId,
                'name' => $validated['name'],
                'username' => $username,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'],
                'company_name' => $validated['company_name'] ?? null,
                'state' => $validated['state'] ?? null,
                'city' => $validated['city'] ?? null,
                'password' => Hash::make($validated['password']),
                'status' => Member::STATUS_PENDING,
                'registration_source' => $request->isJson() || $request->wantsJson() || $request->header('X-Mobile-App')
                    ? 'mobile_api'
                    : 'web',
                'roles' => [],
                'departments' => [],
                'designation' => [],
                'slug' => $slug,
            ]);

            $employee = Employee::create([
                'member_id' => $member->id,
                'alternate_number' => $validated['alternate_number'] ?? null,
                'aadhaar_number' => $validated['aadhaar_number'] ?? null,
                'pan_number' => $validated['pan_number'] ?? null,
            ]);
        });

        $this->issueOtp($member);

        $payload = [
            'success' => true,
            'message' => 'Registration submitted successfully. Your account is pending admin approval.',
            'member_id' => $member->id,
            'member_uuid' => $member->uuid,
            'employee_id' => $employee->employee_id,
            'employee_uuid' => $employee->uuid,
            'status' => 'pending_approval',
            'status_text' => 'Pending Admin Approval',
            'estimated_time' => 'Typically within 24-48 hours',
        ];

        if (config('app.debug')) {
            $payload['otp'] = $member->otp;
            $payload['otp_expire_at'] = optional($member->otp_expire)->toISOString();
        }

        return response()->json($payload, 201);
    }

    /**
     * Check Registration & Approval Status
     *
     * Inquires whether a registered member account is pending approval, approved, or rejected based on phone number.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function registrationStatus(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $member = Member::query()->with('employee')->where('phone', $validated['phone'])->first();

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'No registration found for this phone number.',
                'registered' => false,
            ], 404);
        }

        $statusMap = [
            Member::STATUS_PENDING => [
                'key' => 'pending_approval',
                'text' => 'Pending Admin Approval',
                'description' => 'Your account is awaiting review by our admin team.',
                'can_login' => false,
            ],
            Member::STATUS_ACTIVE => [
                'key' => 'approved',
                'text' => 'Account Approved',
                'description' => $member->approved_at
                    ? 'Your account was approved on ' . optional($member->approved_at)->format('M d, Y') . '.'
                    : 'Your account is active and ready to use.',
                'can_login' => true,
                'has_roles' => !empty($member->roles),
                'role_names' => $member->role_names,
            ],
            Member::STATUS_REJECTED => [
                'key' => 'rejected',
                'text' => 'Registration Rejected',
                'description' => $member->approval_remark
                    ? 'Reason: ' . $member->approval_remark
                    : 'Unfortunately, your registration was not approved.',
                'can_login' => false,
            ],
        ];

        $statusInfo = $statusMap[$member->status] ?? $statusMap[Member::STATUS_PENDING];

        return response()->json([
            'success' => true,
            'registered' => true,
            'member' => [
                'uuid' => $member->uuid,
                'name' => $member->name,
                'phone' => $member->phone,
                'email' => $member->email,
                'company_name' => $member->company_name,
                'state' => $member->state,
                'city' => $member->city,
                'employee_id' => $member->employee?->employee_id,
                'alternate_number' => $member->employee?->alternate_number,
                'aadhaar_number' => $member->employee?->aadhaar_number,
                'pan_number' => $member->employee?->pan_number,
            ],
            'approval' => $statusInfo + [
                'code' => (int) $member->status,
                'registered_at' => optional($member->created_at)->toISOString(),
                'approved_at' => optional($member->approved_at)->toISOString(),
                'rejected_at' => optional($member->rejected_at)->toISOString(),
                'approval_remark' => $member->approval_remark,
            ],
        ]);
    }

    /**
     * Member Login (Password-based)
     *
     * Authenticates an approved member using phone, email, or username along with their password, returning a Sanctum Bearer token and member profile.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request, FcmTokenService $fcmTokens)
    {
        $validated = $request->validate([
            'identifier' => ['required_without:phone', 'nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
            'fcm_token' => ['nullable', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:255'],
        ]);

        $identifier = $this->extractMemberLookupCandidate($validated);
        $member = $this->findMemberByLookupValue($identifier);

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 422);
        }

        if ($member->isPending()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is pending admin approval. You will be notified once approved.',
                'error_code' => 'PENDING_APPROVAL',
                'can_check_status' => true,
            ], 403);
        }

        if ($member->isRejected()) {
            return response()->json([
                'success' => false,
                'message' => 'Your registration was not approved.' . ($member->approval_remark ? " Reason: {$member->approval_remark}" : ''),
                'error_code' => 'ACCOUNT_REJECTED',
            ], 403);
        }

        if (! $member->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is inactive. Please contact admin.',
                'error_code' => 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        $activeEvaluation = app(\App\Services\Auth\AccountActiveStatusService::class)->evaluate($member);
        if (! $activeEvaluation['active']) {
            return response()->json([
                'success' => false,
                'message' => $activeEvaluation['reason'],
                'error_code' => $activeEvaluation['code'] ?? 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        if ($member->is_calling_team) {
            return response()->json([
                'success' => false,
                'message' => 'Use the calling team portal to access your account.',
            ], 403);
        }

        $roles = is_array($member->roles) ? $member->roles : [];
        if (empty($roles)) {
            return response()->json([
                'success' => false,
                'message' => 'No role assigned. Please contact admin to assign your construction role (Driver, Surveyor, Draftsman, Supervisor).',
                'error_code' => 'NO_ROLE_ASSIGNED',
            ], 403);
        }

        if (! Hash::check($validated['password'], $member->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 422);
        }

        $tokenName = $validated['device_name'] ?? ($request->userAgent() ?: 'api-token');
        $member->tokens()->where('name', $tokenName)->delete();

        $token = $member->createToken($tokenName)->plainTextToken;

        if (! empty($validated['fcm_token'])) {
            $fcmTokens->registerForMember($member, $validated['fcm_token'], $validated['device_id'] ?? null);
        }

        ActivityLog::create([
            'user_id'     => $member->id,
            'user_role'   => 'doer',
            'action_type' => ActionTypeEnum::LOGIN,
            'description' => 'Member logged in via API (' . $tokenName . ')',
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'action_time' => now(),
        ]);

        try {
            app(\App\Services\Notifications\LifecycleAndSystemNotificationCoordinator::class)
                ->notifyNewLogin($member, (string) $tokenName);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'token' => $token,
            'token_type' => 'Bearer',
            'member' => $member->loadMissing(['employee', 'fcm_token']),
            'role_names' => $member->role_names,
            'department_names' => $member->department_names,
            'designation_names' => $member->designation_names,
            'must_change_password' => (bool) $member->must_change_password,
        ]);
    }

    /**
     * Send OTP for Member Authentication
     *
     * Issues a random 6-digit One-Time Password (OTP) and delivers it to the member's Indian mobile number via Meta WhatsApp Cloud API.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function sendOtp(Request $request, WhatsAppOtpService $whatsAppOtpService)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $resolved = $this->resolveIndianPhoneMember($validated['phone']);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }

        $member = $resolved['member'];
        $whatsappPhone = $resolved['normalized']['whatsapp'];

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'No account found for this phone number.',
            ], 404);
        }

        if ($member->isPending()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is pending admin approval. OTP login is not available until approved.',
                'error_code' => 'PENDING_APPROVAL',
            ], 403);
        }

        if ($member->isRejected()) {
            return response()->json([
                'success' => false,
                'message' => 'Your registration was not approved.',
            ], 403);
        }

        if (! $member->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Account is not active.',
                'error_code' => 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        $otpActiveEvaluation = app(\App\Services\Auth\AccountActiveStatusService::class)->evaluate($member);
        if (! $otpActiveEvaluation['active']) {
            return response()->json([
                'success' => false,
                'message' => $otpActiveEvaluation['reason'],
                'error_code' => $otpActiveEvaluation['code'] ?? 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        $otp = $this->generateSixDigitOtp();
        $member->forceFill([
            'otp' => $otp,
            'otp_expire' => now()->addMinutes(5),
        ])->save();

        if ($failedResponse = $this->dispatchOtpViaWhatsApp($member, $whatsappPhone, $otp, $whatsAppOtpService)) {
            return $failedResponse;
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP sent successfully on WhatsApp.',
            'expires_in' => 300,
        ]);
    }

    /**
     * Dispatch a generated OTP via WhatsApp and log delivery failures without exposing OTP secrets.
     *
     * @param array<string, mixed> $clearAttributes
     */
    protected function dispatchOtpViaWhatsApp(
        Member $member,
        string $whatsappPhone,
        string $otp,
        WhatsAppOtpService $whatsAppOtpService,
        string $logPrefix = 'auth.send_otp',
        array $clearAttributes = ['otp' => null, 'otp_expire' => null]
    ): ?\Illuminate\Http\JsonResponse {
        try {
            $whatsAppOtpService->sendOtp($whatsappPhone, $otp);

            return null;
        } catch (WhatsAppSendException $e) {
            return $this->failWhatsAppOtpDelivery($member, "{$logPrefix}.whatsapp_failed", [
                'member_id' => $member->id,
                'phone_masked' => $this->maskPhone($whatsappPhone),
                'http_status' => $e->httpStatus(),
                'meta_code' => $e->metaCode(),
                'fbtrace_id' => $e->fbTraceId(),
                'error' => $e->getMessage(),
                'error_details' => $e->errorDetails(),
                'reason' => $e->reason(),
            ], $clearAttributes);
        } catch (\Throwable $e) {
            return $this->failWhatsAppOtpDelivery($member, "{$logPrefix}.unexpected_error", [
                'member_id' => $member->id,
                'phone_masked' => $this->maskPhone($whatsappPhone),
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ], $clearAttributes);
        }
    }

    /**
     * Log OTP delivery failure, clear the pending OTP from the member record, and return HTTP 502.
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $clearAttributes
     */
    private function failWhatsAppOtpDelivery(
        Member $member,
        string $event,
        array $context,
        array $clearAttributes = ['otp' => null, 'otp_expire' => null]
    ): \Illuminate\Http\JsonResponse {
        Log::error($event, $context);

        $member->forceFill($clearAttributes)->save();

        return response()->json([
            'success' => false,
            'message' => 'Unable to send OTP via WhatsApp right now. Please try again later.',
        ], 502);
    }

    private function maskPhone(string $phone): string
    {
        return IndianPhoneNormalizer::mask($phone);
    }

    /**
     * Verify OTP & Login
     *
     * Verifies the 6-digit OTP received by the member and generates a Sanctum Bearer access token upon success.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyOtp(Request $request, FcmTokenService $fcmTokens)
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'otp' => ['required', 'string', 'max:10'],
            'device_name' => ['nullable', 'string', 'max:255'],
            'fcm_token' => ['nullable', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:255'],
        ]);

        $resolved = $this->resolveIndianPhoneMember($validated['phone']);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }

        $member = $resolved['member'];

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'No account found for this phone number.',
            ], 404);
        }

        $verifyStatus = app(\App\Services\Auth\AccountActiveStatusService::class)->evaluate($member);
        if (! $verifyStatus['active']) {
            return response()->json([
                'success' => false,
                'message' => $verifyStatus['reason'],
                'error_code' => $verifyStatus['code'] ?? 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        if (! $member->otp || ! $member->otp_expire || $member->otp_expire->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'OTP expired. Please request a new OTP.',
            ], 422);
        }

        if (! hash_equals((string) $member->otp, trim((string) $validated['otp']))) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP.',
            ], 422);
        }

        $member->forceFill([
            'otp' => null,
            'otp_expire' => null,
            'phone_verify_at' => now(),
        ])->save();

        $tokenName = $validated['device_name'] ?? ($request->userAgent() ?: 'api-token');
        $token = $member->createToken($tokenName)->plainTextToken;

        if (! empty($validated['fcm_token'])) {
            $fcmTokens->registerForMember($member, $validated['fcm_token'], $validated['device_id'] ?? null);
        }

        ActivityLog::create([
            'user_id'     => $member->id,
            'user_role'   => 'doer',
            'action_type' => ActionTypeEnum::LOGIN,
            'description' => 'Member logged in via OTP verification (' . $tokenName . ')',
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'action_time' => now(),
        ]);

        try {
            app(\App\Services\Notifications\LifecycleAndSystemNotificationCoordinator::class)
                ->notifyNewLogin($member, (string) $tokenName);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP verified successfully.',
            'token' => $token,
            'token_type' => 'Bearer',
            'member' => $member->loadMissing(['employee', 'fcm_token']),
            'role_names' => $member->role_names,
        ]);
    }

    /**
     * Normalize an Indian phone input and look up the matching member across stored phone formats.
     *
     * @return array{normalized: array{whatsapp: string, local: string, candidates: array<int, string>}, member: ?Member}|\Illuminate\Http\JsonResponse
     */
    private function resolveIndianPhoneMember(string $rawPhone): array|\Illuminate\Http\JsonResponse
    {
        $normalized = IndianPhoneNormalizer::tryNormalize($rawPhone);
        if (! $normalized) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => [
                    'phone' => ['Please enter a valid 10-digit Indian mobile number (with or without +91).'],
                ],
            ], 422);
        }

        return [
            'normalized' => $normalized,
            'member' => Member::query()
                ->whereIn('phone', $normalized['candidates'])
                ->first(),
        ];
    }

    /**
     * Request Password Reset OTP
     *
     * Initiates the forgot-password flow by generating a random 6-digit `reset_otp` with a 5-minute expiration window and sending it to the member's WhatsApp number via Meta Cloud API.
     *
     * @tags Authentication
     * @param ForgotPasswordOtpRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgotPassword(ForgotPasswordOtpRequest $request, WhatsAppOtpService $whatsAppOtpService)
    {
        return $this->sendResetOtpResponse(
            $request->validated(),
            'Password reset OTP sent successfully on WhatsApp.',
            $whatsAppOtpService
        );
    }

    /**
     * Resend Password Reset OTP
     *
     * Generates a fresh 6-digit `reset_otp`, resets the 5-minute expiration timer, and re-sends it via WhatsApp Cloud API.
     *
     * @tags Authentication
     * @param ForgotPasswordOtpRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resendResetOtp(ForgotPasswordOtpRequest $request, WhatsAppOtpService $whatsAppOtpService)
    {
        return $this->sendResetOtpResponse(
            $request->validated(),
            'Password reset OTP resent successfully on WhatsApp.',
            $whatsAppOtpService
        );
    }

    /**
     * Verify Password Reset OTP
     *
     * Validates the submitted `reset_otp` (`otp`) against the stored value within the 5-minute expiry window and returns a short-lived `reset_token` to authorize password reset.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyResetOtp(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required_without_all:email,phone', 'nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'otp' => ['required_without:reset_otp', 'nullable', 'string', 'max:10'],
            'reset_otp' => ['nullable', 'string', 'max:10'],
        ]);

        $resolved = $this->resolveResetMemberFromValidated($validated);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }
        $member = $resolved;

        if (! $member->reset_otp || ! $member->reset_otp_expires_at || $member->reset_otp_expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'Reset OTP expired. Please request a new OTP.',
            ], 422);
        }

        $submittedOtp = (string) ($validated['otp'] ?? $validated['reset_otp'] ?? '');
        if (! hash_equals((string) $member->reset_otp, $submittedOtp)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid reset OTP.',
            ], 422);
        }

        $resetToken = Str::random(64);
        $member->forceFill([
            'reset_otp' => null,
            'reset_otp_expires_at' => null,
            'reset_otp_verified_at' => now(),
            'reset_password_token' => $resetToken,
            'reset_password_token_expires_at' => now()->addMinutes(10),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Reset OTP verified successfully.',
            'reset_token' => $resetToken,
            'expires_in_seconds' => 600,
        ]);
    }

    /**
     * Reset Password (After OTP Verification)
     *
     * Sets a new password for a member whose reset OTP was verified. Requires `new_password` and matching `new_password_confirmation`.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required_without_all:email,phone', 'nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'reset_token' => ['nullable', 'string', 'max:255'],
            'new_password' => ['required', 'string', 'confirmed', Password::min(6)],
            'new_password_confirmation' => ['required', 'string', 'min:6'],
        ]);

        $resolved = $this->resolveResetMemberFromValidated($validated);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }
        $member = $resolved;

        $isVerifiedWindowValid = $member->reset_otp_verified_at !== null
            && $member->reset_otp_verified_at->greaterThanOrEqualTo(now()->subMinutes(10));

        if (! $isVerifiedWindowValid) {
            return response()->json([
                'success' => false,
                'message' => 'Reset OTP has not been verified or verification has expired.',
            ], 422);
        }

        if (! empty($validated['reset_token'])) {
            $tokenValid = $member->reset_password_token
                && $member->reset_password_token_expires_at
                && ! $member->reset_password_token_expires_at->isPast()
                && hash_equals((string) $member->reset_password_token, (string) $validated['reset_token']);

            if (! $tokenValid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired reset token.',
                ], 422);
            }
        }

        $member->forceFill([
            'password' => Hash::make($validated['new_password']),
            'must_change_password' => false,
            'reset_otp' => null,
            'reset_otp_expires_at' => null,
            'reset_otp_verified_at' => null,
            'reset_password_token' => null,
            'reset_password_token_expires_at' => null,
        ])->save();

        // Invalidate old Sanctum tokens so leaked credentials cannot persist across password resets
        $member->tokens()->delete();

        ActivityLog::create([
            'user_id'     => $member->id,
            'user_role'   => 'doer',
            'action_type' => ActionTypeEnum::LOGIN,
            'description' => 'Member reset password via Forgot Password OTP API',
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'action_time' => now(),
        ]);

        try {
            app(\App\Services\Notifications\LifecycleAndSystemNotificationCoordinator::class)
                ->notifyPasswordChanged($member);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. You can now log in with your new password.',
        ]);
    }

    /**
     * Get Authenticated Member Profile
     *
     * Returns the currently authenticated member's details, roles, employee ID, and approval status.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function me(Request $request)
    {
        $member = $request->user();
        $member->loadMissing(['employee', 'fcm_token', 'approver:id,name']);

        return response()->json([
            'success' => true,
            'member' => $member,
            'employee_id' => $member->employee_code,
            'roles' => $member->roles,
            'assigned_roles' => $member->assigned_roles,
            'assigned_role_names' => $member->assigned_role_names,
            'role_names' => $member->role_names,
            'department_names' => $member->department_names,
            'designation_names' => $member->designation_names,
            'status_info' => [
                'code' => (int) $member->status,
                'text' => match((int) $member->status) {
                    Member::STATUS_PENDING => 'Pending Approval',
                    Member::STATUS_ACTIVE => 'Active',
                    Member::STATUS_REJECTED => 'Rejected',
                    default => 'Unknown',
                },
            ],
        ]);
    }

    /**
     * Logout Member
     *
     * Revokes the current Sanctum Bearer access token and logs the activity.
     *
     * @tags Authentication
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request, FcmTokenService $fcmTokens)
    {
        $validated = $request->validate([
            'fcm_token' => ['nullable', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:255'],
            'all_devices' => ['nullable', 'boolean'],
        ]);

        $member = $request->user();
        $token = $member?->currentAccessToken();

        if ($token) {
            $tokenName = $token->name ?? ($request->userAgent() ?: 'api-token');

            if ($member instanceof Member) {
                $this->recordLogoutActivity($member, (string) $tokenName, $request);
            }

            if (method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        if ($member instanceof Member) {
            $hasExplicitTarget = ! empty($validated['fcm_token']) || ! empty($validated['device_id']);
            $allDevices = (bool) ($validated['all_devices'] ?? false);

            if (! $allDevices && ! $hasExplicitTarget && ! $member->tokens()->exists()) {
                $allDevices = true;
            }

            $fcmTokens->removeForMember(
                $member,
                $validated['fcm_token'] ?? null,
                $validated['device_id'] ?? null,
                $allDevices
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    protected function recordLogoutActivity(Member $member, string $tokenName, Request $request): void
    {
        ActivityLog::create([
            'user_id' => $member->id,
            'user_role' => 'doer',
            'action_type' => ActionTypeEnum::LOGOUT,
            'description' => 'Member logged out from API (' . $tokenName . ')',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'action_time' => now(),
        ]);
    }

    private function sendResetOtpResponse(
        array $validated,
        string $successMessage,
        WhatsAppOtpService $whatsAppOtpService
    ): \Illuminate\Http\JsonResponse {
        $resolved = $this->resolveResetMemberFromValidated($validated);
        if ($resolved instanceof \Illuminate\Http\JsonResponse) {
            return $resolved;
        }
        $member = $resolved;

        $normalizedPhone = IndianPhoneNormalizer::tryNormalize($member->phone);
        if (! $normalizedPhone) {
            return response()->json([
                'success' => false,
                'message' => 'Your account does not have a valid 10-digit Indian mobile number for WhatsApp OTP delivery.',
                'error_code' => 'INVALID_MEMBER_PHONE',
            ], 422);
        }

        $otp = $this->generateSixDigitOtp();
        $expiresAt = now()->addMinutes(5);
        $member->forceFill([
            'reset_otp' => $otp,
            'reset_otp_expires_at' => $expiresAt,
            'reset_otp_verified_at' => null,
            'reset_password_token' => null,
            'reset_password_token_expires_at' => null,
        ])->save();

        if ($failedResponse = $this->dispatchOtpViaWhatsApp(
            $member,
            $normalizedPhone['whatsapp'],
            $otp,
            $whatsAppOtpService,
            'auth.forgot_password',
            [
                'reset_otp' => null,
                'reset_otp_expires_at' => null,
            ]
        )) {
            return $failedResponse;
        }

        return response()->json([
            'success' => true,
            'message' => $successMessage,
            'otp_expires_at' => $expiresAt->toISOString(),
            'expires_in_seconds' => 300,
            'expires_in' => 300,
        ]);
    }

    private function generateSixDigitOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    protected function extractMemberLookupCandidate(array $validated): string
    {
        $identifier = trim((string) ($validated['identifier'] ?? ''));
        $email = trim((string) ($validated['email'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));

        $fallback = $email !== '' ? $email : $phone;
        $placeholderValues = ['string', 'number', 'phone', 'email', 'username'];

        if ($identifier === '' || ($fallback !== '' && in_array(strtolower($identifier), $placeholderValues, true))) {
            return $fallback;
        }

        return $identifier;
    }

    protected function extractResetLookupCandidate(array $validated): string
    {
        return $this->extractMemberLookupCandidate($validated);
    }

    private function findMemberByLookupValue(string $identifier): ?Member
    {
        if ($identifier === '') {
            return null;
        }

        $normalized = IndianPhoneNormalizer::tryNormalize($identifier);

        return Member::query()
            ->where(function ($q) use ($identifier, $normalized) {
                $q->where('email', $identifier)
                    ->orWhere('phone', $identifier)
                    ->orWhere('username', $identifier);

                if ($normalized !== null) {
                    $q->orWhereIn('phone', $normalized['candidates']);
                }
            })
            ->first();
    }

    private function resolveResetMemberFromValidated(array $validated): Member|\Illuminate\Http\JsonResponse
    {
        $member = $this->findMemberByLookupValue($this->extractResetLookupCandidate($validated));

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'No account found for the provided email, phone, or username.',
            ], 404);
        }

        if ($member->isPending()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is pending admin approval.',
                'error_code' => 'PENDING_APPROVAL',
            ], 403);
        }

        if ($member->isRejected()) {
            return response()->json([
                'success' => false,
                'message' => 'Your registration was not approved.',
                'error_code' => 'ACCOUNT_REJECTED',
            ], 403);
        }

        if (! $member->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is inactive. Please contact admin.',
                'error_code' => 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        $activeEvaluation = app(\App\Services\Auth\AccountActiveStatusService::class)->evaluate($member);
        if (! $activeEvaluation['active']) {
            return response()->json([
                'success' => false,
                'message' => $activeEvaluation['reason'],
                'error_code' => $activeEvaluation['code'] ?? 'ACCOUNT_DEACTIVATED',
            ], 403);
        }

        return $member;
    }

    private function issueOtp(Member $member): void
    {
        $otp = config('app.debug') ? '123456' : (string) random_int(100000, 999999);
        $member->forceFill([
            'otp' => $otp,
            'otp_expire' => now()->addMinutes(5),
        ])->save();
    }

    private function makeUnique(string $table, string $column, string $base): string
    {
        $value = $base;
        $i = 1;

        while (\Illuminate\Support\Facades\DB::table($table)->where($column, $value)->exists()) {
            $suffix = (string) $i;
            $value = substr($base, 0, max(0, 255 - strlen($suffix) - 1)) . '-' . $suffix;
            $i++;
        }

        return $value;
    }
}
