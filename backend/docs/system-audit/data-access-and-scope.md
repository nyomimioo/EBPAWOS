# Data Access and Scope

RBAC answers which actions are allowed. DBAC constrains which records are visible or actionable. The application centralizes many record scopes in `DataAccessScopeService`; this service is used by dashboard/report repositories and workflow queries. A visible menu item is not the data boundary.

## Source-defined record scopes

| Selected role | Request/employee/task scope observed in source |
|---|---|
| System Administrator | Broad administrative access to request, department, and employee query builders. The task query deliberately returns no approval tasks for this selected role. This does not grant approval authority. |
| Employee/Requester | Own requests only; employee queries are limited to the actor. Approval task query is empty. |
| Department Manager | Own requests plus requests in departments where the actor has a valid active Primary or Acting manager assignment; department and task access is constrained to authorized department scope and active department. |
| HR / Finance / IT Officer | Own requests plus workflow requests/tasks tied to active responsibility and exact department/request-type scope, current role, assignee, and recorded assignment provenance. HR recovery has a separate explicit path. |
| Final Approver | Request/task visibility relies on current tasks assigned to the actor and workflow-step role; the requester cannot be the actor. |

## Task consistency guards

Task scopes require a current in-progress workflow instance, and the instance's current step, request, and version must match the task. When a route is selected, the task step must belong to that route, except for explicit recovery-stage handling. Active departments are required. These checks reduce ID manipulation risk and prevent viewing a stale task as currently actionable.

## Acting and Backup limits

Manager and officer acting authority is time-bounded and tied to active assignment records. Dynamic officer resolution checks exact Department + Request Type + Responsibility tuples, active role/account, effective periods, and the scope record. A Backup designation alone does not confer authority: execution resolution uses the backup only through a valid effective Acting allocation. Requester self-approval is rejected.

## Dashboard and report consistency

Dashboard request/task queries and report request queries use `DataAccessScopeService`. Report filters narrow the already-scoped query; they do not replace it. Reports export the same filtered report data as the on-screen reports.

## Cautions

- This is source-level behavior only; the current database schema, data, and runtime query plans were not inspected.
- `DataAccessScopeService` uses role-name classification for built-in business roles, so arbitrary new roles do not automatically inherit equivalent scopes.
- Some legacy and recovery branches are schema-conditional. Their behavior depends on the deployed migrations and existing data.
- `notifications()` scopes by authenticated user through the user's relationship, separate from request/department DBAC.

### Evidence

- [`DataAccessScopeService.php`](../../app/Services/DataAccessScopeService.php)
- [`WorkflowStepAssigneeEligibility.php`](../../app/Services/WorkflowStepAssigneeEligibility.php)
- [`OfficerActingAuthorityResolver.php`](../../app/Services/OfficerActingAuthorityResolver.php)
- [`WorkflowExecutionService.php`](../../app/Services/WorkflowExecutionService.php)
- [`ReportsRepository.php`](../../app/Repositories/ReportsRepository.php)
- [`DashboardRepository.php`](../../app/Repositories/DashboardRepository.php)

