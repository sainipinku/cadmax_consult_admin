<?php

return [
    /*
     * Delivery mode for Push (FCM) and Email jobs dispatched by NotificationDispatcherService:
     * - 'after_response' (default): executes in-process after the HTTP response finishes
     *   (same resilient behavior as TaskAssignmentNotificationService; works without a queue worker).
     * - 'queue': pushes jobs to the configured Laravel queue worker (requires `php artisan queue:work`).
     * - 'sync': executes immediately during the request after DB commit.
     */
    'dispatch_mode' => env('NOTIFICATION_DISPATCH_MODE', 'after_response'),
];
