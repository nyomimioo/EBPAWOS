<?php

namespace App\Providers;

use App\Contracts\AddressLocationRepositoryInterface;
use App\Contracts\AuditLogRepositoryInterface;
use App\Contracts\AuditLogServiceInterface;
use App\Contracts\DashboardRepositoryInterface;
use App\Contracts\DepartmentRepositoryInterface;
use App\Contracts\DepartmentServiceInterface;
use App\Contracts\DepartmentManagerAssignmentRepositoryInterface;
use App\Contracts\DepartmentManagerAssignmentServiceInterface;
use App\Contracts\OfficerActingAssignmentRepositoryInterface;
use App\Contracts\OfficerActingAssignmentServiceInterface;
use App\Contracts\PositionRepositoryInterface;
use App\Contracts\PositionServiceInterface;
use App\Contracts\ProfileRepositoryInterface;
use App\Contracts\ReportsRepositoryInterface;
use App\Contracts\ReportsServiceInterface;
use App\Contracts\ReportsExportServiceInterface;
use App\Contracts\RequestTypeRepositoryInterface;
use App\Contracts\RequestTypeServiceInterface;
use App\Contracts\RequestSubmissionRepositoryInterface;
use App\Contracts\RolePermissionRepositoryInterface;
use App\Contracts\WorkflowRepositoryInterface;
use App\Contracts\WorkflowServiceInterface;
use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Contracts\WorkflowVersionServiceInterface;
use App\Contracts\WorkflowStepRepositoryInterface;
use App\Contracts\WorkflowStepServiceInterface;
use App\Contracts\WorkflowRuleRepositoryInterface;
use App\Contracts\WorkflowRuleServiceInterface;
use App\Contracts\WorkflowRuleConditionRepositoryInterface;
use App\Contracts\WorkflowRuleConditionServiceInterface;
use App\Contracts\WorkflowRuleEvaluatorInterface;
use App\Contracts\NotificationRepositoryInterface;
use App\Contracts\NotificationServiceInterface;
use App\Contracts\UserRepositoryInterface;
use App\Contracts\UserServiceInterface;
use App\Models\SystemMessage;

use App\Repositories\AddressLocationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\DepartmentManagerAssignmentRepository;
use App\Repositories\OfficerActingAssignmentRepository;
use App\Repositories\PositionRepository;
use App\Repositories\ProfileRepository;
use App\Repositories\ReportsRepository;
use App\Repositories\RequestTypeRepository;
use App\Repositories\RequestSubmissionRepository;
use App\Repositories\RolePermissionRepository;
use App\Repositories\WorkflowRepository;
use App\Repositories\WorkflowVersionRepository;
use App\Repositories\WorkflowStepRepository;
use App\Repositories\WorkflowRuleRepository;
use App\Repositories\WorkflowRuleConditionRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\UserRepository;

use App\Services\AuditLogService;
use App\Services\DepartmentService;
use App\Services\DepartmentManagerAssignmentService;
use App\Services\OfficerActingAssignmentService;
use App\Services\PositionService;
use App\Services\RequestTypeService;
use App\Services\ReportsService;
use App\Services\ReportsExportService;
use App\Services\WorkflowService;
use App\Services\WorkflowVersionService;
use App\Services\WorkflowStepService;
use App\Services\WorkflowRuleService;
use App\Services\WorkflowRuleConditionService;
use App\Services\WorkflowRuleEvaluatorService;
use App\Services\NotificationService;
use App\Services\UserService;
use App\Policies\SystemMessagePolicy;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WorkflowRepositoryInterface::class, WorkflowRepository::class);
        $this->app->bind(WorkflowServiceInterface::class, WorkflowService::class);

        $this->app->bind(WorkflowVersionRepositoryInterface::class, WorkflowVersionRepository::class);
        $this->app->bind(WorkflowVersionServiceInterface::class, WorkflowVersionService::class);

        $this->app->bind(WorkflowStepRepositoryInterface::class, WorkflowStepRepository::class);
        $this->app->bind(WorkflowStepServiceInterface::class, WorkflowStepService::class);

        $this->app->bind(WorkflowRuleRepositoryInterface::class, WorkflowRuleRepository::class);
        $this->app->bind(WorkflowRuleServiceInterface::class, WorkflowRuleService::class);
        $this->app->bind(WorkflowRuleConditionRepositoryInterface::class, WorkflowRuleConditionRepository::class);
        $this->app->bind(WorkflowRuleConditionServiceInterface::class, WorkflowRuleConditionService::class);
        $this->app->bind(WorkflowRuleEvaluatorInterface::class, WorkflowRuleEvaluatorService::class);
        $this->app->bind(NotificationRepositoryInterface::class, NotificationRepository::class);
        $this->app->bind(NotificationServiceInterface::class, NotificationService::class);

        $this->app->bind(ProfileRepositoryInterface::class, ProfileRepository::class);
        $this->app->bind(ReportsRepositoryInterface::class, ReportsRepository::class);
        $this->app->bind(ReportsServiceInterface::class, ReportsService::class);
        $this->app->bind(ReportsExportServiceInterface::class, ReportsExportService::class);
        $this->app->bind(DashboardRepositoryInterface::class, DashboardRepository::class);
        $this->app->bind(RolePermissionRepositoryInterface::class, RolePermissionRepository::class);
        $this->app->bind(AddressLocationRepositoryInterface::class, AddressLocationRepository::class);
        $this->app->bind(AuditLogRepositoryInterface::class, AuditLogRepository::class);
        $this->app->bind(AuditLogServiceInterface::class, AuditLogService::class);

        $this->app->bind(DepartmentRepositoryInterface::class, DepartmentRepository::class);
        $this->app->bind(DepartmentServiceInterface::class, DepartmentService::class);
        $this->app->bind(
            DepartmentManagerAssignmentRepositoryInterface::class,
            DepartmentManagerAssignmentRepository::class
        );
        $this->app->bind(
            DepartmentManagerAssignmentServiceInterface::class,
            DepartmentManagerAssignmentService::class
        );
        $this->app->bind(
            OfficerActingAssignmentRepositoryInterface::class,
            OfficerActingAssignmentRepository::class
        );
        $this->app->bind(
            OfficerActingAssignmentServiceInterface::class,
            OfficerActingAssignmentService::class
        );

        $this->app->bind(PositionRepositoryInterface::class, PositionRepository::class);
        $this->app->bind(PositionServiceInterface::class, PositionService::class);

        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(UserServiceInterface::class, UserService::class);

        $this->app->bind(RequestTypeRepositoryInterface::class, RequestTypeRepository::class);
        $this->app->bind(RequestTypeServiceInterface::class, RequestTypeService::class);
        $this->app->bind(
            RequestSubmissionRepositoryInterface::class,
            RequestSubmissionRepository::class
        );
    }

    public function boot(): void
    {
        Gate::policy(SystemMessage::class, SystemMessagePolicy::class);

        Gate::before(function ($user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null;
            }

            if (
                str_starts_with($ability, 'approvals.')
                && $user->hasSelectedRole('System Administrator')
            ) {
                return false;
            }

            if (
                str_starts_with($ability, 'system-messages.')
                && ! $user->hasSelectedRole('System Administrator')
            ) {
                return false;
            }

            return $user->hasPermission($ability);
        });

        View::composer('layouts.app', function ($view) {
            $user = Auth::user();
            $unreadNotificationCount = 0;
            $systemMessages = app(\App\Services\SystemMessageService::class);

            if ($user && Gate::forUser($user)->allows('notifications.view')) {
                $unreadNotificationCount = app(NotificationServiceInterface::class)
                    ->getUnreadNotificationCountForUser((int) $user->getAuthIdentifier());
            }

            $view->with([
                'unreadNotificationCount' => $unreadNotificationCount,
                'systemMessageLocales' => $systemMessages->supportedLocales(),
                'selectedSystemMessageLocale' => $systemMessages->currentLocale(),
            ]);
        });

        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('company_email'));

            return [
                Limit::perMinute(5)->by($email . '|' . $request->ip()),
            ];
        });
    }
}

