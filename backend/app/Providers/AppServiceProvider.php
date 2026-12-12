<?php

namespace App\Providers;

use App\Contracts\AddressLocationRepositoryInterface;
use App\Contracts\DashboardRepositoryInterface;
use App\Contracts\DepartmentRepositoryInterface;
use App\Contracts\DepartmentServiceInterface;
use App\Contracts\ProfileRepositoryInterface;
use App\Contracts\RequestTypeRepositoryInterface;
use App\Contracts\RequestTypeServiceInterface;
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

use App\Repositories\AddressLocationRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\ProfileRepository;
use App\Repositories\RequestTypeRepository;
use App\Repositories\RolePermissionRepository;

use App\Repositories\WorkflowRepository;
use App\Repositories\WorkflowVersionRepository;
use App\Repositories\WorkflowStepRepository;
use App\Repositories\WorkflowRuleRepository;
use App\Repositories\WorkflowRuleConditionRepository;

use App\Services\DepartmentService;
use App\Services\RequestTypeService;
use App\Services\WorkflowService;
use App\Services\WorkflowVersionService;
use App\Services\WorkflowStepService;
use App\Services\WorkflowRuleService;
use App\Services\WorkflowRuleConditionService;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        $this->app->bind(ProfileRepositoryInterface::class, ProfileRepository::class);
        $this->app->bind(DashboardRepositoryInterface::class, DashboardRepository::class);
        $this->app->bind(RolePermissionRepositoryInterface::class, RolePermissionRepository::class);
        $this->app->bind(AddressLocationRepositoryInterface::class, AddressLocationRepository::class);

        $this->app->bind(DepartmentRepositoryInterface::class, DepartmentRepository::class);
        $this->app->bind(DepartmentServiceInterface::class, DepartmentService::class);

        $this->app->bind(RequestTypeRepositoryInterface::class, RequestTypeRepository::class);
        $this->app->bind(RequestTypeServiceInterface::class, RequestTypeService::class);
    }

    public function boot(): void
    {
        Gate::before(function ($user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });

        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('company_email'));

            return [
                Limit::perMinute(5)->by($email . '|' . $request->ip()),
            ];
        });
    }
}
