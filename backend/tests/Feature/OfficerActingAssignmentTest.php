<?php

namespace Tests\Feature;

use App\Contracts\OfficerActingAssignmentServiceInterface;
use App\Contracts\NotificationServiceInterface;
use App\Models\Department;
use App\Models\OfficerActingAssignment;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Services\OfficerActingAuthorityResolver;
use App\Services\WorkflowStepAssigneeResolver;
use Database\Seeders\OfficerActingPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class OfficerActingAssignmentTest extends TestCase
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
        $this->seedRecords();
    }

    public function test_department_manager_can_create_and_resolve_finance_acting_officer(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);

        $assignment = app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Officer leave.',
        ], $manager, '127.0.0.1');

        $this->assertSame($original->id, $assignment->original_officer_id);
        $this->assertSame($acting->id, app(OfficerActingAuthorityResolver::class)
            ->resolve(Department::findOrFail(1), Role::findOrFail(5), $this->user(10, 1, [3]))
            ->id);
        $this->assertCreationHistory($assignment, $manager);
        $this->assertAssignmentNotifications($assignment, [
            [$acting->id, 'OFFICER_ACTING_CREATED'],
            [$original->id, 'OFFICER_ACTING_CREATED'],
        ]);
    }

    public function test_future_assignment_does_not_grant_authority(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);

        $initialNow = Carbon::now();
        $start = $initialNow->copy()->addHour()->startOfMinute();
        $end = $start->copy()->addHour();

        try {
            Carbon::setTestNow($initialNow);
            $assignment = app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
                'department_id' => 1,
                'officer_role_id' => 5,
                'acting_officer_id' => $acting->id,
                'effective_start_at' => $start->format('Y-m-d\TH:i'),
                'effective_end_at' => $end->format('Y-m-d\TH:i'),
                'reason' => 'Scheduled leave.',
            ], $manager, '127.0.0.1');
            $requester = $this->user(10, 1, [3]);

            $this->assertNotNull($assignment->activated_at);
            $this->assertSame(
                $initialNow->format('Y-m-d H:i:s'),
                $assignment->activated_at->format('Y-m-d H:i:s')
            );
            $this->assertSame('Scheduled', $assignment->derivedStatus());
            $this->assertCreationHistory($assignment, $manager);
            $this->assertAssignmentNotifications($assignment, [
                [$acting->id, 'OFFICER_ACTING_CREATED'],
                [$original->id, 'OFFICER_ACTING_CREATED'],
            ]);

            Carbon::setTestNow($start->copy()->subSecond());
            $this->assertSame('Scheduled', $assignment->derivedStatus());
            $this->assertSame($original->id, app(OfficerActingAuthorityResolver::class)
                ->resolve(Department::findOrFail(1), Role::findOrFail(5), $requester)
                ->id);

            Carbon::setTestNow($start);
            $this->assertSame('Active', $assignment->derivedStatus());
            $this->assertSame($acting->id, app(OfficerActingAuthorityResolver::class)
                ->resolve(Department::findOrFail(1), Role::findOrFail(5), $requester)
                ->id);
            $this->assertSame(2, DB::table('notifications')->count());

            Carbon::setTestNow($end->copy()->subSecond());
            $this->assertSame($acting->id, app(OfficerActingAuthorityResolver::class)
                ->resolve(Department::findOrFail(1), Role::findOrFail(5), $requester)
                ->id);

            Carbon::setTestNow($end);
            $this->assertSame('Expired', $assignment->derivedStatus());
            $this->assertSame($original->id, app(OfficerActingAuthorityResolver::class)
                ->resolve(Department::findOrFail(1), Role::findOrFail(5), $requester)
                ->id);
            $this->assertSame(2, DB::table('notifications')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_authorized_department_ids_follow_primary_and_acting_authority(): void
    {
        $manager = $this->user(1, 1, [2]);
        $primary = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $primary->id);
        $this->selectRole($manager, 2);
        $role = Role::query()->findOrFail(5);
        $resolver = app(OfficerActingAuthorityResolver::class);

        $this->assertSame(
            [1],
            $resolver->authorizedDepartmentIdsFor($primary, $role)
        );
        $this->assertSame(
            [],
            $resolver->authorizedDepartmentIdsFor($acting, $role)
        );

        app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Coverage test.',
        ], $manager, '127.0.0.1');

        $this->assertSame(
            [],
            $resolver->authorizedDepartmentIdsFor($primary, $role)
        );
        $this->assertSame(
            [1],
            $resolver->authorizedDepartmentIdsFor($acting, $role)
        );
    }

    public function test_revocation_restores_original_officer(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);

        $assignment = app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Officer leave.',
        ], $manager, '127.0.0.1');
        app(OfficerActingAssignmentServiceInterface::class)->revokeAssignment(
            $assignment,
            'Officer returned.',
            $manager,
            '127.0.0.1'
        );

        $assignment->refresh();
        $history = DB::table('officer_acting_assignment_histories')
            ->where('officer_acting_assignment_id', $assignment->id)
            ->orderBy('id')
            ->get();
        $inactiveStatusId = DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', 'MANAGER_ASSIGNMENT_STATUS')
            ->where('lookup_values.value_code', 'INACTIVE')
            ->value('lookup_values.id');
        $this->assertCount(3, $history);
        $this->assertSame(
            ['CREATED', 'ACTIVATED', 'REVOKED'],
            $history->pluck('event_type')->all()
        );
        $this->assertSame((int) $inactiveStatusId, (int) $assignment->status_id);
        $this->assertHistorySnapshot(
            $history[2],
            $assignment,
            'REVOKED',
            $manager->id,
            (int) $inactiveStatusId,
            'Officer returned.'
        );
        $this->assertNotNull($assignment->revoked_at);
        $this->assertSame($manager->id, (int) $assignment->revoked_by);
        $this->assertSame('Officer returned.', $assignment->revocation_reason);
        $this->assertAssignmentNotifications($assignment, [
            [$acting->id, 'OFFICER_ACTING_CREATED'],
            [$original->id, 'OFFICER_ACTING_CREATED'],
            [$acting->id, 'OFFICER_ACTING_REVOKED'],
            [$original->id, 'OFFICER_ACTING_REVOKED'],
        ]);

        $resolved = app(OfficerActingAuthorityResolver::class)
            ->resolve(Department::findOrFail(1), Role::findOrFail(5), $this->user(10, 1, [3]));
        $this->assertSame($original->id, $resolved->id);
    }

    public function test_assignment_history_displays_effective_period_and_activation_timestamp(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);

        $assignment = app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Officer leave.',
        ], $manager, '127.0.0.1');

        $response = $this->get(route('officer-acting-assignments.history', $assignment));

        $response->assertOk()
            ->assertSeeText('Finance Officer')
            ->assertSeeText('Finance Department')
            ->assertSeeText('Original: '.$original->name)
            ->assertSeeText('Acting: '.$acting->name)
            ->assertSeeText('Status: Active')
            ->assertSeeText('Effective period:')
            ->assertSeeText('Activated at:')
            ->assertSee($assignment->effective_start_at->format('Y-m-d H:i:s'))
            ->assertSee($assignment->effective_end_at->format('Y-m-d H:i:s'))
            ->assertSee($assignment->activated_at->format('Y-m-d H:i:s'));
    }

    public function test_creation_rolls_back_assignment_history_audit_and_first_notification_on_notification_failure(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);
        $this->failOnSecondNotificationPersistence();

        try {
            app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
                'department_id' => 1,
                'officer_role_id' => 5,
                'acting_officer_id' => $acting->id,
                'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
                'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'reason' => 'Officer leave.',
            ], $manager, '127.0.0.1');
            $this->fail('The simulated notification persistence failure was not raised.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated notification persistence failure.', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('officer_acting_assignments')->count());
        $this->assertSame(0, DB::table('officer_acting_assignment_histories')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_revocation_rolls_back_assignment_history_audit_and_first_notification_on_notification_failure(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $this->selectRole($manager, 2);
        $assignment = app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Officer leave.',
        ], $manager, '127.0.0.1');
        $originalEnd = $assignment->effective_end_at->format('Y-m-d H:i:s');
        $this->failOnSecondNotificationPersistence();

        try {
            app(OfficerActingAssignmentServiceInterface::class)->revokeAssignment(
                $assignment,
                'Officer returned.',
                $manager,
                '127.0.0.1'
            );
            $this->fail('The simulated notification persistence failure was not raised.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated notification persistence failure.', $exception->getMessage());
        }

        $assignment->refresh();
        $activeStatusId = DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', 'MANAGER_ASSIGNMENT_STATUS')
            ->where('lookup_values.value_code', 'ACTIVE')
            ->value('lookup_values.id');
        $this->assertSame((int) $activeStatusId, (int) $assignment->status_id);
        $this->assertNull($assignment->revoked_at);
        $this->assertNull($assignment->revoked_by);
        $this->assertNull($assignment->revocation_reason);
        $this->assertSame($originalEnd, $assignment->effective_end_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, DB::table('officer_acting_assignment_histories')->count());
        $this->assertSame(0, DB::table('officer_acting_assignment_histories')
            ->where('event_type', 'REVOKED')
            ->count());
        $this->assertSame(1, DB::table('audit_logs')->count());
        $this->assertSame(0, DB::table('audit_logs')
            ->where('action', 'OFFICER_ACTING_ASSIGNMENT_REVOKED')
            ->count());
        $this->assertSame(2, DB::table('notifications')->count());
        $resolved = app(OfficerActingAuthorityResolver::class)
            ->resolve(Department::findOrFail(1), Role::findOrFail(5), $this->user(10, 1, [3]));
        $this->assertSame($acting->id, $resolved->id);
    }

    public function test_expired_acting_assignment_restores_explicit_primary(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id, [$acting->id]);
        $this->selectRole($manager, 2);
        app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subDays(2)->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'reason' => 'Expired leave.',
        ], $manager, '127.0.0.1');

        $resolved = app(OfficerActingAuthorityResolver::class)
            ->resolve(Department::findOrFail(1), Role::findOrFail(5), $this->user(10, 1, [3]));
        $this->assertSame($original->id, $resolved->id);
    }

    public function test_wrong_department_candidate_is_rejected(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $acting = $this->user(3, 2, [5]);
        $this->selectRole($manager, 2);

        try {
            app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
                'department_id' => 1,
                'officer_role_id' => 5,
                'acting_officer_id' => $acting->id,
                'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
                'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'reason' => 'Officer leave.',
            ], $manager, '127.0.0.1');
            $this->fail('Cross-department candidate was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_officer_id', $exception->errors());
        }
    }

    public function test_overlapping_assignment_is_rejected(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [5]);
        $this->mapPrimary(1, 5, $original->id);
        $first = $this->user(3, 1, [5]);
        $second = $this->user(5, 1, [5]);
        $this->selectRole($manager, 2);
        $service = app(OfficerActingAssignmentServiceInterface::class);
        $service->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $first->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'First.',
        ], $manager, '127.0.0.1');
        $countsBeforeRejectedAssignment = $this->assignmentSideEffectCounts();

        try {
            $service->createAssignment([
                'department_id' => 1,
                'officer_role_id' => 5,
                'acting_officer_id' => $second->id,
                'effective_start_at' => now()->format('Y-m-d\TH:i'),
                'effective_end_at' => now()->addHours(12)->format('Y-m-d\TH:i'),
                'reason' => 'Conflict.',
            ], $manager, '127.0.0.1');
            $this->fail('Overlapping assignment was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('effective_start_at', $exception->errors());
        }

        $this->assertSame($countsBeforeRejectedAssignment, $this->assignmentSideEffectCounts());
        $this->assertSame([
            'assignments' => 1,
            'history' => 2,
            'audit' => 1,
            'notifications' => 2,
        ], $countsBeforeRejectedAssignment);
    }

    public function test_legacy_hr_acting_records_remain_visible_read_only(): void
    {
        $original = $this->user(2, 1, [4]);
        $this->mapPrimary(1, 4, $original->id);
        $acting = $this->user(3, 1, [4]);
        $manager = $this->user(1, 1, [2]);
        $this->selectRole($manager, 2);
        DB::table('officer_acting_assignments')->insert([
            'department_id' => 1,
            'officer_role_id' => 4,
            'original_officer_id' => $original->id,
            'acting_officer_id' => $acting->id,
            'assigned_by' => 1,
            'status_id' => 3,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Leave.',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('officer-acting-assignments.index'))
            ->assertOk()
            ->assertSeeText('HR Officer')
            ->assertSeeText($original->name)
            ->assertSeeText($acting->name)
            ->assertSeeText('Historical HR assignment · read only');
    }

    public function test_legacy_hr_responsibility_and_acting_mutations_are_rejected(): void
    {
        $manager = $this->user(1, 1, [2]);
        $original = $this->user(2, 1, [4]);
        $acting = $this->user(3, 1, [4]);
        $this->mapPrimary(1, 4, $original->id);
        $this->selectRole($manager, 2);
        $service = app(OfficerActingAssignmentServiceInterface::class);

        try {
            $service->saveResponsibility([
                'department_id' => 1,
                'officer_role_id' => 4,
                'primary_officer_id' => $original->id,
                'backup_officer_ids' => [],
            ], $manager, '127.0.0.1');
            $this->fail('Legacy HR responsibility mutations must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_role_id', $exception->errors());
        }

        try {
            $service->createAssignment([
                'department_id' => 1,
                'officer_role_id' => 4,
                'acting_officer_id' => $acting->id,
                'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
                'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'reason' => 'Legacy path should be blocked.',
            ], $manager, '127.0.0.1');
            $this->fail('Legacy HR Acting mutations must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_role_id', $exception->errors());
        }

        $this->assertSame(0, DB::table('officer_acting_assignments')->count());
    }

    public function test_each_officer_role_uses_explicit_primary_when_multiple_users_have_role(): void
    {
        foreach ([
            4 => 'HR Officer',
            5 => 'Finance Officer',
            6 => 'IT Officer',
        ] as $roleId => $roleName) {
            $first = $this->user(20 + $roleId, 1, [$roleId]);
            $designatedPrimary = $this->user(30 + $roleId, 1, [$roleId]);
            $this->mapPrimary(1, $roleId, $designatedPrimary->id);

            $resolved = app(OfficerActingAuthorityResolver::class)->resolve(
                Department::findOrFail(1),
                Role::findOrFail($roleId),
                $this->user(50 + $roleId, 1, [3])
            );
            $this->assertSame($designatedPrimary->id, $resolved->id, $roleName);
            $this->assertNotSame($first->id, $resolved->id, $roleName);
        }
    }

    public function test_backup_designation_alone_does_not_grant_authority(): void
    {
        $primary = $this->user(2, 1, [4]);
        $backup = $this->user(3, 1, [4]);
        $this->mapPrimary(1, 4, $primary->id, [$backup->id]);

        $resolved = app(OfficerActingAuthorityResolver::class)->resolve(
            Department::findOrFail(1),
            Role::findOrFail(4),
            $this->user(10, 1, [3])
        );
        $this->assertSame($primary->id, $resolved->id);
    }

    public function test_department_manager_can_persist_primary_and_backup_designations(): void
    {
        $manager = $this->user(1, 1, [2]);
        $primary = $this->user(2, 1, [5]);
        $backup = $this->user(3, 1, [5]);
        $this->selectRole($manager, 2);

        $responsibility = app(OfficerActingAssignmentServiceInterface::class)->saveResponsibility([
            'department_id' => 1,
            'officer_role_id' => 5,
            'primary_officer_id' => $primary->id,
            'backup_officer_ids' => [$backup->id],
        ], $manager, '127.0.0.1');

        $this->assertSame($primary->id, $responsibility->primary_officer_id);
        $this->assertSame(
            [$backup->id],
            DB::table('officer_responsibility_backups')
                ->where('officer_responsibility_id', $responsibility->id)
                ->where('is_active', true)
                ->pluck('user_id')
                ->all()
        );
        $this->assertSame(1, DB::table('audit_logs')->count());

        try {
            app(OfficerActingAssignmentServiceInterface::class)->saveResponsibility([
                'department_id' => 1,
                'officer_role_id' => 4,
                'primary_officer_id' => $this->user(4, 1, [4])->id,
                'backup_officer_ids' => [],
            ], $manager, '127.0.0.1');
            $this->fail('Legacy HR responsibility writes must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_role_id', $exception->errors());
        }
    }

    public function test_scoped_permission_seeder_grants_new_permissions_to_managers_only(): void
    {
        DB::table('permission_role')->delete();
        (new OfficerActingPermissionSeeder())->run();

        $this->assertSame(5, DB::table('permissions')
            ->whereIn('permission_name', [
                'officer-acting-assignments.view',
                'officer-acting-assignments.create',
                'officer-acting-assignments.revoke',
                'officer-acting-assignments.history',
                'officer-acting-assignments.manage',
            ])
            ->count());
        $this->assertSame([2], DB::table('permission_role')
            ->distinct()
            ->pluck('role_id')
            ->all());
    }

    public function test_missing_primary_mapping_fails_safely(): void
    {
        $this->user(2, 1, [4]);
        $this->user(3, 1, [4]);

        $this->expectException(ValidationException::class);
        app(OfficerActingAuthorityResolver::class)->resolve(
            Department::findOrFail(1),
            Role::findOrFail(4),
            $this->user(10, 1, [3])
        );
    }

    public function test_cross_department_resolution_is_denied(): void
    {
        $primary = $this->user(2, 1, [4]);
        $this->mapPrimary(1, 4, $primary->id);

        $this->expectException(ValidationException::class);
        app(OfficerActingAuthorityResolver::class)->resolve(
            Department::findOrFail(1),
            Role::findOrFail(4),
            $this->user(10, 2, [3])
        );
    }

    public function test_department_manager_cannot_manage_another_department_responsibility(): void
    {
        $manager = $this->user(1, 1, [2]);
        $this->user(2, 2, [4]);
        $this->selectRole($manager, 2);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(OfficerActingAssignmentServiceInterface::class)->saveResponsibility([
            'department_id' => 2,
            'officer_role_id' => 4,
            'primary_officer_id' => 2,
            'backup_officer_ids' => [],
        ], $manager, '127.0.0.1');
    }

    public function test_self_approval_is_rejected_for_explicit_primary(): void
    {
        $primary = $this->user(2, 1, [4]);
        $this->mapPrimary(1, 4, $primary->id);

        $this->expectException(ValidationException::class);
        app(OfficerActingAuthorityResolver::class)->resolve(
            Department::findOrFail(1),
            Role::findOrFail(4),
            $primary
        );
    }

    public function test_direct_user_workflow_resolution_uses_officer_responsibility(): void
    {
        $original = $this->user(2, 1, [5]);
        $acting = $this->user(3, 1, [5]);
        $this->mapPrimary(1, 5, $original->id, [$acting->id]);
        $manager = $this->user(1, 1, [2]);
        $this->selectRole($manager, 2);
        app(OfficerActingAssignmentServiceInterface::class)->createAssignment([
            'department_id' => 1,
            'officer_role_id' => 5,
            'acting_officer_id' => $acting->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Leave.',
        ], $manager, '127.0.0.1');
        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Assigned HR reviewer',
            'assignee_type' => 'USER',
            'assigned_user_id' => $original->id,
            'eligibility_role_id' => 5,
            'eligibility_department_id' => 1,
        ]);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $step,
            $this->user(10, 1, [3])
        );
        $this->assertSame($acting->id, $resolved->id);
    }

    private function assertCreationHistory(OfficerActingAssignment $assignment, User $performer): void
    {
        $history = DB::table('officer_acting_assignment_histories')
            ->where('officer_acting_assignment_id', $assignment->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $history);
        $this->assertSame(['CREATED', 'ACTIVATED'], $history->pluck('event_type')->all());
        $this->assertNotNull($assignment->activated_at);
        $activeStatusId = DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', 'MANAGER_ASSIGNMENT_STATUS')
            ->where('lookup_values.value_code', 'ACTIVE')
            ->value('lookup_values.id');
        $this->assertSame((int) $activeStatusId, (int) $assignment->status_id);

        foreach (['CREATED', 'ACTIVATED'] as $index => $eventType) {
            $this->assertHistorySnapshot(
                $history[$index],
                $assignment,
                $eventType,
                (int) $performer->id,
                (int) $activeStatusId,
                $assignment->reason
            );
        }
    }

    private function assertHistorySnapshot(
        object $event,
        OfficerActingAssignment $assignment,
        string $eventType,
        int $performerId,
        int $statusId,
        string $reason
    ): void {
        $this->assertSame($eventType, $event->event_type);
        $this->assertSame((int) $assignment->id, (int) $event->officer_acting_assignment_id);
        $this->assertSame((int) $assignment->department_id, (int) $event->department_id);
        $this->assertSame((int) $assignment->officer_role_id, (int) $event->officer_role_id);
        $this->assertSame((int) $assignment->original_officer_id, (int) $event->original_officer_id);
        $this->assertSame((int) $assignment->acting_officer_id, (int) $event->acting_officer_id);
        $this->assertSame($performerId, (int) $event->performed_by);
        $this->assertSame($statusId, (int) $event->status_id);
        $this->assertSame(
            $assignment->effective_start_at->format('Y-m-d H:i:s'),
            $event->effective_start_at
        );
        $this->assertSame(
            $assignment->effective_end_at->format('Y-m-d H:i:s'),
            $event->effective_end_at
        );
        $this->assertSame($reason, $event->reason);
    }

    private function assertAssignmentNotifications(
        OfficerActingAssignment $assignment,
        array $expectedUserTypes
    ): void {
        $notifications = DB::table('notifications')
            ->join('lookup_values', 'lookup_values.id', '=', 'notifications.notification_type_id')
            ->where('notifications.related_type', OfficerActingAssignment::class)
            ->where('notifications.related_id', $assignment->id)
            ->orderBy('notifications.id')
            ->get([
                'notifications.user_id',
                'lookup_values.value_code',
                'notifications.related_type',
                'notifications.related_id',
            ]);
        $actual = $notifications->map(fn (object $notification): array => [
            (int) $notification->user_id,
            $notification->value_code,
            $notification->related_type,
            (int) $notification->related_id,
        ])->all();
        $expected = array_map(
            fn (array $notification): array => [
                (int) $notification[0],
                $notification[1],
                OfficerActingAssignment::class,
                (int) $assignment->id,
            ],
            $expectedUserTypes
        );

        $this->assertCount(count($expected), $notifications);
        $this->assertEqualsCanonicalizing($expected, $actual);
        $notificationKeys = array_map(
            fn (array $notification): string => $notification[0].'|'.$notification[1],
            $actual
        );
        $this->assertCount(count(array_unique($notificationKeys)), $notificationKeys);
        $this->assertSame(count($expected), DB::table('notifications')->count());
    }

    private function assignmentSideEffectCounts(): array
    {
        return [
            'assignments' => DB::table('officer_acting_assignments')->count(),
            'history' => DB::table('officer_acting_assignment_histories')->count(),
            'audit' => DB::table('audit_logs')->count(),
            'notifications' => DB::table('notifications')->count(),
        ];
    }

    private function failOnSecondNotificationPersistence(): void
    {
        $notificationService = app(NotificationServiceInterface::class);
        $calls = 0;
        $mock = \Mockery::mock(NotificationServiceInterface::class);
        $mock->shouldReceive('createForUserWithSystemMessage')
            ->twice()
            ->andReturnUsing(function (...$arguments) use ($notificationService, &$calls) {
                if (++$calls === 2) {
                    throw new \RuntimeException('Simulated notification persistence failure.');
                }

                return $notificationService->createForUserWithSystemMessage(...$arguments);
            });

        $this->app->instance(NotificationServiceInterface::class, $mock);
    }

    private function selectRole(User $user, int $roleId): void
    {
        $this->actingAs($user);
        app('request')->setLaravelSession(app('session')->driver());
        session()->put(User::SELECTED_ROLE_SESSION_KEY, $roleId);
    }

    private function user(int $id, int $departmentId, array $roleIds): User
    {
        $existing = User::query()->find($id);
        if ($existing) {
            return $existing;
        }
        DB::table('users')->insert([
            'id' => $id,
            'name' => 'User '.$id,
            'department_id' => $departmentId,
            'account_status_id' => 1,
            'password' => 'password',
        ]);
        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $roleId]);
        }
        if ($id === 1 && in_array(2, $roleIds, true)) {
            DB::table('department_manager_assignments')->insert([
                'department_id' => $departmentId,
                'user_id' => $id,
                'assigned_by' => $id,
                'assignment_type' => 'PRIMARY',
                'status_id' => 3,
                'start_date' => now()->subYear()->toDateString(),
                'reason' => 'Primary',
                'effective_start_at' => now()->subYear(),
                'effective_end_at' => null,
            ]);
        }
        return User::query()->findOrFail($id);
    }

    private function mapPrimary(int $departmentId, int $roleId, int $primaryId, array $backupIds = []): void
    {
        $responsibilityId = DB::table('officer_responsibilities')->insertGetId([
            'department_id' => $departmentId,
            'officer_role_id' => $roleId,
            'primary_officer_id' => $primaryId,
            'assigned_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ($backupIds as $backupId) {
            DB::table('officer_responsibility_backups')->insert([
                'officer_responsibility_id' => $responsibilityId,
                'user_id' => $backupId,
                'assigned_by' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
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
            $table->string('permission_name');
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type');
            $table->unsignedBigInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('active_primary_department_id')->nullable();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->timestamps();
        });
        Schema::create('officer_acting_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('original_officer_id');
            $table->unsignedBigInteger('acting_officer_id');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedBigInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('officer_responsibilities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('primary_officer_id');
            $table->unsignedBigInteger('assigned_by');
            $table->timestamps();
        });
        Schema::create('officer_responsibility_backups', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('officer_responsibility_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->boolean('is_active')->default(true);
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamps();
        });
        Schema::create('officer_acting_assignment_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('officer_acting_assignment_id');
            $table->string('event_type');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('original_officer_id');
            $table->unsignedBigInteger('acting_officer_id');
            $table->unsignedBigInteger('performed_by');
            $table->unsignedBigInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module');
            $table->text('description')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('notification_type_id');
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('related_type')->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_version_id');
            $table->integer('step_order');
            $table->string('step_name');
            $table->string('assignee_type');
            $table->unsignedBigInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedBigInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
        });
    }

    private function seedRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'MANAGER_ASSIGNMENT_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'NOTIFICATION_TYPE', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'label' => 'Inactive', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 4, 'category_id' => 2, 'value_code' => 'INACTIVE', 'label' => 'Inactive', 'is_active' => true],
            ['id' => 5, 'category_id' => 3, 'value_code' => 'OFFICER_ACTING_CREATED', 'label' => 'Created', 'is_active' => true],
            ['id' => 6, 'category_id' => 3, 'value_code' => 'OFFICER_ACTING_REVOKED', 'label' => 'Revoked', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance Department', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR Department', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Employee/Requester', 'is_active' => true],
            ['id' => 4, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 5, 'role_name' => 'Finance Officer', 'is_active' => true],
            ['id' => 6, 'role_name' => 'IT Officer', 'is_active' => true],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'officer-acting-assignments.view'],
            ['id' => 2, 'permission_name' => 'officer-acting-assignments.create'],
            ['id' => 3, 'permission_name' => 'officer-acting-assignments.revoke'],
            ['id' => 4, 'permission_name' => 'officer-acting-assignments.history'],
            ['id' => 5, 'permission_name' => 'officer-acting-assignments.manage'],
        ]);
        foreach ([1, 2, 3, 4, 5] as $permissionId) {
            DB::table('permission_role')->insert(['permission_id' => $permissionId, 'role_id' => 2]);
        }
    }
}
