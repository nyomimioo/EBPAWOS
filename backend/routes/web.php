<?php

use App\Http\Controllers\Auth\EmployeeInvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Web\AddressLocationController;
use App\Http\Controllers\Web\ApprovalRouteController;
use App\Http\Controllers\Web\AuditLogController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DepartmentController;
use App\Http\Controllers\Web\DepartmentHrWorkAllocationController;
use App\Http\Controllers\Web\DepartmentManagerAssignmentController;
use App\Http\Controllers\Web\EmployeeRegistrationController;
use App\Http\Controllers\Web\EmployeeRegistrationReviewController;
use App\Http\Controllers\Web\EmployeeRegistrationSettingsController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\OfficerActingAssignmentController;
use App\Http\Controllers\Web\OfficerWorkAllocationController;
use App\Http\Controllers\Web\PositionController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ReportsController;
use App\Http\Controllers\Web\RequestController;
use App\Http\Controllers\Web\RequestFormSchemaController;
use App\Http\Controllers\Web\RequestTypeController;
use App\Http\Controllers\Web\RoleContextController;
use App\Http\Controllers\Web\RolePermissionController;
use App\Http\Controllers\Web\SystemMessageController;
use App\Http\Controllers\Web\SystemSettingController;
use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\WorkflowController;
use App\Http\Controllers\Web\WorkflowExecutionController;
use App\Http\Controllers\Web\WorkflowRuleConditionController;
use App\Http\Controllers\Web\WorkflowRuleController;
use App\Http\Controllers\Web\WorkflowStepController;
use App\Http\Controllers\Web\WorkflowVersionController;
use Illuminate\Support\Facades\Route;

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])
        ->name('password.request');

    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])
        ->name('password.reset');

    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::get('/employee-invitations/{token}', [EmployeeInvitationController::class, 'show'])
        ->where('token', '[a-f0-9]{64}')
        ->name('employee-invitations.show');

    Route::post('/employee-invitations/{token}/activate', [EmployeeInvitationController::class, 'activate'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware('throttle:6,1')
        ->name('employee-invitations.activate');

    Route::post('/employee-invitations/{token}/resend', [EmployeeInvitationController::class, 'resend'])
        ->where('token', '[a-f0-9]{64}')
        ->middleware('throttle:3,1')
        ->name('employee-invitations.resend');
});

Route::get('/', fn () => redirect()->route(
    auth()->check() ? 'dashboard' : 'login'
))->name('home');

// Authenticated routes
Route::middleware(['auth', 'selected.role'])->group(function () {

    Route::post('/locale', [LocaleController::class, 'update'])
        ->name('locale.update');

    Route::get('/role-context', [RoleContextController::class, 'show'])
        ->name('role-context.show');

    Route::post('/role-context', [RoleContextController::class, 'store'])
        ->name('role-context.store');

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('can:notifications.view')
        ->name('notifications.index');

    Route::get('/requests', [RequestController::class, 'index'])
        ->middleware('can:requests.view')
        ->name('requests.index');

    Route::get('/requests/create', [RequestController::class, 'create'])
        ->middleware('can:requests.submit')
        ->name('requests.create');

    Route::post('/requests', [RequestController::class, 'store'])
        ->middleware('can:requests.submit')
        ->name('requests.store');

    Route::get('/requests/departments/{department}/positions', [
        RequestController::class,
        'departmentPositions',
    ])
        ->whereNumber('department')
        ->name('requests.department-positions');

    Route::post('/requests/{employeeRequest}/resubmit', [RequestController::class, 'resubmit'])
        ->whereNumber('employeeRequest')
        ->middleware('can:requests.resubmit')
        ->name('requests.resubmit');

    Route::post('/requests/{employeeRequest}/recover-leave-approval-sequence', [
        WorkflowExecutionController::class,
        'recoverLeaveApprovalSequence',
    ])
        ->whereNumber('employeeRequest')
        ->middleware('can:workflows.update')
        ->name('requests.recover-leave-approval-sequence');

    Route::get('/requests/{employeeRequest}', [RequestController::class, 'show'])
        ->whereNumber('employeeRequest')
        ->middleware('can:requests.view')
        ->name('requests.show');

    Route::get('/tasks', [WorkflowExecutionController::class, 'index'])
        ->middleware('can:approvals.view')
        ->name('tasks.index');

    Route::get('/tasks/{task}', [WorkflowExecutionController::class, 'show'])
        ->whereNumber('task')
        ->middleware('can:approvals.view')
        ->name('tasks.show');

    Route::post('/tasks/{task}/approve', [WorkflowExecutionController::class, 'approve'])
        ->whereNumber('task')
        ->middleware('can:approvals.approve')
        ->name('tasks.approve');

    Route::post('/tasks/{task}/reject', [WorkflowExecutionController::class, 'reject'])
        ->whereNumber('task')
        ->middleware('can:approvals.reject')
        ->name('tasks.reject');

    Route::post('/tasks/{task}/return', [WorkflowExecutionController::class, 'returnForCorrection'])
        ->whereNumber('task')
        ->middleware('can:approvals.return')
        ->name('tasks.return');

    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->middleware('can:notifications.mark-read')
        ->name('notifications.read-all');

    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->whereNumber('notification')
        ->middleware('can:notifications.mark-read')
        ->name('notifications.read');

    // Audit Logs (System Administrator only - Read Only)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('can:audit-logs.view')
        ->name('audit-logs.index');

    Route::get('/system-settings', [SystemSettingController::class, 'edit'])
        ->middleware('can:system-settings.view')
        ->name('system-settings.edit');

    Route::put('/system-settings', [SystemSettingController::class, 'update'])
        ->middleware('can:system-settings.update')
        ->name('system-settings.update');

    Route::get('/system-messages', [SystemMessageController::class, 'index'])
        ->middleware('can:system-messages.view')
        ->name('system-messages.index');

    Route::get('/system-messages/create', [SystemMessageController::class, 'create'])
        ->middleware('can:system-messages.create')
        ->name('system-messages.create');

    Route::post('/system-messages', [SystemMessageController::class, 'store'])
        ->middleware('can:system-messages.create')
        ->name('system-messages.store');

    Route::get('/system-messages/{systemMessage}/edit', [SystemMessageController::class, 'edit'])
        ->whereNumber('systemMessage')
        ->middleware('can:system-messages.view')
        ->name('system-messages.edit');

    Route::put('/system-messages/{systemMessage}', [SystemMessageController::class, 'update'])
        ->whereNumber('systemMessage')
        ->middleware('can:system-messages.update')
        ->name('system-messages.update');

    // Reports
    Route::get('/reports', [ReportsController::class, 'index'])
        ->middleware('can:reports.view')
        ->name('reports.index');

    // Reports Export
    Route::get('/reports/export/{format}', [ReportsController::class, 'export'])
        ->whereIn('format', ['xlsx', 'pdf', 'csv'])
        ->middleware('can:reports.export')
        ->name('reports.export');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('can:dashboard.view')
        ->name('dashboard');

    // Logout
    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');

    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])
        ->name('profile.show');

    Route::get('/profile/edit', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::put('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');

    // Address lookup
    Route::prefix('address-locations')->name('address-locations.')->group(function () {
        Route::get('/countries', [AddressLocationController::class, 'countries'])
            ->name('countries');

        Route::get('/countries/{country}/regions', [AddressLocationController::class, 'regions'])
            ->name('regions');

        Route::get('/regions/{region}/cities', [AddressLocationController::class, 'cities'])
            ->name('cities');

        Route::get('/cities/{city}/townships', [AddressLocationController::class, 'townships'])
            ->name('townships');

        Route::get('/townships/{township}/wards', [AddressLocationController::class, 'wards'])
            ->name('wards');

        Route::get('/wards/{ward}/streets', [AddressLocationController::class, 'streets'])
            ->name('streets');

        Route::get('/streets/{street}/building-numbers', [AddressLocationController::class, 'buildingNumbers'])
            ->name('building-numbers');
    });

    // User Management
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])
            ->middleware('can:users.view')
            ->name('index');

        Route::get('/{user}', [UserController::class, 'show'])
            ->middleware('can:users.view')
            ->whereNumber('user')
            ->name('show');
    });

    Route::get('/employee-registrations/create', [EmployeeRegistrationController::class, 'create'])
        ->middleware('can:employee-registrations.create')
        ->name('employee-registrations.create');

    Route::post('/employee-registrations', [EmployeeRegistrationController::class, 'store'])
        ->middleware('can:employee-registrations.create')
        ->name('employee-registrations.store');

    Route::get('/employee-registrations/review', [EmployeeRegistrationReviewController::class, 'index'])
        ->middleware('can:employee-registrations.review')
        ->name('employee-registrations.review');

    Route::get('/employee-registrations/review/{registration}', [
        EmployeeRegistrationReviewController::class,
        'show',
    ])
        ->whereNumber('registration')
        ->middleware('can:employee-registrations.review')
        ->name('employee-registrations.review.show');

    Route::post('/employee-registrations/review/{registration}/approve', [
        EmployeeRegistrationReviewController::class,
        'approve',
    ])
        ->whereNumber('registration')
        ->middleware('can:employee-registrations.review')
        ->name('employee-registrations.review.approve');

    Route::post('/employee-registrations/review/{registration}/reject', [
        EmployeeRegistrationReviewController::class,
        'reject',
    ])
        ->whereNumber('registration')
        ->middleware('can:employee-registrations.review')
        ->name('employee-registrations.review.reject');

    Route::get('/employee-registrations', [EmployeeRegistrationController::class, 'index'])
        ->middleware('can:employee-registrations.create')
        ->name('employee-registrations.index');

    Route::get('/employee-registrations/{registration}', [EmployeeRegistrationController::class, 'show'])
        ->whereNumber('registration')
        ->middleware('can:employee-registrations.create')
        ->name('employee-registrations.show');

    Route::post('/employee-registrations/{registration}/resend-invitation', [
        EmployeeRegistrationController::class,
        'resendInvitation',
    ])
        ->whereNumber('registration')
        ->middleware(['can:employee-registrations.create', 'throttle:5,1'])
        ->name('employee-registrations.resend-invitation');

    Route::prefix('employee-registration-settings')
        ->name('employee-registration-settings.')
        ->middleware('can:employee-registration-settings.manage')
        ->group(function () {
            Route::get('/', [EmployeeRegistrationSettingsController::class, 'index'])
                ->name('index');
            Route::post('/assign', [EmployeeRegistrationSettingsController::class, 'assign'])
                ->name('assign');
            Route::post('/revoke', [EmployeeRegistrationSettingsController::class, 'revoke'])
                ->name('revoke');
        });
    // Position Management
    Route::prefix('positions')->name('positions.')->group(function () {
        Route::get('/by-department/{department}', [PositionController::class, 'byDepartment'])
            ->whereNumber('department')
            ->middleware('can:users.register')
            ->name('by-department');

        Route::get('/', [PositionController::class, 'index'])->middleware('can:positions.view')->name('index');
        Route::get('/create', [PositionController::class, 'create'])->middleware('can:positions.create')->name('create');
        Route::post('/', [PositionController::class, 'store'])->middleware('can:positions.create')->name('store');
        Route::get('/{position}/edit', [PositionController::class, 'edit'])->middleware('can:positions.update')->name('edit');
        Route::put('/{position}', [PositionController::class, 'update'])->middleware('can:positions.update')->name('update');
        Route::post('/{position}/deactivate', [PositionController::class, 'deactivate'])->middleware('can:positions.deactivate')->name('deactivate');
        Route::post('/{position}/reactivate', [PositionController::class, 'reactivate'])->middleware('can:positions.reactivate')->name('reactivate');
    });

    // Department Management
    Route::prefix('departments')->name('departments.')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])
            ->middleware('can:departments.view')
            ->name('index');

        Route::get('/create', [DepartmentController::class, 'create'])
            ->middleware('can:departments.create')
            ->name('create');

        Route::post('/', [DepartmentController::class, 'store'])
            ->middleware('can:departments.create')
            ->name('store');

        Route::get('/{department}/edit', [DepartmentController::class, 'edit'])
            ->middleware('can:departments.update')
            ->name('edit');

        Route::put('/{department}', [DepartmentController::class, 'update'])
            ->middleware('can:departments.update')
            ->name('update');

        Route::post('/{department}/deactivate', [DepartmentController::class, 'deactivate'])
            ->middleware('can:departments.deactivate')
            ->name('deactivate');

        Route::post('/merge', [DepartmentController::class, 'merge'])
            ->middleware('can:departments.merge')
            ->name('merge');

        Route::post('/{department}/separate', [DepartmentController::class, 'separate'])
            ->middleware('can:departments.merge')
            ->name('separate');

        Route::post('/{department}/reactivate', [DepartmentController::class, 'reactivate'])
            ->middleware('can:departments.reactivate')
            ->name('reactivate');
    });

    // Department Manager Acting Assignments
    Route::prefix('department-manager-assignments')
        ->name('department-manager-assignments.')
        ->group(function () {
            Route::get('/', [DepartmentManagerAssignmentController::class, 'index'])
                ->middleware('can:department-manager-assignments.view')
                ->name('index');

            Route::get('/create', [DepartmentManagerAssignmentController::class, 'create'])
                ->middleware('can:department-manager-assignments.create')
                ->name('create');

            Route::post('/', [DepartmentManagerAssignmentController::class, 'store'])
                ->middleware('can:department-manager-assignments.create')
                ->name('store');

            Route::get('/{assignment}/history', [DepartmentManagerAssignmentController::class, 'history'])
                ->middleware('can:department-manager-assignments.view')
                ->name('history');

            Route::get('/{assignment}/notification', [DepartmentManagerAssignmentController::class, 'notification'])
                ->name('notification');

            Route::post('/{assignment}/revoke', [DepartmentManagerAssignmentController::class, 'revoke'])
                ->middleware('can:department-manager-assignments.revoke')
                ->name('revoke');
        });

    Route::prefix('my-department/hr-work-allocations')
        ->name('department-hr-work-allocations.')
        ->group(function () {
            Route::get('/primary', [DepartmentHrWorkAllocationController::class, 'primary'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('primary');

            Route::get('/backups', [DepartmentHrWorkAllocationController::class, 'backups'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('backups');

            Route::post('/allocations', [DepartmentHrWorkAllocationController::class, 'save'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('save');

            Route::post('/allocations/{allocation}/revoke', [DepartmentHrWorkAllocationController::class, 'revoke'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('revoke');

            Route::get('/acting', [DepartmentHrWorkAllocationController::class, 'acting'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('acting');

            Route::post('/acting', [DepartmentHrWorkAllocationController::class, 'saveActing'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('acting.save');

            Route::post('/acting/{acting}/revoke', [DepartmentHrWorkAllocationController::class, 'revokeActing'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('acting.revoke');

            Route::get('/history', [DepartmentHrWorkAllocationController::class, 'history'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('history');

        });

    // Dynamic Officer Work Allocation
    Route::prefix('officer-work-allocations')
        ->name('officer-work-allocations.')
        ->group(function () {
            Route::get('/responsibilities', [OfficerWorkAllocationController::class, 'responsibilities'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('responsibilities');
            Route::post('/responsibilities', [OfficerWorkAllocationController::class, 'saveResponsibility'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('responsibilities.save');
            Route::get('/acting', [OfficerWorkAllocationController::class, 'acting'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('acting');
            Route::post('/acting', [OfficerWorkAllocationController::class, 'saveActing'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('acting.save');
            Route::post('/acting/{acting}/revoke', [OfficerWorkAllocationController::class, 'revokeActing'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('acting.revoke');
            Route::get('/tasks', [OfficerWorkAllocationController::class, 'pendingOfficerTasks'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('tasks');
            Route::post('/tasks/{task}/reassign', [OfficerWorkAllocationController::class, 'reassignOfficerTask'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('tasks.reassign');
            Route::get('/', [OfficerWorkAllocationController::class, 'allocations'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('allocations');
            Route::post('/', [OfficerWorkAllocationController::class, 'saveAllocation'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('allocations.save');
            Route::post('/{allocation}/revoke', [OfficerWorkAllocationController::class, 'revokeAllocation'])
                ->middleware('can:officer-work-allocations.manage-non-hr')
                ->name('allocations.revoke');
        });

    // Officer Acting Assignments
    Route::prefix('officer-acting-assignments')
        ->name('officer-acting-assignments.')
        ->group(function () {
            Route::get('/', [OfficerActingAssignmentController::class, 'index'])
                ->middleware('can:officer-acting-assignments.view')
                ->name('index');
            Route::get('/create', [OfficerActingAssignmentController::class, 'create'])
                ->middleware('can:officer-acting-assignments.create')
                ->name('create');
            Route::post('/', [OfficerActingAssignmentController::class, 'store'])
                ->middleware('can:officer-acting-assignments.create')
                ->name('store');
            Route::get('/responsibilities', [OfficerActingAssignmentController::class, 'responsibilities'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('responsibilities');
            Route::post('/responsibilities', [OfficerActingAssignmentController::class, 'saveResponsibilities'])
                ->middleware('can:officer-acting-assignments.manage')
                ->name('responsibilities.save');
            Route::get('/{assignment}/history', [OfficerActingAssignmentController::class, 'history'])
                ->middleware('can:officer-acting-assignments.history')
                ->name('history');
            Route::get('/{assignment}/notification', [OfficerActingAssignmentController::class, 'notification'])
                ->name('notification');
            Route::post('/{assignment}/revoke', [OfficerActingAssignmentController::class, 'revoke'])
                ->middleware('can:officer-acting-assignments.revoke')
                ->name('revoke');
        });

    // Request Type Management
    Route::prefix('request-types')->name('request-types.')->group(function () {
        Route::get('/', [RequestTypeController::class, 'index'])
            ->middleware('can:request-types.view')
            ->name('index');

        Route::get('/{requestType}/form-schemas', [RequestFormSchemaController::class, 'index'])
            ->middleware('can:request-types.view')
            ->name('form-schemas.index');

        Route::post('/{requestType}/form-schemas', [RequestFormSchemaController::class, 'storeDraft'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.store');

        Route::get('/{requestType}/form-schemas/{schemaVersion}', [RequestFormSchemaController::class, 'show'])
            ->middleware('can:request-types.view')
            ->name('form-schemas.show');

        Route::get('/{requestType}/form-schemas/{schemaVersion}/preview', [RequestFormSchemaController::class, 'preview'])
            ->middleware('can:request-types.view')
            ->name('form-schemas.preview');

        Route::post('/{requestType}/form-schemas/{schemaVersion}/publish', [RequestFormSchemaController::class, 'publish'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.publish');

        Route::get('/{requestType}/form-schemas/{schemaVersion}/fields/create', [RequestFormSchemaController::class, 'createField'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.create');

        Route::post('/{requestType}/form-schemas/{schemaVersion}/fields/reorder', [RequestFormSchemaController::class, 'reorderFields'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.reorder');

        Route::post('/{requestType}/form-schemas/{schemaVersion}/fields', [RequestFormSchemaController::class, 'storeField'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.store');

        Route::get('/{requestType}/form-schemas/{schemaVersion}/fields/{field}/edit', [RequestFormSchemaController::class, 'editField'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.edit');

        Route::put('/{requestType}/form-schemas/{schemaVersion}/fields/{field}', [RequestFormSchemaController::class, 'updateField'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.update');

        Route::delete('/{requestType}/form-schemas/{schemaVersion}/fields/{field}', [RequestFormSchemaController::class, 'destroyField'])
            ->middleware('can:request-types.update')
            ->name('form-schemas.fields.destroy');

        Route::get('/create', [RequestTypeController::class, 'create'])
            ->middleware('can:request-types.create')
            ->name('create');

        Route::post('/', [RequestTypeController::class, 'store'])
            ->middleware('can:request-types.create')
            ->name('store');

        Route::get('/{requestType}/edit', [RequestTypeController::class, 'edit'])
            ->middleware('can:request-types.update')
            ->name('edit');

        Route::put('/{requestType}', [RequestTypeController::class, 'update'])
            ->middleware('can:request-types.update')
            ->name('update');

        Route::post('/{requestType}/deactivate', [RequestTypeController::class, 'deactivate'])
            ->middleware('can:request-types.deactivate')
            ->name('deactivate');

        Route::post('/{requestType}/reactivate', [RequestTypeController::class, 'reactivate'])
            ->middleware('can:request-types.reactivate')
            ->name('reactivate');
    });

    // Access Control
    Route::get('/access-control', [RolePermissionController::class, 'index'])
        ->middleware('can:viewAny,App\Models\Role')
        ->name('access-control.index');

    Route::get('/access-control/roles/{role}/permissions', [RolePermissionController::class, 'edit'])
        ->middleware('can:view,role')
        ->name('access-control.roles.edit');

    Route::put('/access-control/roles/{role}/permissions', [RolePermissionController::class, 'update'])
        ->middleware('can:updatePermissions,role')
        ->name('access-control.roles.update');

    // Legacy role-permission routes
    Route::get('/roles/permissions', [RolePermissionController::class, 'index'])
        ->middleware('can:viewAny,App\Models\Role')
        ->name('roles.permissions.index');

    Route::get('/roles/{role}/permissions', [RolePermissionController::class, 'edit'])
        ->middleware('can:view,role')
        ->name('roles.permissions.edit');

    Route::put('/roles/{role}/permissions', [RolePermissionController::class, 'update'])
        ->middleware('can:updatePermissions,role')
        ->name('roles.permissions.update');

    // Workflow Management
    Route::middleware('can:workflows.view')->group(function () {
        Route::get('/workflows', [WorkflowController::class, 'index'])
            ->name('workflows.index');
    });

    Route::middleware([
        'workflow.config:workflows.create',
        'can:workflows.create',
    ])->group(function () {
        Route::get('/workflows/create', [WorkflowController::class, 'create'])
            ->name('workflows.create');

        Route::post('/workflows', [WorkflowController::class, 'store'])
            ->name('workflows.store');
    });

    Route::middleware([
        'workflow.config:workflows.update',
        'can:workflows.update',
    ])->group(function () {
        Route::get('/workflows/{workflow}/edit', [WorkflowController::class, 'edit'])
            ->name('workflows.edit');

        Route::put('/workflows/{workflow}', [WorkflowController::class, 'update'])
            ->name('workflows.update');

        Route::delete('/workflows/{workflow}', [WorkflowController::class, 'destroy'])
            ->name('workflows.destroy');
    });

    Route::middleware([
        'workflow.config:workflows.activate',
        'can:workflows.activate',
    ])->group(function () {
        Route::patch('/workflows/{workflow}/activate', [WorkflowController::class, 'activate'])
            ->name('workflows.activate');

        Route::patch('/workflows/{workflow}/reactivate', [WorkflowController::class, 'reactivate'])
            ->name('workflows.reactivate');
    });

    Route::middleware([
        'workflow.config:workflows.deactivate',
        'can:workflows.deactivate',
    ])->group(function () {
        Route::patch('/workflows/{workflow}/deactivate', [WorkflowController::class, 'deactivate'])
            ->name('workflows.deactivate');
    });

    // Workflow Version Management
    Route::prefix('/workflows/{workflow}/versions')
        ->name('workflows.versions.')
        ->group(function () {
            Route::get('/', [WorkflowVersionController::class, 'index'])
                ->middleware('can:workflows.view')
                ->name('index');

            Route::post('/', [WorkflowVersionController::class, 'store'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::put('/{version}/form-schema', [WorkflowVersionController::class, 'pinFormSchema'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('schema-pin.update');

            Route::post('/{version}/publish', [WorkflowVersionController::class, 'publish'])
                ->middleware([
                    'workflow.config:workflow-versions.publish',
                    'can:workflow-versions.publish',
                ])
                ->name('publish');
        });

    // Workflow Step Management
    Route::prefix('/workflows/{workflow}/versions/{version}/approval-routes')
        ->name('workflows.versions.routes.')
        ->group(function () {
            Route::get('/', [ApprovalRouteController::class, 'index'])
                ->middleware('can:workflows.view')
                ->name('index');

            Route::post('/', [ApprovalRouteController::class, 'store'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::patch('/{route}/default', [ApprovalRouteController::class, 'setDefault'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('default');

            Route::delete('/{route}', [ApprovalRouteController::class, 'destroy'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('destroy');
        });

    // Workflow Step Management
    Route::prefix('/workflows/{workflow}/versions/{version}/steps')
        ->name('workflows.versions.steps.')
        ->group(function () {
            Route::get('/', [WorkflowStepController::class, 'index'])
                ->middleware('can:workflows.view')
                ->name('index');

            Route::get('/assignee-departments', [WorkflowStepController::class, 'departmentsForRole'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('assignee-departments');

            Route::get('/assignee-employees', [WorkflowStepController::class, 'employeesForRoleAndDepartment'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('assignee-employees');

            Route::get('/create', [WorkflowStepController::class, 'create'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('create');

            Route::post('/', [WorkflowStepController::class, 'store'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::get('/{step}/edit', [WorkflowStepController::class, 'edit'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('edit');

            Route::put('/{step}', [WorkflowStepController::class, 'update'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('update');

            Route::patch('/{step}/move', [WorkflowStepController::class, 'move'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('move');

            Route::delete('/{step}', [WorkflowStepController::class, 'destroy'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('destroy');
        });

    // Workflow Rule Management
    Route::prefix('/workflows/{workflow}/versions/{version}/rules')
        ->name('workflows.versions.rules.')
        ->group(function () {
            Route::get('/', [WorkflowRuleController::class, 'index'])
                ->middleware('can:workflows.view')
                ->name('index');

            Route::get('/create', [WorkflowRuleController::class, 'create'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('create');

            Route::post('/', [WorkflowRuleController::class, 'store'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::get('/{rule}/edit', [WorkflowRuleController::class, 'edit'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('edit');

            Route::put('/{rule}', [WorkflowRuleController::class, 'update'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('update');

            Route::patch('/{rule}/activate', [WorkflowRuleController::class, 'activate'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('activate');

            Route::patch('/{rule}/deactivate', [WorkflowRuleController::class, 'deactivate'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('deactivate');

            Route::patch('/{rule}/reactivate', [WorkflowRuleController::class, 'reactivate'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('reactivate');
        });

    // Workflow Rule Condition Management
    Route::prefix('/workflows/{workflow}/versions/{version}/rules/{rule}/groups')
        ->name('workflows.versions.rules.groups.')
        ->group(function () {
            Route::post('/', [WorkflowRuleConditionController::class, 'storeGroup'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::patch('/{group}/move', [WorkflowRuleConditionController::class, 'moveGroup'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('move');

            Route::delete('/{group}', [WorkflowRuleConditionController::class, 'destroyGroup'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('destroy');
        });

    Route::prefix('/workflows/{workflow}/versions/{version}/rules/{rule}/conditions')
        ->name('workflows.versions.rules.conditions.')
        ->group(function () {
            Route::get('/', [WorkflowRuleConditionController::class, 'index'])
                ->middleware('can:workflows.view')
                ->name('index');

            Route::get('/create', [WorkflowRuleConditionController::class, 'create'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('create');

            Route::post('/', [WorkflowRuleConditionController::class, 'store'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('store');

            Route::get('/{condition}/edit', [WorkflowRuleConditionController::class, 'edit'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('edit');

            Route::put('/{condition}', [WorkflowRuleConditionController::class, 'update'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('update');

            Route::delete('/{condition}', [WorkflowRuleConditionController::class, 'destroy'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('destroy');

            Route::patch('/reorder', [WorkflowRuleConditionController::class, 'reorder'])
                ->middleware(['workflow.config:workflows.update', 'can:workflows.update'])
                ->name('reorder');
        });
});
