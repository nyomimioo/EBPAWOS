# Request Lifecycle

## Requester submission flow

```mermaid
flowchart TD
    A[Authenticated user selects active role] --> B[Choose active Request Type]
    B --> C[Render currently published form schema]
    C --> D[Submit request data]
    D --> E[Validate account, department, role, schema and business rules]
    E --> F[Resolve active published workflow version]
    F --> G[Evaluate workflow rules and select route]
    G --> H[Resolve first approver and record assignment provenance]
    H --> I[Create request, workflow instance, task and histories]
    I --> J[Notify task assignee]
```

`RequestController` supplies the currently selected role to `RequestSubmissionService`. The service verifies the submitted role remains active and belongs to the requester; it also restricts eligible submission roles. Department Manager and HR Officer submissions are limited to their own Leave Request. If the requester has a manager or HR role, Leave submission through Employee/Requester role is rejected so the selected role can be used for the intended final-approver path.

The service requires an active employee account and active department, an active Request Type, a usable Published Form Schema Version, and an active Published Workflow Version. It validates dynamic request data against the pinned form schema. For the exact type name `Leave Request`, it additionally validates start/end dates, inclusive duration, maximum Leave duration setting, and annual balance.

## Persistence and version pins

The transaction stores the request and its submitted role, form-schema version pin, and workflow instance version. Workflow routing then selects the current active published version and a matching approval route. The first task is assigned to a resolved approver and an assignment-history record is written. The requester does not supply trusted workflow-version or approver IDs.

See the existing [Request Form Schema Version Pinning](../request-form-schema-version-pinning.md) note for legacy rows and migration backfill behavior. That note is source documentation, not a live-database verification.

## Processing and outcomes

The seeded status vocabulary includes Draft, Submitted, pending review states, Returned, Approved, Rejected, and Cancelled. Workflow execution records a selected-role ID on approval actions, advances the workflow instance, changes request/task status, writes status and workflow histories, writes audit events, and sends notifications.

- **Approve:** advances to the next route step or completes the request.
- **Reject:** closes the workflow as rejected and notifies the owner; a reason is required.
- **Return:** moves the request to Returned / waiting-for-requester and requires a reason.
- **Resubmit:** is limited to the owner and uses the pinned schema when present; legacy fallback is constrained to registered compatibility fields.

An actor cannot approve their own request. The task must be the current workflow step and assigned to the authorized actor under the selected role. A request is not routed to a currently inactive department or arbitrary user ID.

## Rules and approval routes

An active rule set belongs to a Request Type. Active rules are evaluated by priority, then ID. Condition groups use AND within a group and OR between groups; legacy conditions without groups use AND. The first matching rule selects a version/route, otherwise the configured default applies. The Leave route evaluator fails closed rather than using a default when configured Leave rules exist but none match the submitter role and request details.

## Live-data unknowns

No actual Request Type names, active schemas, published version numbers, rules, routes, requests, or approval history were read from a database. `Leave Request` is a code-defined special case; this is not proof that a corresponding live Request Type row exists.

### Evidence

- [`RequestController.php`](../../app/Http/Controllers/Web/RequestController.php)
- [`RequestSubmissionService.php`](../../app/Services/RequestSubmissionService.php)
- [`WorkflowReleaseResolver.php`](../../app/Services/WorkflowReleaseResolver.php)
- [`WorkflowRuleEvaluatorService.php`](../../app/Services/WorkflowRuleEvaluatorService.php)
- [`WorkflowExecutionService.php`](../../app/Services/WorkflowExecutionService.php)
- [`LookupValueSeeder.php`](../../database/seeders/LookupValueSeeder.php)
- [`2026_12_07_094016_create_requests_table.php`](../../database/migrations/2026_12_07_094016_create_requests_table.php)

