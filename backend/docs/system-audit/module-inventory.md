# Module Inventory

This is a code-defined module inventory. It does not prove which modules are enabled in the live database.

| Module | Route surface / permission examples | Main backend surfaces | Scope or limitation |
|---|---|---|---|
| Authentication and role context | Guest login, password reset, invitations; authenticated `/role-context` | Auth controllers, `EnsureSelectedRole`, `SelectedRoleContext` | Role session validated against active user-role membership |
| Dashboard | `/dashboard`, `dashboard.view` | `DashboardController`, `DashboardRepository`, `DataAccessScopeService` | Dashboard cards and data vary by selected role; some variations use hardcoded role names |
| Employee directory and registration | `/users`, registration and invitation routes; `users.*`, `employee-registrations.*` | User/registration controllers and services | Employee visibility is constrained by policy and DBAC scopes; registration has a separate ownership flow |
| Organization management | Departments, positions, manager assignments | Department/position/assignment services | Department Manager access is assignment-scoped; System Administrator has broader administrative views |
| HR request type/form configuration | `/request-types`, `/request-types/{id}/form-schemas` | RequestType and RequestFormSchema services/controllers | Form schemas are versioned and published; actual request-type catalog is unverified |
| Access Control | `/access-control`, legacy `/roles/permissions` routes | RolePermissionController/Service/Repository and RolePolicy | Manages assignments among existing permission rows; no permission CRUD UI |
| Workflow configuration | `/workflows`, version, route, step, rule, group, condition routes | Workflow and workflow-configuration services | Routes reference an unregistered `workflow.config` middleware alias in this snapshot; see [gap analysis](./gap-analysis-and-recommendations.md) |
| Request submission and progress | `/requests`, create, show, resubmit | RequestController, RequestSubmissionService, WorkflowExecutionService | Request ownership and selected role are checked; request uses published form/workflow pins |
| Approval tasks | `/tasks`, approve/reject/return | WorkflowExecutionController, WorkflowExecutionService | Task is checked against current workflow step, selected role, assignee, DBAC, and self-approval rules |
| Officer work allocations | `/officer-work-allocations`, HR scoped allocations | Officer allocation controllers/services and authority resolver | Primary/Backup/Acting data, exact scope and period checks; permissions differ between HR and Finance/IT |
| Reports and exports | `/reports`, xlsx/pdf/csv export | ReportsRepository/Service/ExportService | Request reports use shared DBAC scopes; onboarding report visibility is HR-specific |
| Notifications and system messages | `/notifications`, `/system-messages` | Notification and SystemMessage services | Per-user notification retrieval; system-message definitions support localized rendering |
| Audit log | `/audit-logs`, `audit-logs.view` | AuditLogController/Service/Repository | Read/filter UI; multiple mutation services write audit rows |
| System settings | `/system-settings` | SystemSettingController/Service | Maximum Leave duration is used in Leave Request validation |
| Address lookup | `/address-locations/*` | AddressLocationController/Service | Hierarchical location lookup; no separate API route file is registered |

## Route protection pattern

Most sensitive web routes use `can:<dotted-permission>` middleware. Policy-based checks remain for role and user resources. Controllers and FormRequests add checks in several modules, and DBAC scope services constrain records. This is layered in intent, but workflow configuration has a specific current-source gap described in the workflow and gap-analysis documents.

## API surface

`bootstrap/app.php` has API routing commented out. This audit did not find a registered API route set. Do not interpret web routes or Blade visibility as API authorization coverage.

### Evidence

- [`routes/web.php`](../../routes/web.php)
- [`bootstrap/app.php`](../../bootstrap/app.php)
- [`layouts/app.blade.php`](../../resources/views/layouts/app.blade.php)
- [`DataAccessScopeService.php`](../../app/Services/DataAccessScopeService.php)
- [`ReportsRepository.php`](../../app/Repositories/ReportsRepository.php)

