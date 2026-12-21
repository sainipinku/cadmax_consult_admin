<?php

namespace App\Services\Notifications;

use App\Models\NotificationRule;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves effective notification rules with precedence: Project -> Company -> System Defaults.
 */
class NotificationRuleService
{
    /**
     * Resolve effective rule values as an associative array.
     *
     * @return array<string, mixed>
     */
    public function resolveEffective(?int $companyId = null, ?int $projectId = null): array
    {
        $resolved = NotificationRule::DEFAULTS;

        if ($projectId && ! $companyId && Schema::hasTable('construction_projects')) {
            $project = Project::query()->select(['id', 'company_id', 'geofence_radius_meters'])->find($projectId);
            if ($project) {
                $companyId = $project->company_id ? (int) $project->company_id : null;
            }
        }

        if (Schema::hasTable('notification_rules')) {
            $globalRule = NotificationRule::query()
                ->whereNull('company_id')
                ->whereNull('project_id')
                ->first();
            if ($globalRule) {
                $resolved = $this->mergeRuleAttributes($resolved, $globalRule);
            }

            if ($companyId) {
                $companyRule = NotificationRule::query()
                    ->where('company_id', $companyId)
                    ->whereNull('project_id')
                    ->first();
                if ($companyRule) {
                    $resolved = $this->mergeRuleAttributes($resolved, $companyRule);
                }
            }

            if ($projectId) {
                $projectRule = NotificationRule::query()
                    ->where('project_id', $projectId)
                    ->first();
                if ($projectRule) {
                    $resolved = $this->mergeRuleAttributes($resolved, $projectRule);
                }
            }
        }

        if ($projectId && Schema::hasTable('construction_projects')) {
            $projectRadius = Project::query()->whereKey($projectId)->value('geofence_radius_meters');
            if (is_numeric($projectRadius) && (int) $projectRadius > 0) {
                $resolved['geofence_radius_meters'] = (int) $projectRadius;
            }
        }

        return $resolved;
    }

    /**
     * Upsert notification rules for a company (or project override).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function upsertRule(?int $companyId, ?int $projectId, array $attributes, ?Model $actor = null): NotificationRule
    {
        $allowedKeys = array_keys(NotificationRule::DEFAULTS);
        $filtered = array_intersect_key($attributes, array_flip($allowedKeys));

        if ($actor) {
            $filtered['updated_by_type'] = $actor::class;
            $filtered['updated_by_id'] = $actor->getKey();
        }

        $rule = NotificationRule::query()
            ->where('company_id', $companyId)
            ->where('project_id', $projectId)
            ->first();

        if (! $rule) {
            $base = $projectId === null
                ? NotificationRule::DEFAULTS
                : array_fill_keys($allowedKeys, null);

            $rule = NotificationRule::create(array_merge(
                $base,
                $filtered,
                ['company_id' => $companyId, 'project_id' => $projectId]
            ));
        } else {
            $rule->fill($filtered)->save();
        }

        if ($projectId && array_key_exists('geofence_radius_meters', $filtered)) {
            Project::query()->whereKey($projectId)->update([
                'geofence_radius_meters' => (int) $filtered['geofence_radius_meters'],
            ]);
        }

        return $rule->fresh();
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function mergeRuleAttributes(array $base, NotificationRule $rule): array
    {
        foreach (array_keys(NotificationRule::DEFAULTS) as $key) {
            if ($rule->{$key} !== null) {
                $base[$key] = $rule->{$key};
            }
        }

        return $base;
    }
}
