<?php

namespace App\Console\Commands;

use App\Services\Notifications\ScheduledNotificationEvaluator;
use Illuminate\Console\Command;

class EvaluateNotificationSchedulesCommand extends Command
{
    protected $signature = 'notifications:evaluate-schedules';

    protected $description = 'Evaluate scheduled notification rules (GPS timeouts, task/project deadlines, report cutoffs, approval SLAs).';

    public function handle(ScheduledNotificationEvaluator $evaluator): int
    {
        $summary = $evaluator->evaluateAll();

        $this->info('Notification schedule evaluation complete: ' . json_encode($summary));

        return self::SUCCESS;
    }
}
