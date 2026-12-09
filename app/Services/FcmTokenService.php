<?php

namespace App\Services;

use App\Models\FcmToken;
use App\Models\Member;

/**
 * Manages multi-device Firebase Cloud Messaging token registration and cleanup for members.
 */
class FcmTokenService
{
    public const GUARD_MEMBER = 'member';

    /**
     * Register or refresh an FCM device token for a member without leaking tokens across shared devices.
     */
    public function registerForMember(Member $member, string $token, ?string $deviceId = null): FcmToken
    {
        $cleanToken = trim($token);
        $cleanDeviceId = $deviceId !== null ? trim($deviceId) : null;
        if ($cleanDeviceId === '') {
            $cleanDeviceId = null;
        }

        // Prevent a shared physical device or recycled FCM token from receiving a prior account's pushes.
        FcmToken::query()
            ->where('guard', self::GUARD_MEMBER)
            ->where('user_id', '!=', $member->getKey())
            ->where(function ($query) use ($cleanToken, $cleanDeviceId) {
                $query->where('token', $cleanToken);
                if ($cleanDeviceId !== null) {
                    $query->orWhere('device_id', $cleanDeviceId);
                }
            })
            ->delete();

        $existing = FcmToken::withTrashed()
            ->where('guard', self::GUARD_MEMBER)
            ->where('user_id', $member->getKey())
            ->when(
                $cleanDeviceId !== null,
                static fn ($query) => $query->where('device_id', $cleanDeviceId),
                static fn ($query) => $query->where('token', $cleanToken)
            )
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->forceFill([
                'device_id' => $cleanDeviceId ?? $existing->device_id,
                'token' => $cleanToken,
            ])->save();

            $record = $existing;
        } else {
            $record = FcmToken::create([
                'user_id' => $member->getKey(),
                'guard' => self::GUARD_MEMBER,
                'device_id' => $cleanDeviceId,
                'token' => $cleanToken,
            ]);
        }

        $this->syncMemberColumnOnRegister($member, $cleanToken);

        return $record;
    }

    /**
     * Deactivate one device token, a device ID, or all registered member tokens.
     */
    public function removeForMember(
        Member $member,
        ?string $token = null,
        ?string $deviceId = null,
        bool $allDevices = false
    ): int {
        $cleanToken = $token !== null ? trim($token) : '';
        $cleanDeviceId = $deviceId !== null ? trim($deviceId) : '';

        if (! $allDevices && $cleanToken === '' && $cleanDeviceId === '') {
            return 0;
        }

        $query = FcmToken::query()
            ->where('guard', self::GUARD_MEMBER)
            ->where('user_id', $member->getKey());

        if (! $allDevices) {
            $query->where(function ($sub) use ($cleanToken, $cleanDeviceId) {
                if ($cleanToken !== '') {
                    $sub->orWhere('token', $cleanToken);
                }
                if ($cleanDeviceId !== '') {
                    $sub->orWhere('device_id', $cleanDeviceId);
                }
            });
        }

        $removed = (int) $query->delete();

        $this->syncMemberColumnOnRemove($member, $cleanToken, $allDevices);

        return $removed;
    }

    private function syncMemberColumnOnRegister(Member $member, string $token): void
    {
        if (! Member::hasFcmTokenColumn()) {
            return;
        }

        Member::query()
            ->where('id', '!=', $member->getKey())
            ->where('fcm_token', $token)
            ->update(['fcm_token' => null]);

        $member->forceFill(['fcm_token' => $token])->save();
    }

    private function syncMemberColumnOnRemove(Member $member, string $removedToken, bool $allDevices): void
    {
        if (! Member::hasFcmTokenColumn()) {
            return;
        }

        if ($allDevices) {
            $member->forceFill(['fcm_token' => null])->save();

            return;
        }

        $nextToken = $member->notify_tokens()
            ->whereNotNull('token')
            ->latest('id')
            ->value('token');

        $currentMemberToken = (string) ($member->getAttributes()['fcm_token'] ?? '');
        if ($nextToken === null || ($removedToken !== '' && $currentMemberToken === $removedToken)) {
            $member->forceFill(['fcm_token' => $nextToken])->save();
        }
    }
}
