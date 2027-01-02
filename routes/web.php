<?php

use App\Http\Controllers\HomeController;

// Include auth routes
require __DIR__.'/auth.php';
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SuperAdmin\AdminAuthController;
use App\Http\Controllers\SuperAdmin\AdminDashboardController;
use App\Http\Controllers\SuperAdmin\DepartmentController;
use App\Http\Controllers\SuperAdmin\DesignationController;
use App\Http\Controllers\SuperAdmin\MemberController;
use App\Http\Controllers\SuperAdmin\RolesController;
use App\Http\Controllers\SuperAdmin\ResumeController as SuperResumeController;
use App\Http\Controllers\SuperAdmin\JobRequestController;
use App\Http\Controllers\SuperAdmin\ContactMessageController;
use App\Http\Controllers\SuperAdmin\SiteSettingController;
use App\Http\Controllers\Admin\ResumeController;
use App\Http\Controllers\Admin\JobController;
use App\Http\Controllers\Admin\CallingTeamController;
use App\Http\Controllers\CallingTeam\AuthController as CallingTeamAuthController;
use App\Http\Controllers\CallingTeam\PortalController as CallingTeamPortalController;
use App\Http\Controllers\SuperAdmin\Construction\ProjectController;
use App\Http\Controllers\SuperAdmin\SuperAdminManageController;
use App\Http\Controllers\SuperAdmin\HodDepartmentController;
use App\Http\Controllers\SuperAdmin\ApprovalRequestController;
use App\Http\Controllers\EmulationController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/signed/documents/{document}/view', [
    App\Http\Controllers\Construction\DocumentController::class, 'view',
])
    ->middleware('signed')
    ->name('signed_documents.view');

/** SUPER ADMIN ROUTES START HERE **/
Route::prefix('super')->name('super.')->group(function () {
    // Public routes (no auth required)
    Route::middleware('authorized:superadmin')->group(function () {
        Route::redirect('/login', '/login');
        Route::post('/verify', [AdminAuthController::class, 'verify'])->name('verify');
        Route::get('/forgot-password', [AdminAuthController::class, 'forgotPassword'])->name('forgotPassword');
    });

    // Protected routes (auth required)
    Route::middleware('auth.superadmin')->group(function () {
        // Profile routes
        Route::redirect('/dashboard', '/super/construction/dashboard')->name('dashboard');
        Route::post('/logout', [AdminDashboardController::class, 'logout'])->name('logout');
        Route::get('/profile', [AdminDashboardController::class, 'userProfile'])->name('profile');
        Route::post('/profile-update', [AdminDashboardController::class, 'userProfileUpdate'])->name('profile.update');
        Route::post('/profile/photo/update', [AdminDashboardController::class, 'userProfilePhotoUpdate'])->name('profile.photo.update');
        Route::post('/profile/photo/remove', [AdminDashboardController::class, 'userProfilePhotoRemove'])->name('profile.photo.remove');
        Route::post('/profile/password/update', [AdminDashboardController::class, 'userProfilePasswordUpdate'])->name('profile.password.update');

        Route::group(['prefix' => 'notifications', 'as' => 'notifications.'], function () {
            Route::get('/api/unread-count', [AdminDashboardController::class, 'notificationsUnreadCount'])->name('api.unread_count');
            Route::get('/api/list', [AdminDashboardController::class, 'notificationsList'])->name('api.list');
            Route::patch('/api/{notification}/read', [AdminDashboardController::class, 'notificationsMarkRead'])->name('api.read');
            Route::patch('/api/{notification}/unread', [AdminDashboardController::class, 'notificationsMarkUnread'])->name('api.unread');
            Route::patch('/api/read-all', [AdminDashboardController::class, 'notificationsMarkAllRead'])->name('api.read_all');
            Route::delete('/api/delete-all', [AdminDashboardController::class, 'notificationsDeleteAll'])->name('api.delete_all');
            Route::delete('/api/{notification}', [AdminDashboardController::class, 'notificationsDelete'])->name('api.delete');
        });

        // Super Admin & Admin Account Management Routes
        Route::get('/super-admins', [SuperAdminManageController::class, 'index'])
            ->middleware('construction.permission:super_admin.view,super_admin.manage')
            ->name('super_admins.index');
        Route::post('/super-admins/store', [SuperAdminManageController::class, 'storeSuperAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.store_superadmin');
        Route::post('/admins/store', [SuperAdminManageController::class, 'storeAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.store_admin');
        Route::post('/super-admins/{superAdmin}/status', [SuperAdminManageController::class, 'toggleStatusSuperAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.status_superadmin');
        Route::post('/admins/{member}/status', [SuperAdminManageController::class, 'toggleStatusAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.status_admin');
        Route::post('/super-admins/{superAdmin}/password', [SuperAdminManageController::class, 'updatePasswordSuperAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.password_superadmin');
        Route::post('/admins/{member}/password', [SuperAdminManageController::class, 'updatePasswordAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.password_admin');
        Route::post('/super-admins/{superAdmin}/role', [SuperAdminManageController::class, 'updateRoleSuperAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.role_superadmin');
        Route::post('/admins/{member}/role', [SuperAdminManageController::class, 'updateRoleAdmin'])
            ->middleware('construction.permission:super_admin.manage')
            ->name('super_admins.role_admin');

        Route::prefix('hod-department')->name('hod_department.')->group(function () {
            Route::get('/', [HodDepartmentController::class, 'index'])->name('index');
            Route::post('/senior-surveyors', [HodDepartmentController::class, 'storeSenior'])->name('senior.store');
            Route::put('/senior-surveyors/{member}', [HodDepartmentController::class, 'updateSenior'])->name('senior.update');
            Route::post('/senior-surveyors/{member}/status', [HodDepartmentController::class, 'toggleSeniorStatus'])->name('senior.status');
            Route::delete('/senior-surveyors/{member}', [HodDepartmentController::class, 'removeSenior'])->name('senior.remove');
        });

        // Admin Delete Approval Request Route
        Route::post('/approval-requests/request-delete', [ApprovalRequestController::class, 'submitDeleteRequest'])->name('approval_requests.submit_delete');

        // Central System & Project Audit Logs
        Route::get('/audit-logs', [App\Http\Controllers\SuperAdmin\AuditLogController::class, 'index'])
            ->middleware('construction.permission:audit_log.view,audit_log.manage,activity_log.view')
            ->name('audit_logs.index');

        // SuperAdmin & Project Dynamic Notification Controls
        Route::get('/notification-controls', [App\Http\Controllers\SuperAdmin\NotificationControlController::class, 'index'])
            ->middleware('construction.permission:notification.view,notification.manage')
            ->name('notifications.settings.index');
        Route::put('/notification-controls', [App\Http\Controllers\SuperAdmin\NotificationControlController::class, 'update'])
            ->middleware('construction.permission:notification.manage')
            ->name('notifications.settings.update');

        // Resume Builder routes
        Route::get('/resumes', [SuperResumeController::class, 'index'])->name('resumes.index');
        Route::get('/resumes/create', [SuperResumeController::class, 'create'])->name('resumes.create');
        Route::post('/resumes', [SuperResumeController::class, 'store'])->name('resumes.store');
        Route::get('/resumes/{resume}', [SuperResumeController::class, 'show'])->name('resumes.show');
        Route::get('/resumes/{resume}/edit', [SuperResumeController::class, 'edit'])->name('resumes.edit');
        Route::post('/resumes/{resume}', [SuperResumeController::class, 'update'])->name('resumes.update');
        Route::delete('/resumes/{resume}', [SuperResumeController::class, 'destroy'])->name('resumes.destroy');

        // Departments Route
        Route::get('/departments', [DepartmentController::class, 'departments'])->name('departments');
        Route::post('/departments/add', [DepartmentController::class, 'addDepartments'])->name('add.departments');
        Route::put('/update-departments/{uuid?}', [DepartmentController::class, 'addDepartments'])->name('update.departments');
        Route::post('/update-status/{uuid}', [DepartmentController::class, 'updateStatus'])->name('status.departments');
        Route::delete('departments/{id}', [DepartmentController::class, 'destroy'])->name('department.destroy');

        // Roles Route
        Route::prefix('role')->name('role.')->middleware('superadmin.role-management')->group(function () {
            Route::get('/list', [RolesController::class, 'list'])->name('list');
            Route::post('/add', [RolesController::class, 'addRole'])->name('add');
            Route::put('/{uuid}/update', [RolesController::class, 'addRole'])->name('update');
            Route::post('/{uuid}/permissions', [RolesController::class, 'updatePermissions'])->name('permissions.update');
            Route::delete('/{id}', [RolesController::class, 'destroy'])->name('destroy');
            Route::post('/update-status/{uuid}', [RolesController::class, 'updateStatus'])->name('status');
        });

        // Designation Routes
        Route::group(['prefix' => 'designation', 'as' => 'designation.'], function () {
            Route::get('/list', [DesignationController::class, 'index'])->name('list');
            Route::post('/store', [DesignationController::class, 'store'])->name('store');
            Route::put('/update/{id}', [DesignationController::class, 'store'])->name('update');
            Route::delete('/{id}', [DesignationController::class, 'destroy'])->name('destroy');
            Route::post('/update-status/{uuid}', [DesignationController::class, 'updateStatus'])->name('status');
        });

        // Employee Routes
        Route::group(['prefix' => 'employees', 'as' => 'employees.'], function () {
            Route::get('/list', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'index'])
                ->middleware('construction.permission:employee.view,employee.manage')
                ->name('list');
            Route::post('/store', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'store'])
                ->middleware('construction.permission:employee.create,employee.manage')
                ->name('store');
            Route::put('/update/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'update'])
                ->middleware('construction.permission:employee.edit,employee.manage')
                ->name('update');
            Route::post('/assign-role/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'assignRole'])
                ->middleware('construction.permission:employee.edit,employee.manage')
                ->name('assign_role');
            Route::post('/remove-role/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'removeRole'])
                ->middleware('construction.permission:employee.edit,employee.manage')
                ->name('remove_role');
            Route::post('/password/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'updatePassword'])
                ->middleware('construction.permission:employee.edit,employee.manage')
                ->name('password');
            Route::post('/update-status/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'updateStatus'])
                ->middleware('construction.permission:employee.edit,employee.manage')
                ->name('status');
            Route::delete('/{uuid}', [\App\Http\Controllers\SuperAdmin\EmployeeController::class, 'destroy'])
                ->middleware('construction.permission:employee.delete,employee.manage')
                ->name('destroy');
        });


        
        Route::group(['prefix' => 'settings', 'as' => 'settings.'], function () {
            Route::get('/', [SiteSettingController::class, 'index'])->name('index');
            Route::get('/list', [SiteSettingController::class, 'list'])->name('list');
            Route::post('/update', [SiteSettingController::class, 'update'])->name('update');
        });

        Route::get('/designations/by-departments', [MemberController::class, 'getByDepartments'])->name('designations.by_departments');

        Route::group(['prefix' => 'members', 'as' => 'members.'], function () {
            Route::redirect('/list', '/super/construction/projects')->name('list');
            Route::post('/store', [MemberController::class, 'store'])->name('store');
            Route::put('/update/{id}', [MemberController::class, 'store'])->name('update');
            Route::post('/{member}/assign-admin', [MemberController::class, 'assignAdmin'])->name('assign-admin');
            Route::delete('/{uuid}', [MemberController::class, 'destroy'])->name('destroy');
            Route::post('/update-status/{uuid}', [MemberController::class, 'updateStatus'])->name('status');
            Route::put('/{member}/password', [MemberController::class, 'updatePassword'])->name('password');
            Route::redirect('/{uuid}/details', '/super/construction/projects')->name('details');

            Route::prefix('approvals')->name('approvals.')->group(function () {
                Route::get('/pending', [MemberController::class, 'pendingApprovalsPage'])->name('pending');
                Route::get('/approved', [MemberController::class, 'approvedMembersPage'])->name('approved');
                Route::get('/rejected', [MemberController::class, 'rejectedMembersPage'])->name('rejected');

                Route::prefix('api')->name('api.')->group(function () {
                    Route::get('/stats', [MemberController::class, 'approvalStatsApi'])->name('stats');
                    Route::get('/pending', [MemberController::class, 'pendingApi'])->name('pending');
                    Route::get('/approved', [MemberController::class, 'approvedApi'])->name('approved');
                    Route::get('/rejected', [MemberController::class, 'rejectedApi'])->name('rejected');
                    Route::get('/{member}/show', [MemberController::class, 'approvalShowApi'])->name('show');
                    Route::post('/{member}/approve', [MemberController::class, 'approveMember'])->name('approve');
                    Route::post('/{member}/reject', [MemberController::class, 'rejectMember'])->name('reject');
                    Route::post('/{member}/bulk-approve', [MemberController::class, 'bulkApprove'])->name('bulk-approve');
                });
            });
        });

        // Job Requests Routes (Super Admin)
        Route::group(['prefix' => 'job-requests', 'as' => 'job.requests.'], function () {
            Route::redirect('/', '/super/construction/dashboard')->name('index');
            Route::redirect('/all-jobs', '/super/construction/dashboard')->name('all.jobs');
            Route::get('/api/all', [JobRequestController::class, 'getAllRequests'])->name('api.all');
            Route::get('/api/pending', [JobRequestController::class, 'getPendingRequests'])->name('api.pending');
            Route::get('/api/statistics', [JobRequestController::class, 'getStatistics'])->name('api.statistics');
            Route::get('/api/{job}', [JobRequestController::class, 'show'])->name('api.show');
            Route::patch('/api/{job}/approve', [JobRequestController::class, 'approve'])->name('api.approve');
            Route::patch('/api/{job}/reject', [JobRequestController::class, 'reject'])->name('api.reject');
            Route::patch('/api/{job}/request-changes', [JobRequestController::class, 'requestChanges'])->name('api.request_changes');
            Route::post('/api/{job}/update', [JobRequestController::class, 'update'])->name('api.update');
            Route::patch('/api/{job}/toggle-status', [JobRequestController::class, 'toggleStatus'])->name('api.toggle-status');
            Route::patch('/api/{job}/close', [JobRequestController::class, 'close'])->name('api.close');
            Route::delete('/api/{job}', [JobRequestController::class, 'destroy'])->name('api.destroy');
            Route::patch('/api/applications/{application}/decision', [JobRequestController::class, 'applicationDecision'])->name('api.applications.decision');
        });

        // Job Applications Routes (From Main Branch)
        Route::group(['prefix' => 'job-applications', 'as' => 'job.applications.'], function () {
            Route::redirect('/', '/super/construction/dashboard')->name('index');
            Route::get('/api/list', [JobRequestController::class, 'listApplications'])->name('api.list');
            Route::patch('/api/{application}/status', [JobRequestController::class, 'updateApplicantStatus'])->name('api.status');
            Route::get('/api/{application}/resume-preview', [JobRequestController::class, 'previewApplicantResume'])->name('api.resume-preview');
        });


        // Vehicle Management Routes
        Route::group(['prefix' => 'vehicles', 'as' => 'vehicles.'], function () {
            Route::get('/list', [\App\Http\Controllers\SuperAdmin\VehicleController::class, 'index'])
                ->middleware('construction.permission:vehicle.view,vehicle.manage')
                ->name('list');
            Route::post('/store', [\App\Http\Controllers\SuperAdmin\VehicleController::class, 'store'])
                ->middleware('construction.permission:vehicle.create,vehicle.manage')
                ->name('store');
            Route::put('/update/{uuid}', [\App\Http\Controllers\SuperAdmin\VehicleController::class, 'update'])
                ->middleware('construction.permission:vehicle.edit,vehicle.manage')
                ->name('update');
            Route::get('/{uuid}', [\App\Http\Controllers\SuperAdmin\VehicleController::class, 'show'])
                ->middleware('construction.permission:vehicle.view,vehicle.manage')
                ->name('show');
            Route::delete('/{uuid}', [\App\Http\Controllers\SuperAdmin\VehicleController::class, 'destroy'])
                ->middleware('construction.permission:vehicle.delete,vehicle.manage')
                ->name('destroy');
        });

        // Equipment Category Routes
        Route::group(['prefix' => 'equipment-categories', 'as' => 'equipment.categories.'], function () {
            Route::get('/list', [\App\Http\Controllers\SuperAdmin\EquipmentCategoryController::class, 'index'])
                ->middleware('construction.permission:equipment_category.view,equipment_category.manage')
                ->name('list');
            Route::post('/store', [\App\Http\Controllers\SuperAdmin\EquipmentCategoryController::class, 'store'])
                ->middleware('construction.permission:equipment_category.manage')
                ->name('store');
            Route::put('/update/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentCategoryController::class, 'update'])
                ->middleware('construction.permission:equipment_category.manage')
                ->name('update');
            Route::get('/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentCategoryController::class, 'show'])
                ->middleware('construction.permission:equipment_category.view,equipment_category.manage')
                ->name('show');
            Route::delete('/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentCategoryController::class, 'destroy'])
                ->middleware('construction.permission:equipment_category.manage')
                ->name('destroy');
        });

        // Equipment Master Routes
        Route::group(['prefix' => 'equipment', 'as' => 'equipment.'], function () {
            Route::get('/list', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'index'])
                ->middleware('construction.permission:equipment.view,equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('list');
            Route::post('/store', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'store'])
                ->middleware('construction.permission:equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('store');
            Route::put('/update/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'update'])
                ->middleware('construction.permission:equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('update');
            Route::get('/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'show'])
                ->middleware('construction.permission:equipment.view,equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('show');
            Route::delete('/{id}', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'destroy'])
                ->middleware('construction.permission:equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('destroy');
            Route::post('/{id}/assign', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'assign'])
                ->middleware('construction.permission:equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('assign');
            Route::post('/{id}/unassign', [\App\Http\Controllers\SuperAdmin\EquipmentMasterController::class, 'unassign'])
                ->middleware('construction.permission:equipment.manage,equipment_allocation.manage,equipment_usage.manage')
                ->name('unassign');
        });

        Route::group(['prefix' => 'contact-messages', 'as' => 'contact.messages.'], function () {
            Route::get('/', [ContactMessageController::class, 'index'])->name('index');
            Route::patch('/{message}/toggle-read', [ContactMessageController::class, 'toggleRead'])->name('toggle-read');
            Route::delete('/{message}', [ContactMessageController::class, 'destroy'])->name('destroy');
        });

    });
});


/** SUPER ADMIN ROUTES END HERE **/

Route::middleware('auth:superadmin')->group(function () {
    Route::get('/super/location-tracking', [App\Http\Controllers\Api\AdminEmployeeLocationController::class, 'renderView'])
        ->name('super.location_tracking');
    Route::post('/super/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'verifyFuelEntry'])
        ->name('super.vehicles.fuel-entries.verify.alias');

    Route::prefix('api/admin')->group(function () {
        Route::get('/employee-locations', [App\Http\Controllers\Api\AdminEmployeeLocationController::class, 'index']);
        Route::get('/employees/{employeeId}/location-history', [App\Http\Controllers\Api\AdminEmployeeLocationController::class, 'history']);
        Route::post('/route-directions', [App\Http\Controllers\Api\AdminEmployeeLocationController::class, 'directions']);
    });
});

/** ADMIN ROUTES START HERE **/
Route::prefix('admin')->middleware(['admin'])->group(function () {
    // Profile routes
    Route::redirect('/dashboard', '/admin/construction/dashboard')->name('admin.dashboard');
    Route::redirect('/tasks/dashboard', '/admin/construction/dashboard')->name('admin.task.dashboard');
    Route::redirect('/tasks/tasklist', '/admin/construction/dashboard')->name('admin.task.tasklist');
    Route::get('/audit-logs', [App\Http\Controllers\SuperAdmin\AuditLogController::class, 'index'])
        ->middleware('construction.permission:audit_log.view,audit_log.manage,activity_log.view')
        ->name('admin.audit_logs.index');
    Route::get('/notification-controls', [App\Http\Controllers\SuperAdmin\NotificationControlController::class, 'index'])
        ->middleware('construction.permission:notification.view,notification.manage')
        ->name('admin.notifications.settings.index');
    Route::put('/notification-controls', [App\Http\Controllers\SuperAdmin\NotificationControlController::class, 'update'])
        ->middleware('construction.permission:notification.manage')
        ->name('admin.notifications.settings.update');
    Route::post('/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'verifyFuelEntry'])->name('admin.vehicles.fuel-entries.verify.alias');

    Route::redirect('/members/dashboard', '/admin/construction/projects')->name('admin.members.dashboard');
    Route::post('/members/store', [App\Http\Controllers\Admin\AdminMemberController::class, 'store'])->name('admin.members.store');
    Route::post('/members/{member}/update-status', [App\Http\Controllers\Admin\AdminMemberController::class, 'updateStatus'])->name('admin.members.update-status');
    Route::get('/members/{uuid}/details', [App\Http\Controllers\Admin\AdminMemberController::class, 'memberDetails'])->name('admin.members.details');
    Route::get('/designations/by-departments', [App\Http\Controllers\Admin\AdminMemberController::class, 'getByDepartments'])->name('admin.designations.by_departments');

    Route::post('/checkin', [App\Http\Controllers\Member\CheckInOutController::class, 'checkIn'])->name('admin.checkin');
    Route::post('/checkout', [App\Http\Controllers\Member\CheckInOutController::class, 'checkOut'])->name('admin.checkout');

    Route::get('/resumes', [ResumeController::class, 'index'])->name('admin.resumes.index');
    Route::get('/resumes/create', [ResumeController::class, 'create'])->name('admin.resumes.create');
    Route::post('/resumes', [ResumeController::class, 'store'])->name('admin.resumes.store');
    Route::get('/resumes/{resume}', [ResumeController::class, 'show'])->name('admin.resumes.show');
    Route::get('/resumes/{resume}/edit', [ResumeController::class, 'edit'])->name('admin.resumes.edit');
    Route::post('/resumes/{resume}', [ResumeController::class, 'update'])->name('admin.resumes.update');
    Route::delete('/resumes/{resume}', [ResumeController::class, 'destroy'])->name('admin.resumes.destroy');

    // Job Posts routes
    Route::redirect('/job-posts', '/admin/construction/dashboard')->name('admin.job.posts.index');
    Route::redirect('/job-listing', '/admin/construction/dashboard')->name('admin.job.posts.listing');

    // Job Applicants routes (Your Version)
    Route::redirect('/job-applicants', '/admin/construction/dashboard')->name('admin.job.applicants');

    // Job Applications routes (From Main Branch)
    Route::redirect('/job-applications', '/admin/construction/dashboard')->name('admin.job.applications.index');
    Route::redirect('/calling-team', '/admin/construction/dashboard')->name('admin.calling-team.index');
    Route::post('/calling-team', [CallingTeamController::class, 'store'])->name('admin.calling-team.store');
    Route::post('/calling-team/{member}/status', [CallingTeamController::class, 'updateStatus'])->name('admin.calling-team.status');

    // Job API routes
    Route::get('/api/jobs', [JobController::class, 'getAdminJobs'])->name('admin.api.jobs.list');
    Route::post('/api/jobs', [JobController::class, 'store'])->name('admin.api.jobs.store');
    Route::post('/api/jobs/{job}', [JobController::class, 'update'])->name('admin.api.jobs.update');
    Route::delete('/api/jobs/{job}', [JobController::class, 'destroy'])->name('admin.api.jobs.destroy');
    Route::patch('/api/jobs/{job}/resend', [JobController::class, 'resend'])->name('admin.api.jobs.resend');
    Route::patch('/api/jobs/{job}/toggle-status', [JobController::class, 'toggleStatus'])->name('admin.api.jobs.toggle-status');
    Route::get('/api/jobs/{job}/applications', [JobController::class, 'applications'])->name('admin.api.jobs.applications');
    Route::patch('/api/applications/{application}/decision', [JobController::class, 'applicationDecision'])->name('admin.api.applications.decision');

    // Job Applicants API routes (Your Version)
    Route::get('/api/job-applicants', [JobController::class, 'getApplicants'])->name('admin.api.job.applicants.list');
    Route::get('/api/job-applicants/{application}', [JobController::class, 'getApplicantDetails'])->name('admin.api.job.applicants.details');
    Route::get('/api/job-applicants/{application}/resume-preview', [JobController::class, 'previewApplicantResume'])->name('admin.api.job.applicants.resume-preview');
    Route::patch('/api/job-applicants/{application}/status', [JobController::class, 'updateApplicantStatus'])->name('admin.api.job.applicants.status');
    Route::patch('/api/job-applicants/{application}/admin-final-review', [JobController::class, 'adminFinalReview'])->name('admin.api.job.applicants.admin-final-review');
    Route::patch('/api/job-applicants/{application}/generate-offer-letter', [JobController::class, 'generateOfferLetter'])->name('admin.api.job.applicants.generate-offer-letter');
    Route::get('/api/job-applicants/{application}/download-offer-letter', [JobController::class, 'downloadOfferLetter'])->name('admin.api.job.applicants.download-offer-letter');
    Route::patch('/api/job-applicants/{application}/send-offer-letter', [JobController::class, 'sendOfferLetterEmail'])->name('admin.api.job.applicants.send-offer-letter');
    Route::patch('/api/job-applicants/{application}/assign-calling-team', [JobController::class, 'assignCallingTeam'])->name('admin.api.job.applicants.assign-calling-team');
    Route::get('/api/calling-team-members', [CallingTeamController::class, 'membersList'])->name('admin.api.calling-team.members');

    // Job Applications API route (From Main Branch)
    Route::get('/api/applications', [JobController::class, 'listApplications'])->name('admin.api.applications.list');

    Route::get('/api/notifications/unread-count', [App\Http\Controllers\Admin\AdminController::class, 'notificationsUnreadCount'])->name('admin.api.notifications.unread_count');
    Route::get('/api/notifications/list', [App\Http\Controllers\Admin\AdminController::class, 'notificationsList'])->name('admin.api.notifications.list');
    Route::patch('/api/notifications/{notification}/read', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkRead'])->name('admin.api.notifications.read');
    Route::patch('/api/notifications/{notification}/unread', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkUnread'])->name('admin.api.notifications.unread');
    Route::patch('/api/notifications/read-all', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkAllRead'])->name('admin.api.notifications.read_all');
    Route::delete('/api/notifications/delete-all', [App\Http\Controllers\Admin\AdminController::class, 'notificationsDeleteAll'])->name('admin.api.notifications.delete_all');
    Route::delete('/api/notifications/{notification}', [App\Http\Controllers\Admin\AdminController::class, 'notificationsDelete'])->name('admin.api.notifications.delete');

    Route::post('/logout', [App\Http\Controllers\Admin\AdminController::class, 'logout'])->name('admin.logout');
    Route::get('/profile', [App\Http\Controllers\Admin\AdminController::class, 'userProfile'])->name('admin.profile');
    Route::post('/profile-update', [App\Http\Controllers\Admin\AdminController::class, 'userProfileUpdate'])->name('admin.profile.update');
    Route::post('/profile/photo/update', [App\Http\Controllers\Admin\AdminController::class, 'userProfilePhotoUpdate'])->name('admin.profile.photo.update');
    Route::post('/profile/password/update', [App\Http\Controllers\Admin\AdminController::class, 'userProfilePasswordUpdate'])->name('admin.profile.password.update');
    Route::post('/profile/photo/remove', [App\Http\Controllers\Admin\AdminController::class, 'userProfilePhotoRemove'])->name('admin.profile.photo.remove');
});
/** ADMIN ROUTES END HERE **/

/** CONSTRUCTION ERP ROUTES START HERE **/
Route::prefix('super/construction')
    ->name('super.construction.')
    ->middleware('auth.superadmin')
    ->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\SuperAdmin\Construction\DashboardController::class, 'index'])
            ->middleware('construction.permission:dashboard.view')
            ->name('dashboard');

        Route::get('/companies', [App\Http\Controllers\SuperAdmin\Construction\CompanyController::class, 'index'])
            ->middleware('construction.permission:company.manage')
            ->name('companies.index');
        Route::post('/companies', [App\Http\Controllers\SuperAdmin\Construction\CompanyController::class, 'store'])
            ->middleware('construction.permission:company.manage')
            ->name('companies.store');
        Route::put('/companies/{company}', [App\Http\Controllers\SuperAdmin\Construction\CompanyController::class, 'update'])
            ->middleware('construction.permission:company.manage')
            ->name('companies.update');

        Route::get('/clients', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'index'])
            ->middleware('construction.permission:client.manage,client.view')
            ->name('clients.index');
        Route::post('/clients', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'store'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.store');
        Route::put('/clients/{client}', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'update'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.update');
        Route::post('/clients/{client}/status', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'updateStatus'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.status');
        Route::delete('/clients/{client}', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'destroy'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.destroy');

        Route::get('/projects', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'index'])
            ->middleware('construction.permission:project.manage,project.view')
            ->name('projects.index');
        Route::get('/projects/create-meta', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'createMeta'])
            ->middleware('construction.permission:project.create')
            ->name('projects.create-meta');
        Route::get('/projects/next-code', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'nextProjectCode'])
            ->name('projects.next-code');
        Route::get('/projects/current-ip-location', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'currentIpLocation'])
            ->name('projects.current-ip-location');
        Route::post('/projects', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'store'])
            ->middleware('construction.permission:project.create')
            ->name('projects.store');
        Route::put('/projects/{project}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'update'])
            ->middleware('construction.permission:project.edit')
            ->name('projects.update');
        Route::patch('/projects/{project}/scope-of-work', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'updateScopeOfWork'])
            ->middleware('construction.permission:project.edit,project.manage')
            ->name('projects.scope-of-work.update');
        Route::get('/projects/{project}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'show'])
            ->middleware('construction.permission:project.manage,project.view')
            ->name('projects.show');
        Route::put('/projects/{project}/notifications', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'updateNotifications'])
            ->middleware('construction.permission:notification.manage,project.edit,project.manage')
            ->name('projects.notifications.update');

        Route::post('/projects/{project}/workflow/submit-survey', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitSurvey'])->name('projects.workflow.submit-survey');
        Route::post('/projects/{project}/workflow/accept-drafting', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'acceptDrafting'])->name('projects.workflow.accept-drafting');
        Route::post('/projects/{project}/workflow/submit-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitDraftDrawing'])->name('projects.workflow.submit-draft');
        Route::post('/projects/{project}/workflow/verify-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'verifyAndSendToAccounts'])->name('projects.workflow.verify-draft');
        Route::post('/projects/{project}/workflow/submit-accounts', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitAccountsVerification'])->name('projects.workflow.submit-accounts');
        Route::post('/projects/{project}/workflow/supervisor-review', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'supervisorReview'])->name('projects.workflow.supervisor-review');
        Route::post('/projects/{project}/budget', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'storeBudget'])
            ->middleware('construction.permission:project_budget.approve')
            ->name('projects.budget.store');
        Route::post('/projects/{project}/team', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'assignTeam'])
            ->middleware('construction.permission:project_team.create')
            ->name('projects.team.assign');

        Route::put('/projects/{project}/team/{teamMember}', [ProjectController::class, 'updateTeamMember'])
            ->middleware('construction.permission:project_team.edit')
            ->scopeBindings()
            ->name('projects.team.update');
        Route::patch('/projects/{project}/team/{teamMember}/status', [ProjectController::class, 'toggleTeamMemberStatus'])
            ->middleware('construction.permission:project_team.edit')
            ->scopeBindings()
            ->name('projects.team.status');
        Route::delete('/projects/{project}/team/{teamMember}', [ProjectController::class, 'destroyTeamMember'])
            ->middleware('construction.permission:project_team.delete')
            ->scopeBindings()
            ->name('projects.team.destroy');
        Route::get('/projects/{project}/team/{teamMember}', [ProjectController::class, 'showTeamMember'])
            ->middleware('construction.permission:project_team.view')
            ->scopeBindings()
            ->name('projects.team.show');
        Route::delete('/projects/{project}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'destroy'])
            ->middleware('construction.permission:project.delete')
            ->name('projects.destroy');
        Route::post('/projects/{project}/tasks', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'storeTask'])
            ->middleware('construction.permission:execution.create')
            ->name('projects.tasks.store');
        Route::put('/projects/{project}/tasks/{task}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'updateTask'])
            ->middleware('construction.permission:execution.edit,execution.task.update')
            ->scopeBindings()
            ->name('projects.tasks.update');
        Route::delete('/projects/{project}/tasks/{task}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'destroyTask'])
            ->middleware('construction.permission:execution.delete')
            ->scopeBindings()
            ->name('projects.tasks.destroy');
        Route::post('/projects/{project}/checklists', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'storeChecklistItem'])
            ->middleware('construction.permission:execution.create,execution.edit')
            ->name('projects.checklists.store');
        Route::put('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'updateChecklistItem'])
            ->middleware('construction.permission:execution.edit')
            ->name('projects.checklists.update');
        Route::patch('/projects/{project}/checklists/{checklist}/toggle', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'toggleChecklistItem'])
            ->middleware('construction.permission:execution.edit')
            ->name('projects.checklists.toggle');
        Route::delete('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'destroyChecklistItem'])
            ->middleware('construction.permission:execution.delete,execution.edit')
            ->name('projects.checklists.destroy');
        Route::post('/projects/{project}/checklists/seed-defaults', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'seedDefaultChecklists'])
            ->middleware('construction.permission:execution.create,execution.edit')
            ->name('projects.checklists.seed-defaults');

        Route::get('/projects/{project}/tasks', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'index'])
            ->middleware('construction.permission:execution_task.manage,execution.view,execution.task.view,execution.manage')
            ->name('projects.tasks-v2.index');
        Route::post('/projects/{project}/tasks-v2', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'store'])
            ->middleware('construction.permission:execution.create')
            ->name('projects.tasks-v2.store');
        Route::put('/projects/{project}/tasks-v2/{task}', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'update'])
            ->middleware('construction.permission:execution.edit,execution.task.update')
            ->scopeBindings()
            ->name('projects.tasks-v2.update');
        Route::delete('/projects/{project}/tasks-v2/{task}', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'destroy'])
            ->middleware('construction.permission:execution.delete')
            ->scopeBindings()
            ->name('projects.tasks-v2.destroy');
        Route::post('/projects/{project}/tasks-v2/{task}/assignments', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'replaceAssignments'])
            ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
            ->scopeBindings()
            ->name('projects.tasks-v2.assignments.replace');
        Route::post('/projects/{project}/tasks-v2/{task}/checklists', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'saveChecklist'])
            ->middleware('construction.permission:execution.edit,execution.create')
            ->scopeBindings()
            ->name('projects.tasks-v2.checklists.batch');
        Route::post('/projects/{project}/tasks-v2/{taskId}/transfer', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'transferTask'])
            ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
            ->name('projects.tasks-v2.transfer');
        Route::post('/projects/{project}/tasks-v2/{taskId}/unassign', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'unassignTask'])
            ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
            ->name('projects.tasks-v2.unassign');
        Route::post('/projects/{project}/tasks/assign-draftsman', [App\Http\Controllers\Construction\SurveyorToDraftsmanAssignmentController::class, 'store'])
            ->middleware('construction.permission:execution_task.manage,execution.manage,execution.edit')
            ->name('projects.tasks.assign-draftsman');
        Route::post('/projects/{project}/drafting-jobs/{draftingJob}/review', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'reviewDraftingJob'])
            ->middleware('construction.permission:drafting.manage,drawing_approval.manage,drawing_approval.approve,execution_task.manage')
            ->name('projects.drafting-jobs.review');
        Route::post('/projects/{project}/drawing-approvals/assign-admin', [App\Http\Controllers\Construction\DrawingApprovalAssignmentController::class, 'store'])
            ->middleware('construction.permission:drawing_approval.assign_admin')
            ->name('projects.drawing-approvals.assign-admin');
        Route::post('/projects/{project}/assign-senior-survey', [App\Http\Controllers\Construction\ProjectSeniorSurveyAssignmentController::class, 'store'])
            ->middleware('construction.permission:project.manage,project_team.manage,project_team.create,project_team.edit')
            ->name('projects.assign-senior-survey');
        Route::post('/projects/{project}/tasks-v2/{taskId}/review-survey', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'reviewSurvey'])
            ->middleware('construction.permission:execution_task.manage,survey_submission.review')
            ->name('projects.tasks-v2.review-survey');
        Route::post('/projects/{project}/tasks-v2/submit-draft', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'submitDraftDrawing'])
            ->middleware('construction.permission:drafting.manage,document.manage,execution_task.manage')
            ->name('projects.tasks-v2.submit-draft');

        Route::get('/survey', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'index'])
            ->middleware('construction.permission:survey_plan.manage,survey_submission.review')
            ->name('survey.index');
        Route::post('/survey/plans', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'storePlan'])
            ->middleware('construction.permission:survey_plan.manage')
            ->name('survey.plans.store');
        Route::put('/survey/plans/{surveyPlan}', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'updatePlan'])
            ->middleware('construction.permission:survey_plan.manage')
            ->name('survey.plans.update');
       Route::post(
    '/survey/plans/{surveyPlan}/members/{surveyPlanMember}/checklist-works',
    [
        App\Http\Controllers\SuperAdmin\Construction\SurveyController::class,
        'storeChecklistWorks',
    ]
)
    ->middleware('construction.permission:survey_plan.manage')
    ->name('survey.plans.members.checklist-works.store');
            Route::patch('/survey/plans/{surveyPlan}/status', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'updatePlanStatus'])
    ->middleware('construction.permission:survey_plan.manage')
    ->name('survey.plans.status.update');

Route::post('/survey/plans/{surveyPlan}/documents', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'uploadPlanDocuments'])
    ->middleware('construction.permission:document.manage')
    ->name('survey.plans.documents.store');

Route::delete('/survey/plans/{surveyPlan}/documents/{document}', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'deletePlanDocument'])
    ->middleware('construction.permission:document.manage')
    ->name('survey.plans.documents.destroy');

        Route::post('/survey/submissions/{submission}/review', [App\Http\Controllers\SuperAdmin\Construction\SurveyController::class, 'reviewSubmission'])
            ->middleware('construction.permission:survey_submission.review')
            ->name('survey.submissions.review');

        Route::get('/drafting', [App\Http\Controllers\SuperAdmin\Construction\DraftingController::class, 'index'])
            ->middleware('construction.permission:drafting.manage,drawing_approval.manage')
            ->name('drafting.index');
        Route::post('/drafting/jobs', [App\Http\Controllers\SuperAdmin\Construction\DraftingController::class, 'createJob'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.jobs.store');
        Route::put('/drafting/jobs/{draftingJob}', [App\Http\Controllers\SuperAdmin\Construction\DraftingController::class, 'updateJob'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.jobs.update');
        Route::post('/drafting/jobs/{draftingJob}/revisions', [App\Http\Controllers\SuperAdmin\Construction\DraftingController::class, 'storeRevision'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.revisions.store');
        Route::post('/drafting/approvals/{drawingApproval}', [App\Http\Controllers\SuperAdmin\Construction\DraftingController::class, 'approveDrawing'])
            ->middleware('construction.permission:drawing_approval.manage,drawing_approval.approve')
            ->name('drafting.approvals.update');

        Route::get('/execution', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'index'])
            ->middleware('construction.permission:execution.manage,execution_task.manage,dpr.review,attendance.review')
            ->name('execution.index');
        Route::post('/execution/plans', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'storePlan'])
            ->middleware('construction.permission:execution.manage')
            ->name('execution.plans.store');
        Route::put('/execution/plans/{executionPlan}', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'updatePlan'])
            ->middleware('construction.permission:execution.manage')
            ->name('execution.plans.update');
        Route::post('/execution/tasks', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'storeTask'])
            ->middleware('construction.permission:execution.create')
            ->name('execution.tasks.store');
        Route::put('/execution/tasks/{task}', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'updateTask'])
            ->middleware('construction.permission:execution.edit,execution.task.update')
            ->name('execution.tasks.update');
        Route::post('/execution/tasks/{task}/assign', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'assignTask'])
            ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
            ->name('execution.tasks.assign');
        Route::post('/execution/tasks/{task}/progress', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'updateTaskProgress'])
            ->middleware('construction.permission:execution.task.update,execution.edit')
            ->name('execution.tasks.progress.update');
        Route::post('/execution/reports', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'storeDailyProgress'])
            ->middleware('construction.permission:dpr.manage')
            ->name('execution.reports.store');
        Route::post('/execution/reports/{report}/review', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'reviewDailyProgress'])
            ->middleware('construction.permission:dpr.review')
            ->name('execution.reports.review');
        Route::post('/execution/attendance/{attendance}/review', [App\Http\Controllers\SuperAdmin\Construction\ExecutionController::class, 'reviewAttendance'])
            ->middleware('construction.permission:attendance.review')
            ->name('execution.attendance.review');

        Route::get('/attendance', [App\Http\Controllers\SuperAdmin\Construction\AttendanceController::class, 'index'])
            ->middleware('construction.permission:attendance.view,attendance.review,attendance.details,attendance.manage')
            ->name('attendance.index');
        Route::get('/attendance/export', [App\Http\Controllers\SuperAdmin\Construction\AttendanceController::class, 'export'])
            ->middleware('construction.permission:attendance.export,attendance.manage')
            ->name('attendance.export');
        Route::get('/attendance/{attendance}', [App\Http\Controllers\SuperAdmin\Construction\AttendanceController::class, 'show'])
            ->middleware('construction.permission:attendance.details,attendance.view,attendance.review,attendance.manage')
            ->name('attendance.show');
        Route::post('/attendance/{attendance}/review', [App\Http\Controllers\SuperAdmin\Construction\AttendanceController::class, 'review'])
            ->middleware('construction.permission:attendance.review,attendance.manage')
            ->name('attendance.review');

        Route::get('/materials', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'index'])
            ->middleware('construction.permission:material.manage,purchase_request.manage,purchase_order.manage,material_receipt.manage,material_issue.manage,material_stock.manage')
            ->name('materials.index');
        Route::post('/materials/vendors', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storeVendor'])
            ->middleware('construction.permission:vendor.manage')
            ->name('materials.vendors.store');
        Route::post('/materials/materials', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storeMaterial'])
            ->middleware('construction.permission:material.manage')
            ->name('materials.materials.store');
        Route::post('/materials/purchase-requests', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storePurchaseRequest'])
            ->middleware('construction.permission:purchase_request.manage')
            ->name('materials.purchase_requests.store');
        Route::post('/materials/purchase-requests/{purchaseRequest}/review', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'reviewPurchaseRequest'])
            ->middleware('construction.permission:purchase_request.manage')
            ->name('materials.purchase_requests.review');
        Route::post('/materials/purchase-orders', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storePurchaseOrder'])
            ->middleware('construction.permission:purchase_order.manage')
            ->name('materials.purchase_orders.store');
        Route::post('/materials/receipts', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storeReceipt'])
            ->middleware('construction.permission:material_receipt.manage')
            ->name('materials.receipts.store');
        Route::post('/materials/issues', [App\Http\Controllers\SuperAdmin\Construction\MaterialsController::class, 'storeIssue'])
            ->middleware('construction.permission:material_issue.manage')
            ->name('materials.issues.store');

        Route::get('/vehicles', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'index'])
            ->middleware('construction.permission:vehicle.manage,vehicle_assignment.manage,vehicle_tracking.manage')
            ->name('vehicles.index');
        Route::post('/vehicles', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'storeVehicle'])
            ->middleware('construction.permission:vehicle.manage')
            ->name('vehicles.store');
        Route::post('/vehicles/assignments', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'storeAssignment'])
            ->middleware('construction.permission:vehicle_assignment.manage')
            ->name('vehicles.assignments.store');
        Route::post('/vehicles/assignments/return', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'returnAssignment'])
            ->middleware('construction.permission:vehicle_assignment.manage')
            ->name('vehicles.assignments.return');
        Route::post('/vehicles/pings', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'storePing'])
            ->middleware('construction.permission:vehicle_tracking.manage')
            ->name('vehicles.pings.store');
        Route::post('/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\SuperAdmin\Construction\VehiclesController::class, 'verifyFuelEntry'])
            ->middleware('construction.permission:vehicle.manage,vehicle_tracking.manage')
            ->name('vehicles.fuel-entries.verify');

        Route::get('/fuel-history', [App\Http\Controllers\SuperAdmin\Construction\FuelController::class, 'index'])
            ->middleware('construction.permission:fuel_entry.view')
            ->name('fuel.index');
        Route::get('/fuel-history/export', [App\Http\Controllers\SuperAdmin\Construction\FuelController::class, 'exportCsv'])
            ->middleware('construction.permission:fuel_entry.export')
            ->name('fuel.export');
        Route::get('/fuel-history/{id}', [App\Http\Controllers\SuperAdmin\Construction\FuelController::class, 'show'])
            ->middleware('construction.permission:fuel_entry.details')
            ->name('fuel.show');
        Route::post('/fuel-history/{id}/verify', [App\Http\Controllers\SuperAdmin\Construction\FuelController::class, 'verify'])
            ->middleware('construction.permission:fuel_entry.verify')
            ->name('fuel.verify');

        Route::get('/equipment', [App\Http\Controllers\SuperAdmin\Construction\EquipmentController::class, 'index'])
            ->middleware('construction.permission:equipment_tracking.manage,equipment_tracking.view,equipment.manage,equipment_allocation.manage,equipment_usage.manage')
            ->name('equipment.index');
        Route::post('/equipment', [App\Http\Controllers\SuperAdmin\Construction\EquipmentController::class, 'storeEquipment'])
            ->middleware('construction.permission:equipment.manage')
            ->name('equipment.store');
        Route::post('/equipment/allocations', [App\Http\Controllers\SuperAdmin\Construction\EquipmentController::class, 'storeAllocation'])
            ->middleware('construction.permission:equipment_allocation.manage')
            ->name('equipment.allocations.store');
        Route::post('/equipment/allocations/return', [App\Http\Controllers\SuperAdmin\Construction\EquipmentController::class, 'returnAllocation'])
            ->middleware('construction.permission:equipment_allocation.manage')
            ->name('equipment.allocations.return');
        Route::post('/equipment/usage', [App\Http\Controllers\SuperAdmin\Construction\EquipmentController::class, 'storeUsage'])
            ->middleware('construction.permission:equipment_usage.manage')
            ->name('equipment.usage.store');

        Route::get('/billing', [App\Http\Controllers\SuperAdmin\Construction\BillingController::class, 'index'])
            ->middleware('construction.permission:billing.view,billing.manage,billing_invoice.manage,billing_payment.manage')
            ->name('billing.index');
        Route::get('/billing/export-csv', [App\Http\Controllers\SuperAdmin\Construction\BillingController::class, 'exportCsv'])
            ->middleware('construction.permission:billing.view,billing.manage,billing_invoice.manage,billing_payment.manage')
            ->name('billing.export-csv');
        Route::post('/billing/invoices', [App\Http\Controllers\SuperAdmin\Construction\BillingController::class, 'storeInvoice'])
            ->middleware('construction.permission:billing_invoice.manage')
            ->name('billing.invoices.store');
        Route::put('/billing/invoices/{invoice}', [App\Http\Controllers\SuperAdmin\Construction\BillingController::class, 'updateInvoice'])
            ->middleware('construction.permission:billing_invoice.manage')
            ->name('billing.invoices.update');
        Route::post('/billing/payments', [App\Http\Controllers\SuperAdmin\Construction\BillingController::class, 'storePayment'])
            ->middleware('construction.permission:billing_payment.manage')
            ->name('billing.payments.store');

        Route::get('/handover', [App\Http\Controllers\SuperAdmin\Construction\HandoverController::class, 'index'])
            ->middleware('construction.permission:handover.manage,project_closure.manage')
            ->name('handover.index');
        Route::post('/handover', [App\Http\Controllers\SuperAdmin\Construction\HandoverController::class, 'store'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.store');
        Route::post('/handover/items/{item}', [App\Http\Controllers\SuperAdmin\Construction\HandoverController::class, 'updateItem'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.items.update');
        Route::post('/handover/{handover}/complete', [App\Http\Controllers\SuperAdmin\Construction\HandoverController::class, 'complete'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.complete');
        Route::post('/handover/{handover}/close', [App\Http\Controllers\SuperAdmin\Construction\HandoverController::class, 'close'])
            ->middleware('construction.permission:project_closure.manage')
            ->name('handover.close');
        Route::get('/documents/{document}/view', [App\Http\Controllers\Construction\DocumentController::class, 'view'])
            ->middleware('construction.permission:document.manage')
            ->name('documents.view');
        Route::get('/documents/{document}/download', [App\Http\Controllers\Construction\DocumentController::class, 'download'])
            ->middleware('construction.permission:document.manage')
            ->name('documents.download');
    });

Route::prefix('admin/construction')
    ->name('admin.construction.')
    ->middleware('admin')
    ->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Admin\Construction\DashboardController::class, 'index'])
            ->middleware('construction.permission:dashboard.view')
            ->name('dashboard');
        Route::get('/clients', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'index'])
            ->middleware('construction.permission:client.manage,client.view')
            ->name('clients.index');
        Route::post('/clients', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'store'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.store');
        Route::put('/clients/{client}', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'update'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.update');
        Route::post('/clients/{client}/status', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'updateStatus'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.status');
        Route::delete('/clients/{client}', [App\Http\Controllers\SuperAdmin\Construction\ClientController::class, 'destroy'])
            ->middleware('construction.permission:client.manage')
            ->name('clients.destroy');
        Route::get('/projects', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'index'])
            ->middleware('construction.permission:project.manage,project.view')
            ->name('projects.index');
        Route::get('/projects/create-meta', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'createMeta'])
            ->middleware('construction.permission:project.create')
            ->name('projects.create-meta');
        Route::get('/projects/next-code', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'nextProjectCode'])
            ->middleware('construction.permission:project.create')
            ->name('projects.next-code');
        Route::get('/projects/current-ip-location', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'currentIpLocation'])
            ->middleware('construction.permission:project.create')
            ->name('projects.current-ip-location');
        Route::post('/projects', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'store'])
            ->middleware('construction.permission:project.create')
            ->name('projects.store');
        Route::get('/projects/{project}', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'show'])
            ->middleware('construction.permission:project.manage,project.view')
            ->name('projects.show');
        Route::patch('/projects/{project}/scope-of-work', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'updateScopeOfWork'])
            ->middleware('construction.permission:project.edit,project.manage')
            ->name('projects.scope-of-work.update');
        Route::put('/projects/{project}/notifications', [App\Http\Controllers\SuperAdmin\Construction\ProjectController::class, 'updateNotifications'])
            ->middleware('construction.permission:notification.manage,project.edit,project.manage')
            ->name('projects.notifications.update');

        Route::post('/projects/{project}/workflow/submit-survey', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitSurvey'])->name('projects.workflow.submit-survey');
        Route::post('/projects/{project}/workflow/accept-drafting', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'acceptDrafting'])->name('projects.workflow.accept-drafting');
        Route::post('/projects/{project}/workflow/submit-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitDraftDrawing'])->name('projects.workflow.submit-draft');
        Route::post('/projects/{project}/workflow/verify-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'verifyAndSendToAccounts'])->name('projects.workflow.verify-draft');
        Route::post('/projects/{project}/workflow/submit-accounts', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitAccountsVerification'])->name('projects.workflow.submit-accounts');
        Route::post('/projects/{project}/workflow/supervisor-review', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'supervisorReview'])->name('projects.workflow.supervisor-review');
        Route::post('/projects/{project}/tasks', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'storeTask'])
            ->middleware('construction.permission:execution.create')
            ->name('projects.tasks.store');
        Route::post('/projects/{project}/tasks/assign-draftsman', [App\Http\Controllers\Construction\SurveyorToDraftsmanAssignmentController::class, 'store'])
            ->middleware('construction.permission:execution_task.manage,execution.manage,execution.edit')
            ->name('projects.tasks.assign-draftsman');
        Route::post('/projects/{project}/drafting-jobs/{draftingJob}/review', [App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController::class, 'reviewDraftingJob'])
            ->middleware('construction.permission:drafting.manage,drawing_approval.manage,drawing_approval.approve,execution_task.manage')
            ->name('projects.drafting-jobs.review');
        Route::post('/projects/{project}/drawing-approvals/assign-admin', [App\Http\Controllers\Construction\DrawingApprovalAssignmentController::class, 'store'])
            ->middleware('construction.permission:drawing_approval.assign_admin')
            ->name('projects.drawing-approvals.assign-admin');
        Route::post('/projects/{project}/assign-senior-survey', [App\Http\Controllers\Construction\ProjectSeniorSurveyAssignmentController::class, 'store'])
            ->middleware('construction.permission:project.manage,project_team.manage,project_team.create,project_team.edit')
            ->name('projects.assign-senior-survey');
        Route::put('/projects/{project}/tasks/{task}', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'updateTask'])
            ->middleware('construction.permission:execution.edit,execution.task.update')
            ->scopeBindings()
            ->name('projects.tasks.update');
        Route::delete('/projects/{project}/tasks/{task}', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'destroyTask'])
            ->middleware('construction.permission:execution.delete')
            ->scopeBindings()
            ->name('projects.tasks.destroy');
        Route::post('/projects/{project}/checklists', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'storeChecklistItem'])
            ->middleware('construction.permission:execution.create,execution.edit')
            ->name('projects.checklists.store');
        Route::put('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'updateChecklistItem'])
            ->middleware('construction.permission:execution.edit')
            ->name('projects.checklists.update');
        Route::patch('/projects/{project}/checklists/{checklist}/toggle', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'toggleChecklistItem'])
            ->middleware('construction.permission:execution.edit')
            ->name('projects.checklists.toggle');
        Route::delete('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'destroyChecklistItem'])
            ->middleware('construction.permission:execution.delete,execution.edit')
            ->name('projects.checklists.destroy');
        Route::post('/projects/{project}/checklists/seed-defaults', [App\Http\Controllers\Admin\Construction\ProjectController::class, 'seedDefaultChecklists'])
            ->middleware('construction.permission:execution.create,execution.edit')
            ->name('projects.checklists.seed-defaults');

        Route::get('/survey', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'index'])
            ->middleware('construction.permission:survey_plan.manage,survey_submission.review')
            ->name('survey.index');
        Route::post('/survey/plans', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'storePlan'])
            ->middleware('construction.permission:survey_plan.manage')
            ->name('survey.plans.store');
            Route::put('/survey/plans/{surveyPlan}', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'updatePlan'])
    ->middleware('construction.permission:survey_plan.manage')
    ->name('survey.plans.update');
Route::post(
    '/survey/plans/{surveyPlan}/members/{surveyPlanMember}/checklist-works',
    [
        App\Http\Controllers\Admin\Construction\SurveyController::class,
        'storeChecklistWorks',
    ]
)
    ->middleware('construction.permission:survey_plan.manage')
    ->name('survey.plans.members.checklist-works.store');
Route::patch('/survey/plans/{surveyPlan}/status', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'updatePlanStatus'])
    ->middleware('construction.permission:survey_plan.manage')
    ->name('survey.plans.status.update');

Route::post('/survey/plans/{surveyPlan}/documents', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'uploadPlanDocuments'])
    ->middleware('construction.permission:document.manage')
    ->name('survey.plans.documents.store');

Route::delete('/survey/plans/{surveyPlan}/documents/{document}', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'deletePlanDocument'])
    ->middleware('construction.permission:document.manage')
    ->name('survey.plans.documents.destroy');
        Route::post('/survey/submissions/{submission}/review', [App\Http\Controllers\Admin\Construction\SurveyController::class, 'reviewSubmission'])
            ->middleware('construction.permission:survey_submission.review')
            ->name('survey.submissions.review');

        Route::get('/drafting', [App\Http\Controllers\Admin\Construction\DraftingController::class, 'index'])
            ->middleware('construction.permission:drafting.manage,drawing_approval.manage')
            ->name('drafting.index');
        Route::post('/drafting/jobs', [App\Http\Controllers\Admin\Construction\DraftingController::class, 'createJob'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.jobs.store');
        Route::put('/drafting/jobs/{draftingJob}', [App\Http\Controllers\Admin\Construction\DraftingController::class, 'updateJob'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.jobs.update');
        Route::post('/drafting/jobs/{draftingJob}/revisions', [App\Http\Controllers\Admin\Construction\DraftingController::class, 'storeRevision'])
            ->middleware('construction.permission:drafting.manage')
            ->name('drafting.revisions.store');
        Route::post('/drafting/approvals/{drawingApproval}', [App\Http\Controllers\Admin\Construction\DraftingController::class, 'approveDrawing'])
            ->middleware('construction.permission:drawing_approval.manage,drawing_approval.approve')
            ->name('drafting.approvals.update');

        Route::get('/execution', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'index'])
            ->middleware('construction.permission:execution.manage,execution_task.manage,dpr.review,attendance.review')
            ->name('execution.index');
        Route::post('/execution/plans', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'storePlan'])
            ->middleware('construction.permission:execution.manage')
            ->name('execution.plans.store');
        Route::post('/execution/tasks', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'storeTask'])
            ->middleware('construction.permission:execution.create')
            ->name('execution.tasks.store');
        Route::post('/execution/tasks/{task}/assign', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'assignTask'])
            ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
            ->name('execution.tasks.assign');
        Route::post('/execution/tasks/{task}/progress', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'updateTaskProgress'])
            ->middleware('construction.permission:execution.task.update,execution.edit')
            ->name('execution.tasks.progress.update');
        Route::post('/execution/reports', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'storeDailyProgress'])
            ->middleware('construction.permission:dpr.manage')
            ->name('execution.reports.store');
        Route::post('/execution/reports/{report}/review', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'reviewDailyProgress'])
            ->middleware('construction.permission:dpr.review')
            ->name('execution.reports.review');
        Route::post('/execution/attendance/{attendance}/review', [App\Http\Controllers\Admin\Construction\ExecutionController::class, 'reviewAttendance'])
            ->middleware('construction.permission:attendance.review')
            ->name('execution.attendance.review');

        Route::get('/attendance', [App\Http\Controllers\Admin\Construction\AttendanceController::class, 'index'])
            ->middleware('construction.permission:attendance.view,attendance.review,attendance.details,attendance.manage')
            ->name('attendance.index');
        Route::get('/attendance/export', [App\Http\Controllers\Admin\Construction\AttendanceController::class, 'export'])
            ->middleware('construction.permission:attendance.export,attendance.manage')
            ->name('attendance.export');
        Route::get('/attendance/{attendance}', [App\Http\Controllers\Admin\Construction\AttendanceController::class, 'show'])
            ->middleware('construction.permission:attendance.details,attendance.view,attendance.review,attendance.manage')
            ->name('attendance.show');
        Route::post('/attendance/{attendance}/review', [App\Http\Controllers\Admin\Construction\AttendanceController::class, 'review'])
            ->middleware('construction.permission:attendance.review,attendance.manage')
            ->name('attendance.review');

        Route::get('/materials', [App\Http\Controllers\Admin\Construction\MaterialsController::class, 'index'])
            ->middleware('construction.permission:material.manage,purchase_request.manage,purchase_order.manage,material_receipt.manage,material_issue.manage,material_stock.manage')
            ->name('materials.index');
        Route::post('/materials/purchase-requests', [App\Http\Controllers\Admin\Construction\MaterialsController::class, 'storePurchaseRequest'])
            ->middleware('construction.permission:purchase_request.manage')
            ->name('materials.purchase_requests.store');
        Route::post('/materials/purchase-orders', [App\Http\Controllers\Admin\Construction\MaterialsController::class, 'storePurchaseOrder'])
            ->middleware('construction.permission:purchase_order.manage')
            ->name('materials.purchase_orders.store');
        Route::post('/materials/receipts', [App\Http\Controllers\Admin\Construction\MaterialsController::class, 'storeReceipt'])
            ->middleware('construction.permission:material_receipt.manage')
            ->name('materials.receipts.store');
        Route::post('/materials/issues', [App\Http\Controllers\Admin\Construction\MaterialsController::class, 'storeIssue'])
            ->middleware('construction.permission:material_issue.manage')
            ->name('materials.issues.store');

        Route::get('/vehicles', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'index'])
            ->middleware('construction.permission:vehicle.manage,vehicle_assignment.manage,vehicle_tracking.manage')
            ->name('vehicles.index');
        Route::post('/vehicles', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'storeVehicle'])
            ->middleware('construction.permission:vehicle.manage')
            ->name('vehicles.store');
        Route::post('/vehicles/assignments', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'storeAssignment'])
            ->middleware('construction.permission:vehicle_assignment.manage')
            ->name('vehicles.assignments.store');
        Route::post('/vehicles/assignments/return', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'returnAssignment'])
            ->middleware('construction.permission:vehicle_assignment.manage')
            ->name('vehicles.assignments.return');
        Route::post('/vehicles/pings', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'storePing'])
            ->middleware('construction.permission:vehicle_tracking.manage')
            ->name('vehicles.pings.store');
        Route::post('/vehicles/fuel-entries/{id}/verify', [App\Http\Controllers\Admin\Construction\VehiclesController::class, 'verifyFuelEntry'])
            ->middleware('construction.permission:vehicle.manage,vehicle_tracking.manage')
            ->name('vehicles.fuel-entries.verify');

        Route::get('/fuel-history', [App\Http\Controllers\Admin\Construction\FuelController::class, 'index'])
            ->middleware('construction.permission:fuel_entry.view')
            ->name('fuel.index');
        Route::get('/fuel-history/export', [App\Http\Controllers\Admin\Construction\FuelController::class, 'exportCsv'])
            ->middleware('construction.permission:fuel_entry.export')
            ->name('fuel.export');
        Route::get('/fuel-history/{id}', [App\Http\Controllers\Admin\Construction\FuelController::class, 'show'])
            ->middleware('construction.permission:fuel_entry.details')
            ->name('fuel.show');
        Route::post('/fuel-history/{id}/verify', [App\Http\Controllers\Admin\Construction\FuelController::class, 'verify'])
            ->middleware('construction.permission:fuel_entry.verify')
            ->name('fuel.verify');

        Route::get('/equipment', [App\Http\Controllers\Admin\Construction\EquipmentController::class, 'index'])
            ->middleware('construction.permission:equipment_tracking.manage,equipment_tracking.view,equipment.manage,equipment_allocation.manage,equipment_usage.manage')
            ->name('equipment.index');
        Route::post('/equipment', [App\Http\Controllers\Admin\Construction\EquipmentController::class, 'storeEquipment'])
            ->middleware('construction.permission:equipment.manage')
            ->name('equipment.store');
        Route::post('/equipment/allocations', [App\Http\Controllers\Admin\Construction\EquipmentController::class, 'storeAllocation'])
            ->middleware('construction.permission:equipment_allocation.manage')
            ->name('equipment.allocations.store');
        Route::post('/equipment/allocations/return', [App\Http\Controllers\Admin\Construction\EquipmentController::class, 'returnAllocation'])
            ->middleware('construction.permission:equipment_allocation.manage')
            ->name('equipment.allocations.return');
        Route::post('/equipment/usage', [App\Http\Controllers\Admin\Construction\EquipmentController::class, 'storeUsage'])
            ->middleware('construction.permission:equipment_usage.manage')
            ->name('equipment.usage.store');

        Route::get('/billing', [App\Http\Controllers\Admin\Construction\BillingController::class, 'index'])
            ->middleware('construction.permission:billing.view,billing.manage,billing_invoice.manage,billing_payment.manage')
            ->name('billing.index');
        Route::get('/billing/export-csv', [App\Http\Controllers\Admin\Construction\BillingController::class, 'exportCsv'])
            ->middleware('construction.permission:billing.view,billing.manage,billing_invoice.manage,billing_payment.manage')
            ->name('billing.export-csv');
        Route::post('/billing/invoices', [App\Http\Controllers\Admin\Construction\BillingController::class, 'storeInvoice'])
            ->middleware('construction.permission:billing_invoice.manage')
            ->name('billing.invoices.store');
        Route::post('/billing/payments', [App\Http\Controllers\Admin\Construction\BillingController::class, 'storePayment'])
            ->middleware('construction.permission:billing_payment.manage')
            ->name('billing.payments.store');

        Route::get('/handover', [App\Http\Controllers\Admin\Construction\HandoverController::class, 'index'])
            ->middleware('construction.permission:handover.manage,project_closure.manage')
            ->name('handover.index');
        Route::post('/handover', [App\Http\Controllers\Admin\Construction\HandoverController::class, 'store'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.store');
        Route::post('/handover/items/{item}', [App\Http\Controllers\Admin\Construction\HandoverController::class, 'updateItem'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.items.update');
        Route::post('/handover/{handover}/complete', [App\Http\Controllers\Admin\Construction\HandoverController::class, 'complete'])
            ->middleware('construction.permission:handover.manage')
            ->name('handover.complete');
        Route::post('/handover/{handover}/close', [App\Http\Controllers\Admin\Construction\HandoverController::class, 'close'])
            ->middleware('construction.permission:project_closure.manage')
            ->name('handover.close');
        Route::get('/documents/{document}/view', [App\Http\Controllers\Construction\DocumentController::class, 'view'])
            ->middleware('construction.permission:document.manage')
            ->name('documents.view');
        Route::get('/documents/{document}/download', [App\Http\Controllers\Construction\DocumentController::class, 'download'])
            ->middleware('construction.permission:document.manage')
            ->name('documents.download');
    });
/** CONSTRUCTION ERP ROUTES END HERE **/

/** CALLING TEAM ROUTES START HERE **/
Route::prefix('calling-team')->group(function () {
    Route::middleware('authorized:callingteam')->group(function () {
        Route::get('/login', [CallingTeamAuthController::class, 'login'])->name('callingteam.login');
        Route::post('/verify', [CallingTeamAuthController::class, 'verify'])->name('callingteam.verify');
    });

    Route::middleware(['callingteam'])->group(function () {
        Route::get('/dashboard', [CallingTeamPortalController::class, 'dashboard'])->name('callingteam.dashboard');
        Route::get('/profile', [CallingTeamPortalController::class, 'userProfile'])->name('callingteam.profile');
        Route::post('/profile-update', [CallingTeamPortalController::class, 'userProfileUpdate'])->name('callingteam.profile.update');
        Route::post('/profile/photo/update', [CallingTeamPortalController::class, 'userProfilePhotoUpdate'])->name('callingteam.profile.photo.update');
        Route::post('/profile/photo/remove', [CallingTeamPortalController::class, 'userProfilePhotoRemove'])->name('callingteam.profile.photo.remove');
        Route::post('/profile/password/update', [CallingTeamPortalController::class, 'userProfilePasswordUpdate'])->name('callingteam.profile.password.update');
        Route::get('/applications', [CallingTeamPortalController::class, 'listApplications'])->name('callingteam.applications.list');
        Route::get('/applications/{application}', [CallingTeamPortalController::class, 'show'])->name('callingteam.applications.show');
        Route::patch('/applications/{application}/call-outcome', [CallingTeamPortalController::class, 'updateCallOutcome'])->name('callingteam.applications.call-outcome');
        Route::patch('/applications/{application}/schedule-interview', [CallingTeamPortalController::class, 'scheduleInterview'])->name('callingteam.applications.schedule-interview');
        Route::patch('/applications/{application}/final-decision', [CallingTeamPortalController::class, 'finalDecision'])->name('callingteam.applications.final-decision');

        Route::get('/api/notifications/unread-count', [App\Http\Controllers\Admin\AdminController::class, 'notificationsUnreadCount'])->name('callingteam.api.notifications.unread_count');
        Route::get('/api/notifications/list', [App\Http\Controllers\Admin\AdminController::class, 'notificationsList'])->name('callingteam.api.notifications.list');
        Route::patch('/api/notifications/{notification}/read', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkRead'])->name('callingteam.api.notifications.read');
        Route::patch('/api/notifications/{notification}/unread', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkUnread'])->name('callingteam.api.notifications.unread');
        Route::patch('/api/notifications/read-all', [App\Http\Controllers\Admin\AdminController::class, 'notificationsMarkAllRead'])->name('callingteam.api.notifications.read_all');
        Route::delete('/api/notifications/delete-all', [App\Http\Controllers\Admin\AdminController::class, 'notificationsDeleteAll'])->name('callingteam.api.notifications.delete_all');
        Route::delete('/api/notifications/{notification}', [App\Http\Controllers\Admin\AdminController::class, 'notificationsDelete'])->name('callingteam.api.notifications.delete');

        Route::post('/logout', [CallingTeamPortalController::class, 'logout'])->name('callingteam.logout');
    });
});
/** CALLING TEAM ROUTES END HERE **/

/** MEMBER ROUTES START HERE **/
Route::prefix('member')->middleware(['member'])->group(function () {
    // Profile routes
    Route::redirect('/dashboard', '/member/construction/dashboard')->name('member.dashboard');
    Route::redirect('/projects', '/member/construction/projects')->name('member.projects');
    Route::redirect('/tasks', '/member/construction/execution')->name('member.tasks');
    Route::redirect('/tasks/dashboard', '/member/construction/execution')->name('member.task.dashboard');
    Route::redirect('/tasks/tasklist', '/member/construction/execution')->name('member.task.tasklist');

    Route::post('/checkin', [App\Http\Controllers\Member\CheckInOutController::class, 'checkIn'])->name('member.checkin');
    Route::post('/checkout', [App\Http\Controllers\Member\CheckInOutController::class, 'checkOut'])->name('member.checkout');
    Route::post('/logout', [App\Http\Controllers\Admin\AdminController::class, 'logout'])->name('member.logout');
    Route::get('/profile', [App\Http\Controllers\Member\MemberTaskController::class, 'userProfile'])->name('member.profile');
    Route::post('/profile-update', [App\Http\Controllers\Member\MemberTaskController::class, 'userProfileUpdate'])->name('member.profile.update');
    Route::post('/profile/photo/update', [App\Http\Controllers\Member\MemberTaskController::class, 'userProfilePhotoUpdate'])->name('member.profile.photo.update');
    Route::post('/profile/password/update', [App\Http\Controllers\Member\MemberTaskController::class, 'userProfilePasswordUpdate'])->name('member.profile.password.update');
    Route::post('/profile/photo/remove', [App\Http\Controllers\Member\MemberTaskController::class, 'userProfilePhotoRemove'])->name('member.profile.photo.remove');

    Route::prefix('construction')
        ->name('member.construction.')
        ->group(function () {
            Route::get('/dashboard', [App\Http\Controllers\Member\ConstructionController::class, 'dashboard'])
                ->middleware('construction.permission:dashboard.view,execution_task.manage,dpr.manage,attendance.manage,drafting.manage,project.view')
                ->name('dashboard');
            Route::get('/projects', [App\Http\Controllers\Member\ConstructionController::class, 'projects'])
                ->middleware('construction.permission:dashboard.view,execution_task.manage,dpr.manage,attendance.manage,drafting.manage,project.view')
                ->name('projects.index');
            Route::get('/projects/{project}', [App\Http\Controllers\Member\ConstructionController::class, 'showProject'])
                ->middleware('construction.permission:dashboard.view,execution_task.manage,dpr.manage,attendance.manage,drafting.manage,project.view')
                ->name('projects.show');
            Route::post('/projects/{project}/tasks/{taskId}/status', [App\Http\Controllers\Member\ConstructionController::class, 'updateProjectTaskStatus'])
                ->middleware('construction.permission:execution.task.update,execution_task.manage,execution.edit,execution.manage,survey.submit,survey.create,survey_plan.manage,drafting.manage')
                ->name('projects.tasks.status');
            Route::put('/projects/{project}/tasks/{taskId}', [App\Http\Controllers\Member\ConstructionController::class, 'updateProjectTask'])
                ->middleware('construction.permission:execution.edit,execution.task.update,execution_task.manage,execution.manage')
                ->name('projects.tasks.update');
            Route::delete('/projects/{project}/tasks/{taskId}', [App\Http\Controllers\Member\ConstructionController::class, 'destroyProjectTask'])
                ->middleware('construction.permission:execution.delete,execution.manage')
                ->name('projects.tasks.destroy');
            Route::post('/projects/{project}/tasks/{taskId}/transfer', [App\Http\Controllers\Member\ConstructionController::class, 'transferProjectTask'])
                ->middleware('construction.permission:execution.edit,execution_task.manage,execution.manage')
                ->name('projects.tasks.transfer');
            Route::post('/projects/{project}/checklists', [App\Http\Controllers\Member\ConstructionController::class, 'storeChecklistItem'])
                ->middleware('construction.permission:execution.create,execution.edit,execution_task.manage,execution.task.update,execution.manage,survey_plan.manage,survey.create,survey.submit')
                ->name('projects.checklists.store');
            Route::put('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\Member\ConstructionController::class, 'updateChecklistItem'])
                ->middleware('construction.permission:execution.edit,execution_task.manage,execution.task.update,execution.manage,survey_plan.manage,survey.create,survey.submit')
                ->name('projects.checklists.update');
            Route::patch('/projects/{project}/checklists/{checklist}/toggle', [App\Http\Controllers\Member\ConstructionController::class, 'toggleChecklistItem'])
                ->middleware('construction.permission:execution.create,execution.edit,execution_task.manage,execution.task.update,execution.manage,survey_plan.manage,survey.create,survey.submit,drafting.manage')
                ->name('projects.checklists.toggle');
            Route::delete('/projects/{project}/checklists/{checklist}', [App\Http\Controllers\Member\ConstructionController::class, 'destroyChecklistItem'])
                ->middleware('construction.permission:execution.delete,execution.edit,execution_task.manage,execution.manage')
                ->name('projects.checklists.destroy');
            Route::patch('/projects/{project}/scope-of-work', [App\Http\Controllers\Member\ConstructionController::class, 'updateScopeOfWork'])
                ->middleware('construction.permission:project.edit,project.manage')
                ->name('projects.scope-of-work.update');
            Route::post('/projects/{project}/tasks-v2/submit-draft', [App\Http\Controllers\Member\ConstructionController::class, 'submitProjectDraftDrawing'])
                ->middleware('construction.permission:drafting.manage,document.manage,execution_task.manage,execution.manage')
                ->name('projects.tasks-v2.submit-draft');
            Route::post('/projects/{project}/tasks-v2/{taskId}/review-survey', [App\Http\Controllers\Member\ConstructionController::class, 'reviewProjectSurvey'])
                ->middleware('construction.permission:drafting.manage,survey_submission.review,execution_task.manage,execution.manage')
                ->name('projects.tasks-v2.review-survey');
            Route::post('/projects/{project}/drafting-jobs/{draftingJob}/review', [App\Http\Controllers\Member\ConstructionController::class, 'reviewProjectDraftingJob'])
                ->middleware('construction.permission:drawing_approval.manage,drawing_approval.approve,execution_task.manage,execution.manage')
                ->name('projects.drafting-jobs.review');
            Route::post('/projects/{project}/drawing-approvals/assign-admin', [App\Http\Controllers\Construction\DrawingApprovalAssignmentController::class, 'store'])
                ->middleware('construction.permission:drawing_approval.assign_admin,drawing_approval.manage')
                ->name('projects.drawing-approvals.assign-admin');

            Route::post('/projects/{project}/workflow/submit-survey', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitSurvey'])->name('projects.workflow.submit-survey');
            Route::post('/projects/{project}/workflow/accept-drafting', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'acceptDrafting'])->name('projects.workflow.accept-drafting');
            Route::post('/projects/{project}/workflow/submit-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitDraftDrawing'])->name('projects.workflow.submit-draft');
            Route::post('/projects/{project}/workflow/verify-draft', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'verifyAndSendToAccounts'])->name('projects.workflow.verify-draft');
            Route::post('/projects/{project}/workflow/submit-accounts', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'submitAccountsVerification'])->name('projects.workflow.submit-accounts');
            Route::post('/projects/{project}/workflow/supervisor-review', [App\Http\Controllers\Construction\ProjectWorkflowController::class, 'supervisorReview'])->name('projects.workflow.supervisor-review');
            Route::get('/execution', [App\Http\Controllers\Member\ConstructionController::class, 'execution'])
                ->middleware('construction.permission:execution_task.manage,dpr.manage,attendance.manage,drafting.manage')
                ->name('execution.index');
            Route::get('/attendance', [App\Http\Controllers\Member\Construction\AttendanceController::class, 'index'])
                ->middleware('construction.permission:attendance.view,attendance.review,attendance.details,attendance.manage,attendance.mark')
                ->name('attendance.index');
            Route::get('/attendance/export', [App\Http\Controllers\Member\Construction\AttendanceController::class, 'export'])
                ->middleware('construction.permission:attendance.export,attendance.manage')
                ->name('attendance.export');
            Route::post('/attendance/check-in', [App\Http\Controllers\Member\ConstructionController::class, 'attendanceCheckIn'])
                ->middleware('construction.permission:attendance.mark,attendance.manage')
                ->name('attendance.checkin');
            Route::get('/attendance/{attendance}', [App\Http\Controllers\Member\Construction\AttendanceController::class, 'show'])
                ->middleware('construction.permission:attendance.details,attendance.view,attendance.review,attendance.manage,attendance.mark')
                ->name('attendance.show');
            Route::post('/attendance/{attendance}/review', [App\Http\Controllers\Member\Construction\AttendanceController::class, 'review'])
                ->middleware('construction.permission:attendance.review,attendance.manage')
                ->name('attendance.review');
            Route::post('/attendance/{attendance}/check-out', [App\Http\Controllers\Member\ConstructionController::class, 'attendanceCheckOut'])
                ->middleware('construction.permission:attendance.mark,attendance.manage')
                ->name('attendance.checkout');
            Route::post('/tasks/{task}/progress', [App\Http\Controllers\Member\ConstructionController::class, 'updateTaskProgress'])
                ->middleware('construction.permission:execution_task.manage')
                ->name('tasks.progress.update');
            Route::post('/reports', [App\Http\Controllers\Member\ConstructionController::class, 'submitDailyProgress'])
                ->middleware('construction.permission:dpr.manage')
                ->name('reports.store');

            Route::get('/materials', [App\Http\Controllers\Member\ConstructionController::class, 'materials'])
                ->middleware('construction.permission:material_issue.manage,material_stock.manage')
                ->name('materials.index');
            Route::post('/materials/issues', [App\Http\Controllers\Member\ConstructionController::class, 'submitMaterialIssue'])
                ->middleware('construction.permission:material_issue.manage')
                ->name('materials.issues.store');

            Route::get('/vehicles', [App\Http\Controllers\Member\Construction\VehiclesController::class, 'index'])
                ->middleware('construction.permission:vehicle_tracking.manage')
                ->name('vehicles.index');
            Route::post('/vehicles/pings', [App\Http\Controllers\Member\Construction\VehiclesController::class, 'storePing'])
                ->middleware('construction.permission:vehicle_tracking.manage')
                ->name('vehicles.pings.store');

            Route::get('/equipment', [App\Http\Controllers\Member\Construction\EquipmentController::class, 'index'])
                ->middleware('construction.permission:equipment_allocation.manage,equipment_usage.manage')
                ->name('equipment.index');
            Route::post('/equipment/allocations/return', [App\Http\Controllers\Member\Construction\EquipmentController::class, 'returnAllocation'])
                ->middleware('construction.permission:equipment_allocation.manage')
                ->name('equipment.allocations.return');
            Route::post('/equipment/usage', [App\Http\Controllers\Member\Construction\EquipmentController::class, 'storeUsage'])
                ->middleware('construction.permission:equipment_usage.manage')
                ->name('equipment.usage.store');

            Route::get('/handover', [App\Http\Controllers\Member\Construction\HandoverController::class, 'index'])
                ->middleware('construction.permission:handover.manage')
                ->name('handover.index');
            Route::post('/handover/items/{item}', [App\Http\Controllers\Member\Construction\HandoverController::class, 'updateItem'])
                ->middleware('construction.permission:handover.manage')
                ->name('handover.items.update');
            Route::get('/documents/{document}/view', [App\Http\Controllers\Construction\DocumentController::class, 'view'])
                ->middleware('construction.permission:document.manage')
                ->name('documents.view');
            Route::get('/documents/{document}/download', [App\Http\Controllers\Construction\DocumentController::class, 'download'])
                ->middleware('construction.permission:document.manage')
                ->name('documents.download');
        });

    // Candidate Job Portal Routes
    Route::redirect('/jobs', '/member/construction/dashboard')->name('member.jobs.index');
    Route::redirect('/jobs/{job}', '/member/construction/dashboard')->name('member.jobs.show');
    Route::post('/jobs/{job}/apply', [App\Http\Controllers\Member\CandidateJobController::class, 'apply'])->name('member.jobs.apply');
    Route::get('/api/profile-completion', [App\Http\Controllers\Member\CandidateJobController::class, 'profileCompletion'])->name('member.api.profile-completion');
    Route::redirect('/my-applications', '/member/construction/dashboard')->name('member.applications.index');
    Route::delete('/applications/{application}/withdraw', [App\Http\Controllers\Member\CandidateJobController::class, 'withdraw'])->name('member.applications.withdraw');

    Route::get('/notifications', [App\Http\Controllers\Member\NotificationController::class, 'index'])->name('member.notifications.index');
    Route::get('/notifications/preferences', [App\Http\Controllers\Member\NotificationController::class, 'preferences'])->name('member.notifications.preferences');
    Route::put('/notifications/preferences', [App\Http\Controllers\Member\NotificationController::class, 'updatePreferences'])->name('member.notifications.preferences.update');

    Route::get('/api/notifications/unread-count', [App\Http\Controllers\Member\NotificationController::class, 'notificationsUnreadCount'])->name('member.api.notifications.unread_count');
    Route::get('/api/notifications/list', [App\Http\Controllers\Member\NotificationController::class, 'notificationsList'])->name('member.api.notifications.list');
    Route::patch('/api/notifications/{notification}/read', [App\Http\Controllers\Member\NotificationController::class, 'notificationsMarkRead'])->name('member.api.notifications.read');
    Route::patch('/api/notifications/{notification}/unread', [App\Http\Controllers\Member\NotificationController::class, 'notificationsMarkUnread'])->name('member.api.notifications.unread');
    Route::patch('/api/notifications/read-all', [App\Http\Controllers\Member\NotificationController::class, 'notificationsMarkAllRead'])->name('member.api.notifications.read_all');
    Route::delete('/api/notifications/delete-all', [App\Http\Controllers\Member\NotificationController::class, 'notificationsDeleteAll'])->name('member.api.notifications.delete_all');
    Route::delete('/api/notifications/{notification}', [App\Http\Controllers\Member\NotificationController::class, 'notificationsDelete'])->name('member.api.notifications.delete');
});
/** MEMBER ROUTES END HERE **/

/** PUBLIC ROUTES START HERE **/
Route::get('/sitemap.xml', [App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/', [HomeController::class, 'authShowPage'])->name('home');
Route::get('/homepage', [HomeController::class, 'showHomepage'])->name('homepage');
Route::get('/jobs', [HomeController::class, 'jobs'])->name('jobs.index');
Route::get('/companies', [HomeController::class, 'companies'])->name('companies.index');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact.show');
Route::post('/contact', [HomeController::class, 'submitContact'])->name('contact.submit');
Route::get('/privacy', [HomeController::class, 'privacyPolicy'])->name('privacy');
Route::get('/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy.policy');
Route::get('/terms', [HomeController::class, 'termsAndConditions'])->name('terms');
Route::get('/terms-and-conditions', [HomeController::class, 'termsAndConditions'])->name('terms.conditions');

// Hindi (hi) public routes
Route::redirect('/hi', '/hi/homepage', 301)->name('hi.home');
Route::get('/hi/homepage', [HomeController::class, 'showHomepage'])->name('hi.homepage');
Route::get('/hi/jobs', [HomeController::class, 'jobs'])->name('hi.jobs.index');
Route::get('/hi/companies', [HomeController::class, 'companies'])->name('hi.companies.index');
Route::get('/hi/about', [HomeController::class, 'about'])->name('hi.about');
Route::get('/hi/contact', [HomeController::class, 'contact'])->name('hi.contact.show');
Route::get('/hi/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('hi.privacy.policy');
Route::get('/hi/terms-and-conditions', [HomeController::class, 'termsAndConditions'])->name('hi.terms.conditions');
Route::get('/register', function() {
    return Inertia::render('Register');
})->name('register');
Route::get('/login', [AdminAuthController::class, 'login'])->name('login');
Route::get('/auth/session-status', [AdminAuthController::class, 'sessionStatus'])
    ->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class, \App\Http\Middleware\SeoMetadataMiddleware::class])
    ->name('auth.session.status');
Route::post('/verify', [AdminAuthController::class, 'verify'])->name('auth.login');
Route::post('/member-verify', [AdminAuthController::class, 'memberVerify'])->name('member.verify');
Route::redirect('/admin/login', '/login')->name('admin.login');
Route::redirect('/member/login', '/login')->name('doer.login');
Route::get('/surveyor/login', [AdminAuthController::class, 'login'])->name('surveyor.login');
Route::get('/driver/login', [AdminAuthController::class, 'login'])->name('driver.login');
Route::get('/draftman/login', [AdminAuthController::class, 'login'])->name('draftman.login');

// Global Emulation / Impersonation Routes
Route::post('/emulate/start', [EmulationController::class, 'start'])->name('emulate.start');
Route::post('/emulate/exit', [EmulationController::class, 'exit'])->name('emulate.exit');
Route::post('/emulate/switch-role', [EmulationController::class, 'switchRole'])->name('emulate.switch_role');

// Password Reset Routes
Route::get('/forget-password', [HomeController::class, 'forgetPassword'])->name('password.request');
Route::redirect('/forgot-password', '/forget-password');
Route::get('/super-forget-password', [HomeController::class, 'superForgetPassword'])->name('super.password.request');
Route::post('/check-email', [HomeController::class, 'checkEmail'])->name('auth.checkEmail');
Route::post('/super-check-email', [HomeController::class, 'superCheckEmail'])->name('super.auth.checkEmail');
Route::post('/forgot-password', [HomeController::class, 'sendResetLink'])->name('password.email');
Route::post('/super-forgot-password', [HomeController::class, 'superSendResetLink'])->name('super.password.email');
Route::get('/reset-password/{token}', [HomeController::class, 'showResetForm'])->name('password.reset');
Route::get('/super-reset-password/{token}', [HomeController::class, 'superShowResetForm'])->name('super.password.reset');
Route::post('/reset-password', [HomeController::class, 'resetPassword'])->name('password.update');
Route::post('/super-reset-password', [HomeController::class, 'superResetPassword'])->name('super.password.update');
/** PUBLIC ROUTES END HERE **/



/** UTILITY ROUTES START HERE **/
Route::get('/migrate', function () {
    Artisan::call('migrate');
    return response()->json(['migrated']);
});


Route::get('seed', function () {
    Artisan::call('db:seed');
    return response()->json(['seeded']);
});

Route::get('/clear', function () {
    Artisan::call('cache:clear');
    Artisan::call('route:cache');
    Artisan::call('view:clear');
    Artisan::call('optimize:clear');
    return 'Application cache has been cleared';
});

/** UTILITY ROUTES END HERE **/
