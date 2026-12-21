<?php

namespace Tests\Feature;

use App\Contracts\UserServiceInterface;
use App\Models\Address;
use App\Models\BuildingNumber;
use App\Models\City;
use App\Models\Country;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\ProfileAddressDraft;
use App\Models\Region;
use App\Models\Role;
use App\Models\Street;
use App\Models\Township;
use App\Models\User;
use App\Models\Ward;
use App\Services\OfficerActingAuthorityResolver;
use App\Services\WorkflowStepAssigneeEligibility;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class EmployeeFieldVisibilityTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        $this->createSystemMessageFixtures();
        $this->bindAuthorityResolvers();
        $this->registerTestRoutes();
    }

    public function test_department_manager_can_view_fields_only_inside_authorized_department(): void
    {
        $manager = $this->createUser([2], 1);
        $role = Role::query()->findOrFail(2);
        $this->grant($role, 'users.view');
        $inside = $this->createUser([], 1);
        $outside = $this->createUser([], 2);
        $this->bindUserService([$inside, $outside]);

        $this->actingAs($manager)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.show', $inside))
            ->assertOk()
            ->assertSee($inside->personal_email)
            ->assertSee('Non-binary')
            ->assertSee('21')
            ->assertSee('Example Street');

        $this->get(route('users.show', $outside))->assertForbidden();
    }

    public function test_hr_officer_can_view_fields_inside_responsibility_scope(): void
    {
        $officer = $this->createUser([4], 1);
        $role = Role::query()->findOrFail(4);
        $this->grant($role, 'users.view');
        $employee = $this->createUser([], 1);
        $this->bindUserService([$employee]);

        $this->actingAs($officer)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.show', $employee))
            ->assertOk()
            ->assertSee($employee->personal_email)
            ->assertSee('Non-binary')
            ->assertSee('21')
            ->assertSee('Example Street');
    }

    public function test_system_administrator_can_view_fields_across_departments(): void
    {
        $administrator = $this->createUser([1], 1);
        $role = Role::query()->findOrFail(1);
        $this->grant($role, 'users.view');
        $employee = $this->createUser([], 2);
        $this->bindUserService([$employee]);

        $this->actingAs($administrator)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.show', $employee))
            ->assertOk()
            ->assertSee($employee->personal_email)
            ->assertSee('Non-binary')
            ->assertSee('21')
            ->assertSee('Example Street');
    }

    public function test_employee_can_still_view_personal_information_on_own_profile(): void
    {
        $employee = $this->createUser([3], 1);
        $role = Role::query()->findOrFail(3);
        $this->grant($role, 'users.view');
        $this->bindUserService([$employee]);

        $this->actingAs($employee)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.show', $employee))
            ->assertOk()
            ->assertSee($employee->personal_email)
            ->assertSee('Non-binary')
            ->assertSee('21')
            ->assertSee('Example Street');
    }

    public function test_other_scoped_roles_do_not_receive_personal_fields_in_html_or_json(): void
    {
        $financeOfficer = $this->createUser([5], 1);
        $role = Role::query()->findOrFail(5);
        $this->grant($role, 'users.view');
        $employee = $this->createUser([], 1);
        $this->bindUserService([$employee]);

        $this->actingAs($financeOfficer)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.show', $employee))
            ->assertOk()
            ->assertDontSee($employee->personal_email)
            ->assertDontSee('Non-binary')
            ->assertDontSee('21 Example Street')
            ->assertDontSee('Personal Email')
            ->assertDontSee('Confirmed Address');

        $this->get('/__tests/employees/'.$employee->id.'/json')
            ->assertOk()
            ->assertJsonMissingPath('personal_email')
            ->assertJsonMissingPath('gender_id')
            ->assertJsonMissingPath('gender')
            ->assertJsonMissingPath('address');
    }

    public function test_selected_role_not_another_held_role_controls_field_visibility(): void
    {
        $user = $this->createUser([1, 5], 1);
        $administrator = Role::query()->findOrFail(1);
        $financeOfficer = Role::query()->findOrFail(5);
        $this->grant($administrator, 'users.view');
        $this->grant($financeOfficer, 'users.view');
        $employee = $this->createUser([], 1);
        $this->bindUserService([$employee]);

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $financeOfficer->id])
            ->get(route('users.show', $employee))
            ->assertOk()
            ->assertDontSee($employee->personal_email);

        $this->post(route('role-context.store'), ['role_id' => $administrator->id])
            ->assertRedirect(route('role-context.show'));

        $this->get(route('users.show', $employee))
            ->assertOk()
            ->assertSee($employee->personal_email)
            ->assertSee('Non-binary')
            ->assertSee('21')
            ->assertSee('Example Street');
    }

    public function test_employee_list_omits_personal_email_for_roles_without_field_access(): void
    {
        $financeOfficer = $this->createUser([5], 1);
        $role = Role::query()->findOrFail(5);
        $this->grant($role, 'users.view');
        $employee = $this->createUser([], 1);
        $this->bindUserService([$employee]);

        $this->actingAs($financeOfficer)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.index'))
            ->assertOk()
            ->assertDontSee('Personal: '.$employee->personal_email);
    }

    public function test_employee_list_preserves_personal_email_for_authorized_roles(): void
    {
        $manager = $this->createUser([2], 1);
        $role = Role::query()->findOrFail(2);
        $this->grant($role, 'users.view');
        $employee = $this->createUser([], 1);
        $this->bindUserService([$employee]);

        $this->actingAs($manager)
            ->withSession(['selected_role_id' => $role->id])
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Personal: '.$employee->personal_email);
    }

    public function test_direct_update_and_deactivation_requests_remain_scoped(): void
    {
        $manager = $this->createUser([2], 1);
        $role = Role::query()->findOrFail(2);
        $this->grant($role, 'users.update');
        $this->grant($role, 'users.deactivate');
        $outside = $this->createUser([], 2);

        $this->actingAs($manager)
            ->withSession(['selected_role_id' => $role->id])
            ->put('/__tests/employees/'.$outside->id)
            ->assertForbidden();

        $this->post('/__tests/employees/'.$outside->id.'/deactivate')
            ->assertForbidden();
    }

    private function bindUserService(array $employees): void
    {
        $service = \Mockery::mock(UserServiceInterface::class);
        $service->shouldReceive('getUserDetails')
            ->andReturnUsing(function (int $id) use ($employees): User {
                foreach ($employees as $employee) {
                    if ((int) $employee->id === $id) {
                        return $this->employeeWithRelations($employee);
                    }
                }

                return $this->employeeWithRelations(
                    User::query()->findOrFail($id)
                );
            });
        $service->shouldReceive('getAccountStatuses')->andReturn(collect());
        $service->shouldReceive('getUsers')
            ->andReturnUsing(function () use ($employees): LengthAwarePaginator {
                return new LengthAwarePaginator(
                    collect(array_map(
                        fn (User $employee): User => $this->employeeWithRelations($employee),
                        $employees
                    )),
                    count($employees),
                    15
                );
            });

        $this->app->instance(UserServiceInterface::class, $service);
    }

    private function employeeWithRelations(User $employee): User
    {
        $employee->setRelation('department', Department::query()->find($employee->department_id));
        $employee->setRelation('position', Position::query()->find($employee->position_id));
        $employee->setRelation('accountStatus', null);
        $employee->setRelation('onboardingStatus', null);
        $employee->setRelation('roles', new Collection());
        $employee->setRelation('registeredBy', null);
        $employee->setRelation('companyEmailRecordedBy', null);

        $employee->setRelation('gender', new LookupValue([
            'label' => 'Non-binary',
        ]));
        $country = new Country(['country_name' => 'Exampleland']);
        $region = new Region(['region_name' => 'Example Region']);
        $city = new City(['city_name' => 'Example City']);
        $township = new Township(['township_name' => 'Example Township']);
        $ward = new Ward(['ward_name' => 'Example Ward']);
        $street = new Street(['street_name' => 'Example Street']);
        $building = new BuildingNumber(['building_number' => '21']);
        $region->setRelation('country', $country);
        $city->setRelation('region', $region);
        $township->setRelation('city', $city);
        $ward->setRelation('township', $township);
        $street->setRelation('ward', $ward);
        $building->setRelation('street', $street);

        $address = new Address();
        $address->setRelation('buildingNumber', $building);
        $employee->setRelation('address', $address);
        $employee->setRelation('profileAddressDraft', new ProfileAddressDraft());

        return $employee;
    }

    private function bindAuthorityResolvers(): void
    {
        $managerEligibility = \Mockery::mock(WorkflowStepAssigneeEligibility::class);
        $managerEligibility->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array =>
                $role->role_name === 'Department Manager' ? [1] : []
            );
        $this->app->instance(
            WorkflowStepAssigneeEligibility::class,
            $managerEligibility
        );

        $officerAuthority = \Mockery::mock(OfficerActingAuthorityResolver::class);
        $officerAuthority->shouldReceive('isOfficerRole')
            ->andReturnUsing(fn (?Role $role): bool =>
                $role !== null
                && in_array(
                    $role->role_name,
                    ['HR Officer', 'Finance Officer', 'IT Officer'],
                    true
                )
            );
        $officerAuthority->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array =>
                in_array(
                    $role->role_name,
                    ['HR Officer', 'Finance Officer', 'IT Officer'],
                    true
                ) ? [1] : []
            );
        $this->app->instance(
            OfficerActingAuthorityResolver::class,
            $officerAuthority
        );
    }

    private function registerTestRoutes(): void
    {
        Route::middleware(['web', 'auth', 'selected.role', 'can:users.view'])
            ->get('/__tests/employees/{user}/json', function (
                int $user,
                \Illuminate\Http\Request $request,
                UserServiceInterface $userService,
                \App\Services\EmployeeFieldVisibilityService $visibility,
                \App\Services\SelectedRoleContext $roleContext
            ) {
                $role = $roleContext->currentRole($request->user(), $request);
                abort_unless($role, 403);
                $employee = $userService->getUserDetails(
                    $user,
                    $request->user(),
                    $role
                );

                return response()->json(
                    $visibility->protectEmployee(
                        $request->user(),
                        $role,
                        $employee
                    )
                );
            })
            ->name('test.employee-json');

        Route::middleware(['web', 'auth', 'selected.role'])
            ->put('/__tests/employees/{user}', function (User $user) {
                \Illuminate\Support\Facades\Gate::authorize('update', $user);

                return response()->noContent();
            })
            ->name('test.employee-update');

        Route::middleware(['web', 'auth', 'selected.role'])
            ->post('/__tests/employees/{user}/deactivate', function (User $user) {
                \Illuminate\Support\Facades\Gate::authorize('deactivate', $user);

                return response()->noContent();
            })
            ->name('test.employee-deactivate');
    }

    private function createUser(array $roleIds, int $departmentId): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Employee '.(DB::table('users')->count() + 1),
            'employee_number' => 'EMP-'.(DB::table('users')->count() + 1),
            'personal_email' => 'employee'.(DB::table('users')->count() + 1).'@personal.test',
            'company_email' => 'employee'.(DB::table('users')->count() + 1).'@company.test',
            'department_id' => $departmentId,
            'position_id' => null,
            'password' => 'password',
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => $id,
                'role_id' => $roleId,
            ]);
        }

        return User::query()->findOrFail($id);
    }

    private function grant(Role $role, string $permissionName): void
    {
        $permissionId = DB::table('permissions')
            ->where('permission_name', $permissionName)
            ->value('id');

        if (! $permissionId) {
            $permissionId = DB::table('permissions')->insertGetId([
                'permission_name' => $permissionName,
            ]);
        }

        DB::table('permission_role')->updateOrInsert([
            'role_id' => $role->id,
            'permission_id' => $permissionId,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('personal_email')->nullable();
            $table->string('company_email')->nullable();
            $table->string('phone_number')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->unsignedBigInteger('gender_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->unsignedBigInteger('onboarding_status_id')->nullable();
            $table->unsignedBigInteger('registered_by')->nullable();
            $table->unsignedBigInteger('company_email_recorded_by')->nullable();
            $table->dateTime('company_email_recorded_at')->nullable();
            $table->string('profile_image_path')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('permission_name')->unique();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
        });
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->string('position_name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        foreach ([
            'lookup_categories' => ['category_code', 'is_active'],
            'lookup_values' => ['category_id', 'value_code', 'label', 'is_active'],
            'addresses' => ['user_id', 'building_number_id'],
            'profile_address_drafts' => [
                'user_id', 'country_id', 'region_id', 'city_id',
                'township_id', 'ward_id', 'street_id', 'building_number',
            ],
            'building_numbers' => ['street_id', 'building_number'],
            'streets' => ['ward_id', 'street_name'],
            'wards' => ['township_id', 'ward_name'],
            'townships' => ['city_id', 'township_name'],
            'cities' => ['region_id', 'city_name'],
            'regions' => ['country_id', 'region_name'],
            'countries' => ['country_name', 'country_code'],
        ] as $tableName => $columns) {
            Schema::create($tableName, function (Blueprint $table) use (
                $columns,
                $tableName
            ): void {
                $table->id();

                foreach ($columns as $column) {
                    if ($column === 'is_active') {
                        $table->boolean($column)->default(true);
                    } elseif (str_ends_with($column, '_id')) {
                        $table->unsignedBigInteger($column)->nullable();
                    } else {
                        $table->string($column)->nullable();
                    }
                }

                if (in_array($tableName, ['addresses', 'profile_address_drafts'], true)) {
                    $table->timestamps();
                }
            });
        }

        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Employee/Requester', 'is_active' => true],
            ['id' => 4, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 5, 'role_name' => 'Finance Officer', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);
    }
}
