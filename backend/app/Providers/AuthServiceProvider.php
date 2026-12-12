<?php

namespace App\Providers;

use App\Models\BuildingNumber;
use App\Models\City;
use App\Models\Country;
use App\Models\Department;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Models\Permission;
use App\Models\Region;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Street;
use App\Models\Township;
use App\Models\User;
use App\Models\Ward;
use App\Policies\DepartmentPolicy;
use App\Policies\MasterDataPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        User::class => UserPolicy::class,
        Department::class => DepartmentPolicy::class,
        Permission::class => PermissionPolicy::class,
        Role::class => RolePolicy::class,

        LookupCategory::class => MasterDataPolicy::class,
        LookupValue::class => MasterDataPolicy::class,
        Country::class => MasterDataPolicy::class,
        Region::class => MasterDataPolicy::class,
        City::class => MasterDataPolicy::class,
        Township::class => MasterDataPolicy::class,
        Ward::class => MasterDataPolicy::class,
        Street::class => MasterDataPolicy::class,
        BuildingNumber::class => MasterDataPolicy::class,
        RequestType::class => MasterDataPolicy::class,
    ];

    public function boot(): void
    {
        Gate::define(
            'dashboard.view',
            fn(User $user): bool => $user->hasPermission('dashboard.view')
        );
    }
}
