<?php

namespace Tests\Unit;

use Tests\TestCase;

class MemberTaskDeduplicationUnitTest extends TestCase
{
    public function test_deduplication_prioritizes_unified_task_over_legacy_mirror(): void
    {
        $unifiedRows = [
            [
                'id' => 4,
                'task_code' => null,
                'project_id' => 10,
                'title' => 'for today tast title 10-11-26',
                'checklist_total' => 2,
                'source' => 'unified',
            ],
        ];

        $legacyRows = [
            [
                'id' => 24,
                'task_code' => 'TSK-00004',
                'project_id' => 10,
                'title' => 'for today tast title 10-11-26',
                'checklist_total' => 0,
                'source' => 'legacy',
            ],
        ];

        // Deduplication algorithm prioritizing unified
        $seenCodes = [];
        $seenTitleProject = [];
        $merged = collect();

        // 1. Process UNIFIED first
        foreach ($unifiedRows as $t) {
            $rawCode = !empty($t['task_code']) ? strtolower(trim((string) $t['task_code'])) : null;
            $computedCode = strtolower('tsk-' . str_pad((string) $t['id'], 5, '0', STR_PAD_LEFT));
            if ($rawCode) {
                $seenCodes[$rawCode] = true;
            }
            $seenCodes[$computedCode] = true;

            $key = ($t['project_id'] ?? 0) . ':' . trim(strtolower((string) ($t['title'] ?? '')));
            $seenTitleProject[$key] = true;

            $merged->push($t);
        }

        // 2. Process LEGACY second
        foreach ($legacyRows as $t) {
            $rawCode = !empty($t['task_code']) ? strtolower(trim((string) $t['task_code'])) : null;
            $computedCode = strtolower('tsk-' . str_pad((string) $t['id'], 5, '0', STR_PAD_LEFT));
            $isSeenCode = ($rawCode && isset($seenCodes[$rawCode])) || isset($seenCodes[$computedCode]);

            $key = ($t['project_id'] ?? 0) . ':' . trim(strtolower((string) ($t['title'] ?? '')));
            $isSeenTitleProject = isset($seenTitleProject[$key]);

            if ($isSeenCode || $isSeenTitleProject) {
                continue;
            }

            $merged->push($t);
        }

        // Must only contain 1 task
        $this->assertCount(1, $merged);

        // The kept task must be unified id 4 with 2 checklists
        $kept = $merged->first();
        $this->assertSame(4, $kept['id']);
        $this->assertSame('unified', $kept['source']);
        $this->assertSame(2, $kept['checklist_total']);
    }

    public function test_legacy_only_task_is_preserved_when_no_unified_equivalent(): void
    {
        $unifiedRows = [
            [
                'id' => 4,
                'task_code' => 'TSK-00004',
                'project_id' => 10,
                'title' => 'Unified Task',
                'source' => 'unified',
            ],
        ];

        $legacyRows = [
            [
                'id' => 99,
                'task_code' => 'LEGACY-099',
                'project_id' => 10,
                'title' => 'Independent Legacy Task',
                'source' => 'legacy',
            ],
        ];

        $seenCodes = [];
        $seenTitleProject = [];
        $merged = collect();

        foreach ($unifiedRows as $t) {
            $rawCode = !empty($t['task_code']) ? strtolower(trim((string) $t['task_code'])) : null;
            $computedCode = strtolower('tsk-' . str_pad((string) $t['id'], 5, '0', STR_PAD_LEFT));
            if ($rawCode) {
                $seenCodes[$rawCode] = true;
            }
            $seenCodes[$computedCode] = true;

            $key = ($t['project_id'] ?? 0) . ':' . trim(strtolower((string) ($t['title'] ?? '')));
            $seenTitleProject[$key] = true;

            $merged->push($t);
        }

        foreach ($legacyRows as $t) {
            $rawCode = !empty($t['task_code']) ? strtolower(trim((string) $t['task_code'])) : null;
            $computedCode = strtolower('tsk-' . str_pad((string) $t['id'], 5, '0', STR_PAD_LEFT));
            $isSeenCode = ($rawCode && isset($seenCodes[$rawCode])) || isset($seenCodes[$computedCode]);

            $key = ($t['project_id'] ?? 0) . ':' . trim(strtolower((string) ($t['title'] ?? '')));
            $isSeenTitleProject = isset($seenTitleProject[$key]);

            if ($isSeenCode || $isSeenTitleProject) {
                continue;
            }

            $merged->push($t);
        }

        $this->assertCount(2, $merged);
        $this->assertEquals([4, 99], $merged->pluck('id')->all());
    }

    public function test_controller_deduplication_preserves_distinct_tasks_sharing_numeric_ids_across_tables(): void
    {
        $controller = app(\App\Http\Controllers\Api\MemberDashboardController::class);
        $method = new \ReflectionMethod($controller, 'deduplicateUnifiedAndLegacyModels');
        $method->setAccessible(true);

        $unifiedTask = new \App\Models\Task([
            'project_id' => 13,
            'task_code' => 'TSK-00022',
            'title' => 'test soil and area',
        ]);
        $unifiedTask->id = 1;
        $unifiedTask->created_at = now();

        $legacyTask1 = new \App\Models\ExecutionTask([
            'project_id' => 13,
            'task_code' => 'EXT-00001',
            'title' => 'date 02122026 task title name',
        ]);
        $legacyTask1->id = 1; // Same numeric PK as unified Task #1, different task
        $legacyTask1->created_at = now()->subMinute();

        $legacyTask2 = new \App\Models\ExecutionTask([
            'project_id' => 13,
            'task_code' => 'EXT-00002',
            'title' => 'taask title 10122026',
        ]);
        $legacyTask2->id = 2;
        $legacyTask2->created_at = now()->subMinutes(2);

        $result = $method->invoke($controller, collect([$unifiedTask]), collect([$legacyTask1, $legacyTask2]));

        $this->assertCount(3, $result);
        $this->assertEquals(
            ['TSK-00022', 'EXT-00001', 'EXT-00002'],
            $result->pluck('task_code')->all()
        );
    }
}

