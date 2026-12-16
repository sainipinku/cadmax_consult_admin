<?php

use App\Http\Controllers\Api\AdminDashboardApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientApiController;
use App\Http\Controllers\Api\CompanyApiController;
use App\Http\Controllers\Api\FcmTokenController;
use App\Http\Controllers\Api\MemberDashboardController;
use App\Http\Controllers\Api\NotificationPreferenceController;
use App\Http\Controllers\Api\Mobile\ConstructionController;
use App\Http\Controllers\Api\Member\JobController;
use App\Http\Controllers\Api\Member\NotificationController as MemberNotificationApiController;
use App\Http\Controllers\Api\Member\ProfileController;
use App\Http\Controllers\Api\Member\TaskController;
use App\Http\Controllers\Api\ProjectApiController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

/**
 * API Health & Index
 *
 * Verifies system availability and returns main API endpoint base paths.
 *
 * @tags System Health
 */
Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'API is running.',
        'version' => '2.0',
        'endpoints' => [
            'auth' => '/api/auth/*',
            'profile' => '/api/profile',
            'member_dashboard' => '/api/member/dashboard',
            'admin_dashboard' => '/api/admin/dashboard',
            'projects' => '/api/construction/projects/*',
            'companies' => '/api/construction/companies/*',
            'clients' => '/api/construction/clients/*',
        ],
    ]);
});



Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/registration-status', [AuthController::class, 'registrationStatus']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/send-otp', [AuthController::class, 'sendOtp']);
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/forgot-password/resend-otp', [AuthController::class, 'resendResetOtp']);
    Route::post('/forgot-password/verify-otp', [AuthController::class, 'verifyResetOtp']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout']);
});

Route::prefix('webhooks')->group(function () {
    Route::get('/whatsapp', [WhatsAppWebhookController::class, 'verify']);
    Route::post('/whatsapp', [WhatsAppWebhookController::class, 'handle']);
});

Route::get('/signed/documents/{document}/view', [
    App\Http\Controllers\Construction\DocumentController::class, 'view',
])
    ->middleware('signed')
    ->name('api.signed_documents.view');

Route::get('/pages/privacy-policy', [MemberDashboardController::class, 'privacyPolicy']);
Route::get('/pages/terms-and-conditions', [MemberDashboardController::class, 'termsAndConditions']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword']);
    Route::get('/profile/completion', [ProfileController::class, 'completion']);
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto']);
    Route::delete('/profile/photo', [ProfileController::class, 'removePhoto']);
    Route::get('/profile/resume', [ProfileController::class, 'resume']);
    Route::post('/profile/resume', [ProfileController::class, 'uploadResume']);
    Route::delete('/profile/resume', [ProfileController::class, 'deleteResume']);
    Route::get('/profile/resume/view', [ProfileController::class, 'viewResume']);

    Route::post('/fcm-token', [FcmTokenController::class, 'store']);
    Route::delete('/fcm-token', [FcmTokenController::class, 'destroy']);

    Route::prefix('notifications')->group(function () {
        Route::get('/', [MemberNotificationApiController::class, 'index']);
        Route::get('/categories', [MemberNotificationApiController::class, 'categories']);
        Route::get('/unread-count', [MemberNotificationApiController::class, 'unreadCount']);
        Route::get('/preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('/preferences', [NotificationPreferenceController::class, 'update']);
        Route::patch('/read-all', [MemberNotificationApiController::class, 'markAllRead']);
        Route::delete('/clear-all', [MemberNotificationApiController::class, 'clearAll']);
        Route::patch('/{notification}/read', [MemberNotificationApiController::class, 'markRead']);
        Route::patch('/{notification}/unread', [MemberNotificationApiController::class, 'markUnread']);
        Route::delete('/{notification}', [MemberNotificationApiController::class, 'destroy']);
    });

    Route::get('/jobs', [JobController::class, 'index']);
    Route::get('/jobs/{job}', [JobController::class, 'show']);
    Route::post('/jobs/{job}/apply', [JobController::class, 'apply']);
    Route::post('/jobs/{job}/save', [JobController::class, 'save']);
    Route::delete('/jobs/{job}/save', [JobController::class, 'unsave']);
    Route::get('/saved-jobs', [JobController::class, 'savedIndex']);
    Route::get('/applications', [JobController::class, 'myApplications']);
    Route::delete('/applications/{application}', [JobController::class, 'withdraw']);

    Route::get('/tasks', [TaskController::class, 'index']);
    Route::get('/tasks/{task}', [TaskController::class, 'show']);
    Route::post('/tasks/{task}/accept', [TaskController::class, 'accept']);
    Route::post('/tasks/{task}/reject', [TaskController::class, 'reject']);
    Route::post('/tasks/{task}/pause', [TaskController::class, 'pause']);
    Route::post('/tasks/{task}/resume', [TaskController::class, 'resume']);
    Route::post('/tasks/{task}/submit', [MemberDashboardController::class, 'submitTaskData']);
    Route::post('/tasks/{task}/revision-reply', [MemberDashboardController::class, 'submitRevisionReply']);
    Route::get('/tasks/{task}/notes', [TaskController::class, 'notesIndex']);
    Route::post('/tasks/{task}/notes', [TaskController::class, 'notesStore']);
    Route::delete('/notes/{note}', [TaskController::class, 'notesDestroy']);

    // Direct Attendance & GPS Location APIs (Token-based)
    Route::get('/attendance', [MemberDashboardController::class, 'myAttendance']);
    Route::post('/attendance/check-in', [MemberDashboardController::class, 'checkIn']);
    Route::post('/attendance/check-out', [MemberDashboardController::class, 'checkOut']);
    Route::post('/attendance/{attendance}/check-out', [MemberDashboardController::class, 'checkOut']);
    Route::post('/member/location', [MemberDashboardController::class, 'recordLocation'])
        ->middleware('throttle:60,1');
    Route::post('/member/track-location', [MemberDashboardController::class, 'recordLocation'])
        ->middleware('throttle:60,1');
    Route::post('/member/locations', [MemberDashboardController::class, 'recordLocation'])
        ->middleware('throttle:60,1');
    Route::post('/member/location/tracking', [App\Http\Controllers\Api\Member\LocationTelemetryController::class, 'trackingState']);
    Route::post('/member/location/status', [App\Http\Controllers\Api\Member\LocationTelemetryController::class, 'locationStatus']);
    Route::post('/uploads/failure', [App\Http\Controllers\Api\Member\DocumentNotificationController::class, 'reportUploadFailure']);
    Route::get('/app-version/latest', [App\Http\Controllers\Api\SystemNotificationTelemetryController::class, 'latestAppVersion']);

    Route::get('/vehicles/history', [MemberDashboardController::class, 'vehicleHistory']);
    Route::get('/vehicle-history', [MemberDashboardController::class, 'vehicleHistory']);
    Route::get('/equipment/history', [MemberDashboardController::class, 'equipmentHistory']);
    Route::get('/equipment-history', [MemberDashboardController::class, 'equipmentHistory']);



    
    Route::prefix('member')->name('member.')->group(function () {
        Route::get('/dashboard', [MemberDashboardController::class, 'index']);
        Route::get('/dashboard/projects', [MemberDashboardController::class, 'myProjects']);
        Route::get('/dashboard/surveys', [MemberDashboardController::class, 'mySurveys']);
        Route::get('/dashboard/tasks', [MemberDashboardController::class, 'myTasks']);
        Route::get('/dashboard/todays-tasks', [MemberDashboardController::class, 'todaysTasks']);
        Route::get('/dashboard/attendance', [MemberDashboardController::class, 'myAttendance']);
        Route::get('/dashboard/projects/{project}', [MemberDashboardController::class, 'projectDetail']);

        // Mobile App direct routes matching tabs & screens
        Route::get('/projects', [MemberDashboardController::class, 'myProjects']);
        Route::get('/tasks', [MemberDashboardController::class, 'myTasks']);
        Route::get('/todays-tasks', [MemberDashboardController::class, 'todaysTasks']);
        Route::post('/tasks', [MemberDashboardController::class, 'storeTask']);
        Route::put('/tasks/{task}', [MemberDashboardController::class, 'updateTask']);
        Route::post('/tasks/{task}/update', [MemberDashboardController::class, 'updateTask']);
        Route::post('/tasks/{task}/toggle', [MemberDashboardController::class, 'toggleTask']);
        Route::post('/tasks/{task}/status', [MemberDashboardController::class, 'updateTaskStatus']);
        Route::post('/tasks/{task}/accept', [TaskController::class, 'accept']);
        Route::post('/tasks/{task}/reject', [TaskController::class, 'reject']);
        Route::post('/tasks/{task}/pause', [TaskController::class, 'pause']);
        Route::post('/tasks/{task}/resume', [TaskController::class, 'resume']);
        Route::post('/attendance/check-in', [MemberDashboardController::class, 'checkIn']);
        Route::post('/attendance/check-out', [MemberDashboardController::class, 'checkOut']);
        Route::post('/attendance/{attendance}/check-out', [MemberDashboardController::class, 'checkOut']);
        Route::get('/notifications', [MemberDashboardController::class, 'notifications']);
        Route::post('/fcm-token', [FcmTokenController::class, 'store']);
        Route::delete('/fcm-token', [FcmTokenController::class, 'destroy']);
        Route::get('/notifications/list', [MemberNotificationApiController::class, 'index']);
        Route::get('/notifications/categories', [MemberNotificationApiController::class, 'categories']);
        Route::get('/notifications/unread-count', [MemberNotificationApiController::class, 'unreadCount']);
        Route::get('/notifications/preferences', [NotificationPreferenceController::class, 'show']);
        Route::put('/notifications/preferences', [NotificationPreferenceController::class, 'update']);
        Route::patch('/notifications/read-all', [MemberNotificationApiController::class, 'markAllRead']);
        Route::delete('/notifications/clear-all', [MemberNotificationApiController::class, 'clearAll']);
        Route::patch('/notifications/{notification}/read', [MemberNotificationApiController::class, 'markRead']);
        Route::patch('/notifications/{notification}/unread', [MemberNotificationApiController::class, 'markUnread']);
        Route::delete('/notifications/{notification}', [MemberNotificationApiController::class, 'destroy']);

        // Periodic 20-min Member Location Tracking APIs
        Route::post('/location', [MemberDashboardController::class, 'recordLocation'])
            ->middleware('throttle:60,1');
        Route::post('/track-location', [MemberDashboardController::class, 'recordLocation'])
            ->middleware('throttle:60,1');
        Route::post('/locations', [MemberDashboardController::class, 'recordLocation'])
            ->middleware('throttle:60,1');
        Route::post('/ping-location', [MemberDashboardController::class, 'recordLocation'])
            ->middleware('throttle:60,1');
        Route::post('/location/tracking', [App\Http\Controllers\Api\Member\LocationTelemetryController::class, 'trackingState']);
        Route::post('/location/status', [App\Http\Controllers\Api\Member\LocationTelemetryController::class, 'locationStatus']);
        Route::post('/uploads/failure', [App\Http\Controllers\Api\Member\DocumentNotificationController::class, 'reportUploadFailure']);
    Route::get('/app-version/latest', [App\Http\Controllers\Api\SystemNotificationTelemetryController::class, 'latestAppVersion']);

        // Type 2: Survey & Driver Duty Location Check-In & Check-Out APIs (Image 2 & 5)
        Route::get('/survey-duty/status', [MemberDashboardController::class, 'surveyDutyStatus']);
        Route::post('/survey-duty/check-in', [MemberDashboardController::class, 'surveyDutyCheckIn']);
        Route::post('/survey-duty/{visit}/check-out', [MemberDashboardController::class, 'surveyDutyCheckOut']);
        Route::post('/survey-duty/submit-data', [MemberDashboardController::class, 'submitDayData']);

        // Driver Duty & Trip Submit APIs (Images 2, 3)
        Route::get('/driver-duty/status', [MemberDashboardController::class, 'surveyDutyStatus']);
        Route::post('/driver-duty/submit-data', [MemberDashboardController::class, 'submitDriverTrip']);
        Route::post('/driver-duty/trip-status', [App\Http\Controllers\Api\Member\FleetAndTeamTelemetryController::class, 'reportTripStatus']);
        Route::post('/driver-duty/unavailability', [App\Http\Controllers\Api\Member\FleetAndTeamTelemetryController::class, 'reportDriverUnavailability']);
        Route::post('/vehicles/{vehicle}/issues', [App\Http\Controllers\Api\Member\FleetAndTeamTelemetryController::class, 'reportVehicleIssue']);
        Route::post('/leave-unavailability', [App\Http\Controllers\Api\Member\FleetAndTeamTelemetryController::class, 'submitLeaveOrUnavailability']);
        Route::post('/sync-status', [App\Http\Controllers\Api\SystemNotificationTelemetryController::class, 'reportSyncStatus']);
        Route::post('/connectivity-status', [App\Http\Controllers\Api\SystemNotificationTelemetryController::class, 'reportConnectivityStatus']);
        Route::post('/tasks/{task}/driver-trip', [MemberDashboardController::class, 'submitDriverTrip']);

        // Driver Fuel Entry & History APIs
        Route::get('/driver-duty/fuel-entries', [MemberDashboardController::class, 'driverFuelHistory']);
        Route::post('/driver-duty/fuel-entries', [MemberDashboardController::class, 'submitDriverFuel']);
        Route::get('/fuel-entries', [MemberDashboardController::class, 'driverFuelHistory']);
        Route::post('/fuel-entries', [MemberDashboardController::class, 'submitDriverFuel']);
        Route::post('/super/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'verifyFuelEntry']);
        Route::post('/admin/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'verifyFuelEntry']);

        // Vehicle & Equipment History APIs (Token based)
        Route::get('/vehicles/history', [MemberDashboardController::class, 'vehicleHistory']);
        Route::get('/vehicle-history', [MemberDashboardController::class, 'vehicleHistory']);
        Route::get('/equipment/history', [MemberDashboardController::class, 'equipmentHistory']);
        Route::get('/equipment-history', [MemberDashboardController::class, 'equipmentHistory']);

        // Task Checklist & Details APIs (Images 1, 3, 5)
        Route::get('/projects/{project}/survey-details', [MemberDashboardController::class, 'projectSurveyDetails']);
        Route::get('/tasks/{task}/details', [MemberDashboardController::class, 'taskDetails']);
        Route::post('/tasks/{task}/submit', [MemberDashboardController::class, 'submitTaskData']);
        Route::post('/tasks/{task}/revision-reply', [MemberDashboardController::class, 'submitRevisionReply']);
        Route::post('/tasks/{task}/checklists', [MemberDashboardController::class, 'storeChecklist']);
        Route::post('/checklists/{checklist}/toggle', [MemberDashboardController::class, 'toggleChecklist']);

        // Profile Tab & Options Routes (Image 6)
        Route::get('/profile', [MemberDashboardController::class, 'profileIndex']);
        Route::get('/sites', [MemberDashboardController::class, 'myProjects']);
        Route::post('/sites', [MemberDashboardController::class, 'storeSite']);
        Route::get('/attendance', [MemberDashboardController::class, 'myAttendance']);
        Route::get('/surveys', [MemberDashboardController::class, 'mySurveys']);
        Route::post('/surveys', [MemberDashboardController::class, 'storeSurvey']);
        Route::post('/account/delete', [MemberDashboardController::class, 'deleteAccount']);
    });

    Route::post('/pages/privacy-policy', [MemberDashboardController::class, 'storePrivacyPolicy']);

    Route::post('/pages/terms-and-conditions', [MemberDashboardController::class, 'storeTermsAndConditions']);

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminDashboardApiController::class, 'index']);
        Route::get('/survey-defaults', [AdminDashboardApiController::class, 'surveyDefaults']);
        Route::match(['put', 'post'], '/survey-defaults', [AdminDashboardApiController::class, 'updateSurveyDefaults']);
    });
});



Route::prefix('construction')->middleware('auth:sanctum')->group(function () {

    Route::get('/notification-rules', [App\Http\Controllers\Api\Construction\NotificationRuleApiController::class, 'show']);
    Route::put('/notification-rules', [App\Http\Controllers\Api\Construction\NotificationRuleApiController::class, 'update']);
    Route::post('/app-versions/broadcast', [App\Http\Controllers\Api\SystemNotificationTelemetryController::class, 'broadcastAppUpdate']);
    Route::post('/documents/{document}/review', [App\Http\Controllers\Api\Member\DocumentNotificationController::class, 'reviewDocument']);

    Route::prefix('companies')->group(function () {
        Route::get('/all', [CompanyApiController::class, 'all']);
        Route::get('/', [CompanyApiController::class, 'index']);
        Route::post('/', [CompanyApiController::class, 'store']);
        Route::get('/{company}', [CompanyApiController::class, 'show']);
        Route::match(['put', 'post'], '/{company}', [CompanyApiController::class, 'update']);
        Route::delete('/{company}', [CompanyApiController::class, 'destroy']);
    });

    Route::prefix('clients')->group(function () {
        Route::get('/all', [ClientApiController::class, 'all']);
        Route::get('/', [ClientApiController::class, 'index']);
        Route::post('/', [ClientApiController::class, 'store']);
        Route::get('/{client}', [ClientApiController::class, 'show']);
        Route::match(['put', 'post'], '/{client}', [ClientApiController::class, 'update']);
        Route::delete('/{client}', [ClientApiController::class, 'destroy']);
    });

    Route::prefix('projects')->group(function () {
        Route::get('/stats', [ProjectApiController::class, 'stats']);
        Route::get('/', [ProjectApiController::class, 'index']);
        Route::post('/', [ProjectApiController::class, 'store']);
        Route::post('/team/assign-batch', [ProjectApiController::class, 'assignBatch']);
        Route::get('/{project}', [ProjectApiController::class, 'show']);
        Route::match(['put', 'post'], '/{project}', [ProjectApiController::class, 'update']);
        Route::delete('/{project}', [ProjectApiController::class, 'destroy']);
        Route::post('/{project}/status', [ProjectApiController::class, 'updateStatus']);

        Route::prefix('{project}/budget')->group(function () {
            Route::get('/', [ProjectApiController::class, 'budgets']);
            Route::post('/', [ProjectApiController::class, 'storeBudget']);
        });

        Route::prefix('{project}/team')->group(function () {
            Route::get('/', [ProjectApiController::class, 'team']);
            Route::post('/', [ProjectApiController::class, 'assignTeam']);
            Route::delete('/{teamMemberId}', [ProjectApiController::class, 'removeTeamMember']);
        });

        Route::prefix('{project}/tasks')->group(function () {
            Route::get('/', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'index']);
            Route::post('/', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'store']);
            Route::get('/delta', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'delta'])
                ->withoutMiddleware(['auth:sanctum'])
                ->middleware('auth:web,sanctum');
            Route::get('/{task}', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'show']);
            Route::match(['put', 'patch'], '/{task}', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'update']);
            Route::delete('/{task}', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'destroy']);
            Route::post('/{task}/assignments', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'assignments']);
            Route::post('/{task}/status', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'recordStatusTransition']);
            Route::get('/{task}/transitions', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'transitionIndex']);
            Route::get('/{task}/checklists', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'checklistIndex']);
            Route::post('/{task}/checklists', [App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'checklistStoreBatch']);
            Route::match(['put', 'patch'], '/{task}/checklists/{checklistId}', [
                App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'checklistUpdate',
            ])->whereNumber('checklistId');
            Route::delete('/{task}/checklists/{checklistId}', [
                App\Http\Controllers\Api\Construction\ProjectTaskApiController::class, 'checklistDestroy',
            ])->whereNumber('checklistId');
        });
    });

    Route::prefix('mobile/construction')->group(function () {
        Route::get('/context', [ConstructionController::class, 'context']);
        Route::get('/projects/assigned', [ConstructionController::class, 'assignedProjects']);
        Route::get('/survey-plans/{surveyPlan}', [ConstructionController::class, 'showSurveyPlan'])
            ->middleware('construction.permission:survey_plan.manage');
        Route::post(
    '/survey-plans/{surveyPlan}/checklist-works',
    [
        ConstructionController::class,
        'storeSurveyChecklistWork',
    ]
)
    ->middleware(
        'construction.permission:survey_plan.manage'
    );

Route::patch(
    '/survey-plans/{surveyPlan}/checklist-works/{surveyWorkChecklist}',
    [
        ConstructionController::class,
        'updateSurveyChecklistWork',
    ]
)
    ->middleware(
        'construction.permission:survey_plan.manage'
    );
        Route::post('/survey-visits/check-in', [ConstructionController::class, 'checkIn'])
            ->middleware('construction.permission:survey_plan.manage');
        Route::post('/survey-visits/{surveyVisit}/entries', [ConstructionController::class, 'storeEntry'])
            ->middleware('construction.permission:survey_plan.manage');
        Route::post('/survey-visits/{surveyVisit}/measurements', [ConstructionController::class, 'storeMeasurement'])
            ->middleware('construction.permission:survey_plan.manage');
        Route::post('/survey-visits/{surveyVisit}/submit', [ConstructionController::class, 'submitVisit'])
            ->middleware('construction.permission:survey_plan.manage');
        Route::get('/drafting-jobs', [ConstructionController::class, 'draftingJobs'])
            ->middleware('construction.permission:drafting.manage');
        Route::post('/drafting-jobs/{draftingJob}/revisions', [ConstructionController::class, 'submitRevision'])
            ->middleware('construction.permission:drafting.manage');
        Route::get('/tasks/assigned', [ConstructionController::class, 'assignedTasks'])
            ->middleware('construction.permission:execution_task.manage');
        Route::post('/attendance/check-in', [ConstructionController::class, 'attendanceCheckIn'])
            ->middleware('construction.permission:attendance.manage');
        Route::post('/attendance/check-out', [ConstructionController::class, 'attendanceCheckOut'])
            ->middleware('construction.permission:attendance.manage');
        Route::post('/attendance/{attendance}/check-out', [ConstructionController::class, 'attendanceCheckOut'])
            ->middleware('construction.permission:attendance.manage');
        Route::post('/tasks/{task}/progress', [ConstructionController::class, 'updateTaskProgress'])
            ->middleware('construction.permission:execution_task.manage');
        Route::post('/reports', [ConstructionController::class, 'submitDailyProgress'])
            ->middleware('construction.permission:dpr.manage');
        Route::get('/projects/{project}/vehicles', [ConstructionController::class, 'vehicles'])
            ->middleware('construction.permission:vehicle_tracking.manage');
        Route::post('/projects/{project}/vehicles/pings', [ConstructionController::class, 'vehiclePing'])
            ->middleware('construction.permission:vehicle_tracking.manage');
        Route::get('/projects/{project}/equipment', [ConstructionController::class, 'equipment'])
            ->middleware('construction.permission:equipment_usage.manage,equipment_allocation.manage');
        Route::post('/projects/{project}/equipment/usage', [ConstructionController::class, 'equipmentUsage'])
            ->middleware('construction.permission:equipment_usage.manage');
        Route::post('/projects/{project}/equipment/return', [ConstructionController::class, 'equipmentReturn'])
            ->middleware('construction.permission:equipment_allocation.manage');
        Route::get('/projects/{project}/billing', [ConstructionController::class, 'billing'])
            ->middleware('construction.permission:billing_invoice.manage,billing_payment.manage');
        Route::get('/projects/{project}/handover', [ConstructionController::class, 'handover'])
            ->middleware('construction.permission:handover.manage,project_closure.manage');
        Route::get('/documents/{document}/view', [App\Http\Controllers\Construction\DocumentController::class, 'view'])
            ->middleware('construction.permission:document.manage');
        Route::get('/documents/{document}/download', [App\Http\Controllers\Construction\DocumentController::class, 'download'])
            ->middleware('construction.permission:document.manage');
    });
});

Route::prefix('super')->middleware('auth:sanctum')->name('api.super.')->group(function () {
    Route::prefix('members')->name('members.')->group(function () {
        Route::get('/pending', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'pendingList']);
        Route::get('/approved', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'approvedList']);
        Route::get('/rejected', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'rejectedList']);
        Route::get('/stats', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'approvalStats']);
        Route::get('/{member}/show', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'show']);
        Route::post('/{member}/approve', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'approve']);
        Route::post('/{member}/reject', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'reject']);
        Route::post('/{member}/assign-admin', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'assignAdmin']);
    });

    Route::get('/roles/construction', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'constructionRoles']);
    Route::get('/departments/all', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'allDepartments']);
    Route::get('/designations/by-departments', [App\Http\Controllers\Api\SuperAdminApprovalApiController::class, 'designationsByDepartments']);
});
