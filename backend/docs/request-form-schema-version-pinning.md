# Request Form Schema Version Pinning

New requests store the exact Published Request Form Schema Version used for
validation in `requests.request_form_schema_version_id`. The reference is
written in the initial request transaction, is not mass assignable, and is
never accepted from requester input. The additive migration leaves existing
request rows `NULL`; it does not infer or backfill historical versions.

Returned requests with a pin render and validate against that exact Published
version. The version must belong to the request's original Request Type and
must have been Published no later than the request's submission time. Later
schema publications do not alter the pinned form or its validation.

Workflow Versions also pin a Published Form Schema Version for their Request
Type. A new Workflow draft initializes against the latest Published schema;
publishing a newer schema does not change an already-published Workflow. To
adopt the newer form, create and publish a new Workflow Version. New requests
must use the schema pinned by the active Workflow Version, so the request and
workflow pins remain consistent.

The additive Phase 2B migration
`2026_12_20_100000_add_workflow_approval_routes_and_form_schema_pins.php`
backfills a Workflow Version schema pin only when all existing requests using
that version share the same valid, same-Request-Type Published schema and
submission-time association. Ambiguous or unprovable associations remain
`NULL`; new submissions against such an unconfigured active release fail
safely until a correctly pinned Workflow Version is published. Historical
requests without a route pin remain unpinned and follow the compatibility
route's preserved step order; the migration does not invent a route selection.

For legacy requests without a pin, resubmission uses the unchanged
`WorkflowConditionFieldRegistry` as the compatibility form. This fallback is
available only when the registry defines fields for the Request Type and every
stored value has a scalar value under a registered key. If the legacy data
contains unknown keys, nested values, or has no registry definition, the
request is not safely reconstructable: the form is withheld and resubmission
returns a clear validation error. No schema version is invented, and existing
`request_data` is not rewritten to fit a newer schema.

Workflow rule conditions use AND semantics within each database-backed
Condition Group and OR semantics between groups. Rules are evaluated by
ascending priority, and a matching rule selects an Approval Route; otherwise
the default route is used. Approval authorization remains independent of route
selection. New workflow instances keep their selected route immutable, and
returned requests resume the same instance and route.

Workflow condition operators are defined centrally and exposed according to
the pinned form field type. Choice comparisons use stable option values;
`IN`/`NOT_IN` store their selected value set in
`workflow_rule_conditions.condition_values`. Apply
`2026_12_21_000000_add_condition_values_to_workflow_rule_conditions_table.php`
before configuring those operators:

```powershell
Set-Location 'C:\Users\User\Desktop\EBPAWOS\backend'
php artisan migrate --path=database/migrations/2026_12_21_000000_add_condition_values_to_workflow_rule_conditions_table.php --force
```

That migration is intentionally irreversible because dropping the column
would delete configured condition value sets. Do not execute it until the
target database and pending migration state have been reviewed.
