# Workflow Configuration and Execution

## Configuration lifecycle in source

The source models a workflow definition separately from numbered Workflow Versions. A new version is created as Draft and copies configuration from the latest Published version when one exists. Draft steps, routes, rules, and conditions can be edited; the mutation services lock the version and reject edits if it is not Draft. Step deletion also refuses when workflow activity or history references it.

Publishing validates the Request Type, pinned usable form schema, routes/default route, sequential route steps, workflow rules, and approver configuration. A successful publish records publication data, locks configuration when the corresponding column exists, supersedes earlier Published versions, and updates the default version pointer. New submissions require an active workflow with a usable active Published version. Each existing request's workflow instance retains its original `workflow_version_id`.

`WorkflowService::updateWorkflow()` also rejects changing workflow name/description after any version is published. It permits only workflow status operations and new Draft versions to evolve.

## Execution is distinct

Configuration permissions (`workflows.*`, `workflow-versions.publish`) are separate from request/task execution permissions (`requests.*`, `approvals.*`, `tasks.*`). Workflow execution checks the selected active role against the current step, rejects requester self-approval, verifies the task assignment, and applies Department Manager or Officer assignment authority. The `WorkflowApprovalAuthority` helper excludes the System Administrator role from approval action authority.

One implementation detail is stricter than selected-role-only authorization: `WorkflowExecutionService::authorizeTask()` denies approval action if the actor has **any** active System Administrator role assignment, even when another role is selected. Confirm whether dual-role approvers should remain blocked or may act under a separately authorized selected role.

## Current-source authorization defect

This section describes a source finding, not a claim that any live request was made:

1. The workflow configuration routes in [`routes/web.php`](../../routes/web.php) use the middleware alias `workflow.config`.
2. [`bootstrap/app.php`](../../bootstrap/app.php) registers only `selected.role`; the configuration alias is absent.
3. [`EnsureWorkflowConfigurationAuthority.php`](../../app/Http/Middleware/EnsureWorkflowConfigurationAuthority.php) and [`WorkflowConfigurationAuthority.php`](../../app/Services/WorkflowConfigurationAuthority.php) are zero-byte files in the current worktree.
4. `WorkflowService` calls the absent service class, while `WorkflowVersionService`, `WorkflowStepService`, `WorkflowRuleService`, `WorkflowRuleConditionService`, `WorkflowConditionGroupService`, and `ApprovalRouteService` do not call it. They enforce Draft/version integrity but not the administrator-plus-database-permission invariant at service entry points.
5. The route's additional `can:workflows.*` check is a permission check, not proof of exclusive System Administrator authority. The Gate hook authorizes dotted abilities using the selected role's permission unless an explicit exception applies.

Therefore workflow configuration routes and mutation services are **not verified as both usable and securely administrator-exclusive in this snapshot**. The empty files and pre-existing dirty worktree were not changed by this audit.

## Archive status

`WorkflowService::archiveWorkflow()` marks a non-active workflow Archived and writes an audit event; it refuses active workflows and does not delete the record. However, `WorkflowController::archive()` has no corresponding route in `routes/web.php`; the existing `DELETE /workflows/{workflow}` route maps to `destroy()`, which deletes only an unused Draft workflow. The archive operation is consequently not exposed through the reviewed web route table.

## Required follow-up

Restore/implement the centralized authority service and middleware in a separately approved code task; register and test the alias; enforce the same invariant inside every public configuration mutation service; ensure UI checks use the same invariant; wire an explicit archive route if required; and test both authorized and denied direct service and HTTP calls. Do not treat a successful Draft guard as authorization.

### Evidence

- [`WorkflowService.php`](../../app/Services/WorkflowService.php)
- [`WorkflowVersionService.php`](../../app/Services/WorkflowVersionService.php)
- [`WorkflowStepService.php`](../../app/Services/WorkflowStepService.php)
- [`WorkflowRuleService.php`](../../app/Services/WorkflowRuleService.php)
- [`WorkflowRuleConditionService.php`](../../app/Services/WorkflowRuleConditionService.php)
- [`WorkflowConditionGroupService.php`](../../app/Services/WorkflowConditionGroupService.php)
- [`ApprovalRouteService.php`](../../app/Services/ApprovalRouteService.php)
- [`WorkflowController.php`](../../app/Http/Controllers/Web/WorkflowController.php)
- [`WorkflowApprovalAuthority.php`](../../app/Support/Workflow/WorkflowApprovalAuthority.php)
- [`2026_12_19_010000_create_workflow_publications_table.php`](../../database/migrations/2026_12_19_010000_create_workflow_publications_table.php)

