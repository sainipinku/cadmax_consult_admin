<?php

namespace App\Observers\Notifications;

use App\Models\ConstructionDocument;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class ConstructionDocumentObserver
{
    public function created(ConstructionDocument $document): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        app(SurveyNotificationCoordinator::class)->notifyNewDocumentUploaded($document);
    }
}
