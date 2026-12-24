# User Journeys

These journeys describe source-defined paths. A user must have the corresponding active role and permission assignment in the deployed database; those assignments were not checked.

## Employee / Requester

```mermaid
sequenceDiagram
    actor Employee
    participant App
    participant Workflow
    Employee->>App: Sign in and select Employee/Requester
    Employee->>App: Choose active Request Type and submit form
    App->>Workflow: Validate pinned published form/workflow
    Workflow-->>App: Resolve rule, route and authorized assignee
    App-->>Employee: Save request and show progress
    App-->>Employee: Notify on return/approval/rejection
```

Employee/Requester scope is limited to the actor's own requests. Returned requests can be corrected and resubmitted by the owner. A requester cannot approve their own request.

## Department Manager

Select Department Manager role; a valid Primary or currently effective Acting manager assignment determines the authorized department set. The manager can review tasks in that scope and manage the HR officer assignment path for authorized department/request-type scope. Manager acting assignments carry effective dates and reasons.

## HR, Finance, and IT Officers

Select the relevant Officer role. Current tasks are restricted to assignments resolved for that role and responsibility scope. Dynamic allocations match department, request type, responsibility, active status, and effective period. HR Leave may use the special Human Resources source department rule. A user cannot rely on Backup designation alone.

## Final Approver

The Final Approver sees tasks assigned to the user under the selected Final Approver role. The task must correspond to the current workflow step and an active department; self-approval is denied.

## System Administrator

The seeded Administrator permissions focus on system/master-data and workflow configuration. The Administrator dashboard includes system activity and administrative metrics, while its task scope returns no approval tasks. The approval Gate denies `approvals.*` for the selected System Administrator role, and execution services also reject approval actors with an active System Administrator assignment.

The workflow configuration implementation is not verified in this snapshot because the referenced middleware alias is unregistered and the authority implementation files are empty. See [workflow configuration and execution](./workflow-configuration-and-execution.md).

## Selecting or switching roles

One active role is selected automatically. Multiple active roles require a session selection. The context rejects roles not assigned to the user or no longer active; switching regenerates the session. Since permissions are queried against the selected role, a role switch changes permission and DBAC context on subsequent requests.

### Evidence

- [`EnsureSelectedRole.php`](../../app/Http/Middleware/EnsureSelectedRole.php)
- [`SelectedRoleContext.php`](../../app/Services/SelectedRoleContext.php)
- [`RequestSubmissionService.php`](../../app/Services/RequestSubmissionService.php)
- [`DataAccessScopeService.php`](../../app/Services/DataAccessScopeService.php)
- [`WorkflowExecutionService.php`](../../app/Services/WorkflowExecutionService.php)
- [`OfficerWorkAllocationService.php`](../../app/Services/OfficerWorkAllocationService.php)

