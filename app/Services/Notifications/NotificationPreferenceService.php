<?php

namespace App\Services\Notifications;

use App\Models\Member;
use App\Models\MemberNotificationPreference;
use App\Models\SuperAdmin;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluates and updates per-recipient notification preferences while enforcing policy-locked alerts.
 */
class NotificationPreferenceService
{
    /**
     * Resolve effective channel preferences for a specific recipient and event.
     *
     * @return array{push: bool, in_app: bool, email: bool, policy_locked: bool}
     */
    public function resolveChannelsForRecipient(Model $recipient, string $eventKey, ?bool $ruleEmailEnabled = null): array
    {
        $event = NotificationEventCatalog::get($eventKey);
        $policyLocked = NotificationEventCatalog::isPolicyLocked($eventKey);

        $defaultPush = (bool) ($event['default_push'] ?? true);
        $defaultInApp = (bool) ($event['default_in_app'] ?? true);
        $defaultEmail = $ruleEmailEnabled !== null
            ? $ruleEmailEnabled
            : (bool) ($event['default_email'] ?? false);

        if ($policyLocked) {
            return [
                'push' => $defaultPush,
                'in_app' => true,
                'email' => $defaultEmail,
                'policy_locked' => true,
            ];
        }

        if (! Schema::hasTable('member_notification_preferences')) {
            return [
                'push' => $defaultPush,
                'in_app' => $defaultInApp,
                'email' => $defaultEmail,
                'policy_locked' => false,
            ];
        }

        $recipientModel = $this->resolveRecipientModelKey($recipient);
        $recipientId = (int) $recipient->getKey();
        $category = $event['category'] ?? null;

        $eventPref = MemberNotificationPreference::query()
            ->where('recipient_model', $recipientModel)
            ->where('recipient_id', $recipientId)
            ->where('event_key', $eventKey)
            ->first();

        $categoryPref = $category
            ? MemberNotificationPreference::query()
                ->where('recipient_model', $recipientModel)
                ->where('recipient_id', $recipientId)
                ->where('category', $category)
                ->whereNull('event_key')
                ->first()
            : null;

        $effectivePref = $eventPref ?? $categoryPref;

        return [
            'push' => $effectivePref ? (bool) $effectivePref->push_enabled : $defaultPush,
            'in_app' => $effectivePref ? (bool) $effectivePref->in_app_enabled : $defaultInApp,
            'email' => $effectivePref ? (bool) $effectivePref->email_enabled : $defaultEmail,
            'policy_locked' => false,
        ];
    }

    /**
     * Return all categories & preferences for a recipient (used by API & Web preferences UI).
     *
     * @return array<string, mixed>
     */
    public function getPreferencesPayload(Model $recipient): array
    {
        $recipientModel = $this->resolveRecipientModelKey($recipient);
        $recipientId = (int) $recipient->getKey();

        $stored = MemberNotificationPreference::query()
            ->where('recipient_model', $recipientModel)
            ->where('recipient_id', $recipientId)
            ->get();

        $categoryPrefs = [];
        foreach (NotificationEventCatalog::CATEGORIES as $catKey => $catLabel) {
            $row = $stored->first(static fn ($p) => $p->category === $catKey && $p->event_key === null);
            $categoryPrefs[] = [
                'category' => $catKey,
                'label' => $catLabel,
                'push_enabled' => $row ? (bool) $row->push_enabled : true,
                'email_enabled' => $row ? (bool) $row->email_enabled : true,
                'in_app_enabled' => $row ? (bool) $row->in_app_enabled : true,
            ];
        }

        $eventOverrides = [];
        foreach (NotificationEventCatalog::all() as $eventKey => $meta) {
            $channels = $this->resolveChannelsForRecipient($recipient, $eventKey);
            $eventOverrides[] = [
                'event_key' => $eventKey,
                'label' => $meta['label'],
                'section' => $meta['section'],
                'category' => $meta['category'],
                'priority' => $meta['priority'],
                'policy_locked' => $channels['policy_locked'],
                'push_enabled' => $channels['push'],
                'email_enabled' => $channels['email'],
                'in_app_enabled' => $channels['in_app'],
            ];
        }

        return [
            'categories' => $categoryPrefs,
            'events' => $eventOverrides,
        ];
    }

    /**
     * Update category or event preferences for a recipient, ignoring attempts to disable policy-locked events.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function updatePreferences(Model $recipient, array $items): array
    {
        $recipientModel = $this->resolveRecipientModelKey($recipient);
        $recipientId = (int) $recipient->getKey();
        $skippedLocked = [];

        foreach ($items as $item) {
            $eventKey = isset($item['event_key']) && is_string($item['event_key']) && $item['event_key'] !== ''
                ? $item['event_key']
                : null;
            $category = isset($item['category']) && is_string($item['category']) && $item['category'] !== ''
                ? $item['category']
                : null;

            if ($eventKey !== null) {
                $meta = NotificationEventCatalog::get($eventKey);
                if (! $meta) {
                    continue;
                }
                if (NotificationEventCatalog::isPolicyLocked($eventKey)) {
                    $skippedLocked[] = $eventKey;
                    continue;
                }
                $category = $meta['category'];
            } elseif ($category === null || ! array_key_exists($category, NotificationEventCatalog::CATEGORIES)) {
                continue;
            }

            $existing = MemberNotificationPreference::query()
                ->where('recipient_model', $recipientModel)
                ->where('recipient_id', $recipientId)
                ->where('category', $category)
                ->where('event_key', $eventKey)
                ->first();

            $values = [
                'push_enabled' => array_key_exists('push_enabled', $item) ? (bool) $item['push_enabled'] : true,
                'email_enabled' => array_key_exists('email_enabled', $item) ? (bool) $item['email_enabled'] : true,
                'in_app_enabled' => array_key_exists('in_app_enabled', $item) ? (bool) $item['in_app_enabled'] : true,
            ];

            if ($existing) {
                $existing->update($values);
            } else {
                MemberNotificationPreference::create(array_merge([
                    'recipient_model' => $recipientModel,
                    'recipient_id' => $recipientId,
                    'category' => $category,
                    'event_key' => $eventKey,
                ], $values));
            }
        }

        return [
            'preferences' => $this->getPreferencesPayload($recipient),
            'skipped_policy_locked' => $skippedLocked,
        ];
    }

    public function resolveRecipientModelKey(Model $recipient): string
    {
        if ($recipient instanceof SuperAdmin) {
            return 'superadmin';
        }

        if ($recipient instanceof Member) {
            return 'member';
        }

        return strtolower(class_basename($recipient));
    }
}
