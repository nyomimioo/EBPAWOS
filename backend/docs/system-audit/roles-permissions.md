# Roles and Permissions

## Role catalog in seed code

[`RoleSeeder`](../../database/seeders/RoleSeeder.php) declares seven baseline roles. This is not a live role inventory.

| Seeded role | Intended responsibility in seed description |
|---|---|
| System Administrator | System configuration, users, roles, permissions, and master data |
| Employee/Requester | Personal employee requests |
| Department Manager | Department-scoped review and approval |
| HR Officer | Employee information and HR requests |
| Finance Officer | Finance-related employee requests |
| IT Officer | IT requests and employee system access |
| Final Approver | Workflow-defined final approvals |

## Seeded permission matrix

The following is the baseline assignment encoded by [`RolePermissionSeeder`](../../database/seeders/RolePermissionSeeder.php), not the current database assignment. `PermissionSeeder` creates the dotted names and descriptions. The assignment seeder uses `syncWithoutDetaching`, so rerunning it adds baseline grants but does not remove later grants.

| Role | Baseline permission namespaces and notable actions |
|---|---|
| System Administrator | `dashboard.view`; users view/update/deactivate; roles view/create/update; permissions view/create/update; departments view/create/update/deactivate/merge/reactivate; manager-assignment view/create/revoke; positions view/create/update/deactivate/reactivate; request-types view/create/update/deactivate/reactivate; master-data view/create/update; workflows view/create/update/activate/deactivate; workflow-version publish; reports view/export; audit logs view; notifications view/mark-read; system settings view/update; system messages view/create/update; non-HR officer allocation management; employee-registration settings management |
| Employee/Requester | dashboard; requests view/create/update-draft/submit/correct-returned/resubmit/cancel; notifications view/mark-read |
| Department Manager | dashboard; requests view/submit; officer acting assignment view/create/revoke/history/manage; approvals view/approve/reject/return; tasks view/assign/update/complete; reports view/export; notifications view/mark-read |
| HR Officer | dashboard; users view/register/update; employee registrations create/view; employee invitations view; requests view/submit; approvals view/approve/reject/return; tasks view/update/complete; reports view/export; notifications view/mark-read |
| Finance Officer | dashboard; requests view/submit; approvals view/approve/reject/return; tasks view/update/complete; reports view/export; notifications view/mark-read |
| IT Officer | dashboard; users view/record-company-email; employee registration review; invitations view/send; requests view/submit; approvals view/approve/reject/return; tasks view/update/complete; notifications view/mark-read |
| Final Approver | dashboard; requests view; approvals view/approve/reject/return; tasks view/update/complete; notifications view/mark-read |

Additional seed/migration code also assigns narrowly-scoped officer, employee-registration, and request-submission permissions. See [`OfficerActingPermissionSeeder`](../../database/seeders/OfficerActingPermissionSeeder.php), [`EmployeeRegistrationPermissionSeeder`](../../database/seeders/EmployeeRegistrationPermissionSeeder.php), and the `2026_12_23_*grant*` migrations. Some of these are not called by `DatabaseSeeder`.

## Authorization mechanics

1. The active selected role is held in the session.
2. `SelectedRoleContext` verifies membership and active status.
3. `User::hasPermission()` checks that role's `permission_role` relationship.
4. Dotted route abilities are resolved through `Gate::before`.
5. Policies add resource/business checks; for example, `RolePolicy` limits role-permission editing to a selected System Administrator and prevents changing a role assigned to the actor.
6. `RolePermissionService` validates permission IDs, protects essential System Administrator grants, disallows granting `approvals.*` to that role, and records an audit log.

## Access Control interface limits

The Access Control screen groups existing permissions by the prefix before the dot and saves role-permission assignments. It does **not** expose permission creation, description editing, activation/deactivation, or an inverse permission-to-roles view. `PermissionPolicy` explicitly denies create/update/delete; `Permission` has only `permission_name` and `description` fillable fields.

Although the role policy and seeded permissions include `roles.create` and `roles.update`, the reviewed web routes expose no role CRUD controller/endpoints; the Access Control module is specifically role-permission assignment.

The permissions table migration has no `is_active` column, and the model/authorization check has no permission-active condition. The schema also has no assignment-active field. Thus active permission lifecycle management is not implemented by this schema snapshot. New permission names can be evaluated at runtime if a matching database row and role assignment already exist, but the application UI cannot create that row.

The seeded System Administrator grant set does not include request-submission, task, or approval permissions. `RolePermissionService` also refuses `approvals.*` grants to the System Administrator role. These are code/seed controls, not proof of actual live assignments.

## Role-name coupling

Role names are used directly in policies, workflow rules, dashboard selection, and navigation in addition to DB permissions. The permission checks are selected-role-aware, but the broader behavior is not fully data-configurable. For example, dashboard variants and the System Administrator approval restriction are tied to role-name strings.

### Evidence

- [`RolePermissionSeeder.php`](../../database/seeders/RolePermissionSeeder.php)
- [`PermissionSeeder.php`](../../database/seeders/PermissionSeeder.php)
- [`RolePermissionService.php`](../../app/Services/RolePermissionService.php)
- [`RolePermissionRepository.php`](../../app/Repositories/RolePermissionRepository.php)
- [`PermissionPolicy.php`](../../app/Policies/PermissionPolicy.php)
- [`2026_12_07_093907_create_permissions_table.php`](../../database/migrations/2026_12_07_093907_create_permissions_table.php)
- [`2026_12_19_020000_add_is_active_to_roles.php`](../../database/migrations/2026_12_19_020000_add_is_active_to_roles.php)

