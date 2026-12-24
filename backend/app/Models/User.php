<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const SELECTED_ROLE_SESSION_KEY = 'selected_role_id';

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    protected $fillable = [
        'name',
        'employee_number',
        'department_id',
        'position_id',
        'personal_email',
        'company_email',
        'profile_image_path',
        'must_change_password',
        'account_status_id',
        'onboarding_status_id',
        'password',
        'registered_by',
        'company_email_recorded_by',
        'company_email_recorded_at',
        'phone_number',
        'date_of_birth',
        'gender_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'must_change_password' => 'boolean',
            'company_email_recorded_at' => 'datetime',
            'last_login_at' => 'datetime',
            'date_of_birth' => 'date',
            'password' => 'hashed',
        ];
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function accountStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'account_status_id');
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->company_email;
    }

    public function routeNotificationForMail($notification = null): ?string
    {
        return $this->company_email;
    }

    public function onboardingStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'onboarding_status_id');
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'gender_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'registered_by');
    }

    public function companyEmailRecordedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'company_email_recorded_by');
    }

    public function registeredUsers(): HasMany
    {
        return $this->hasMany(self::class, 'registered_by');
    }

    public function usersWithCompanyEmailRecordedBy(): HasMany
    {
        return $this->hasMany(self::class, 'company_email_recorded_by');
    }

    public function address(): HasOne
    {
        return $this->hasOne(Address::class);
    }

    public function profileAddressDraft(): HasOne
    {
        return $this->hasOne(ProfileAddressDraft::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')
            ->withPivot('assigned_at');
    }

    public function hasPermission(string $permission): bool
    {
        $selectedRoleId = $this->selectedRoleIdFromSession();

        if ($selectedRoleId === null) {
            return false;
        }

        return $this->roles()
            ->where('roles.id', $selectedRoleId)
            ->where('roles.is_active', true)
            ->whereHas('permissions', function ($query) use ($permission) {
                $query->where('permission_name', $permission);
            })
            ->exists();
    }

    public function selectedRoleName(): ?string
    {
        $selectedRoleId = $this->selectedRoleIdFromSession();

        if ($selectedRoleId === null) {
            return null;
        }

        return $this->roles()
            ->where('roles.id', $selectedRoleId)
            ->where('roles.is_active', true)
            ->value('role_name');
    }

    public function hasSelectedRole(string $roleName): bool
    {
        return $this->selectedRoleName() === $roleName;
    }

    private function selectedRoleIdFromSession(): ?int
    {
        $request = request();

        if (! $request->hasSession()) {
            return null;
        }

        $roleId = filter_var(
            $request->session()->get(self::SELECTED_ROLE_SESSION_KEY),
            FILTER_VALIDATE_INT
        );

        return $roleId !== false && $roleId > 0 ? $roleId : null;
    }

    public function departmentManagerAssignments(): HasMany
    {
        return $this->hasMany(DepartmentManagerAssignment::class);
    }

    public function departmentManagerAssignmentsAssignedBy(): HasMany
    {
        return $this->hasMany(DepartmentManagerAssignment::class, 'assigned_by');
    }

    public function primaryOfficerResponsibilities(): HasMany
    {
        return $this->hasMany(OfficerResponsibility::class, 'primary_officer_id');
    }

    public function officerResponsibilityBackups(): HasMany
    {
        return $this->hasMany(OfficerResponsibilityBackup::class);
    }

    public function employeeInvitations(): HasMany
    {
        return $this->hasMany(EmployeeInvitation::class);
    }

    public function employeeInvitationsSent(): HasMany
    {
        return $this->hasMany(EmployeeInvitation::class, 'sent_by');
    }

    public function employeeRegistration(): HasOne
    {
        return $this->hasOne(EmployeeRegistration::class, 'employee_user_id')->latestOfMany('id');
    }

    public function employeeRegistrations(): HasMany
    {
        return $this->hasMany(EmployeeRegistration::class, 'employee_user_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class);
    }

    public function requestAttachmentsUploaded(): HasMany
    {
        return $this->hasMany(RequestAttachment::class, 'uploaded_by');
    }

    public function requestStatusHistoriesChanged(): HasMany
    {
        return $this->hasMany(RequestStatusHistory::class, 'changed_by');
    }

    public function workflowRuleSetsCreated(): HasMany
    {
        return $this->hasMany(WorkflowRuleSet::class, 'created_by');
    }

    public function workflowRulesCreated(): HasMany
    {
        return $this->hasMany(WorkflowRule::class, 'created_by');
    }

    public function workflowVersionsCreated(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class, 'created_by');
    }

    public function workflowStepsAssigned(): HasMany
    {
        return $this->hasMany(WorkflowStep::class, 'assigned_user_id');
    }

    public function workflowInstanceHistoriesPerformed(): HasMany
    {
        return $this->hasMany(WorkflowInstanceHistory::class, 'performed_by');
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class, 'acted_by');
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }

    public function tasksCreated(): HasMany
    {
        return $this->hasMany(Task::class, 'created_by');
    }

    public function taskStatusHistoriesChanged(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class, 'changed_by');
    }

    public function taskAssignmentHistoriesPreviouslyAssigned(): HasMany
    {
        return $this->hasMany(TaskAssignmentHistory::class, 'previous_assigned_to');
    }

    public function taskAssignmentHistoriesNewlyAssigned(): HasMany
    {
        return $this->hasMany(TaskAssignmentHistory::class, 'new_assigned_to');
    }

    public function taskAssignmentHistoriesReassigned(): HasMany
    {
        return $this->hasMany(TaskAssignmentHistory::class, 'reassigned_by');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
