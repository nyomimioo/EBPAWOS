# Gap Analysis and Recommendations

Findings below are based on the current worktree source snapshot. No runtime request or live database state was tested.

## Priority findings

| Priority | Finding | Evidence / impact | Recommended next step |
|---|---|---|---|
| Critical | Workflow configuration middleware alias is missing; authority files are empty | Workflow routes reference `workflow.config`; `bootstrap/app.php` registers only `selected.role`; service code calls an empty `WorkflowConfigurationAuthority` file | Restore the authority/middleware implementation, register the alias, then verify route boot and direct HTTP access |
| Critical | Workflow mutation services do not enforce the exclusive administrator invariant themselves | Only `WorkflowService` references the centralized authority class; version/step/rule/condition/group/route mutation services rely on route/form guards and Draft status checks | Add service-level checks to every public mutation method; preserve Draft/version/approval invariants |
| High | Dotted workflow permission checks are not sufficient for exclusive configuration authority | Gate resolves a dotted ability through selected-role permission; the current source does not establish an active, usable invariant check for System Administrator on every mutation path | Use one centralized authority check that requires both selected active Administrator role and required database permission |
| High | Permission definition lifecycle is missing from the UI/schema | `PermissionPolicy` denies create/update and the permission schema has no active flag; Access Control only assigns existing rows | Decide whether permission definitions are intentionally code/migration-managed; if not, design a reversible schema/UI change with audit and duplicate prevention |
| High | Role metadata CRUD is not exposed by the reviewed web routes | `roles.create`/`roles.update` policies and permissions exist, but no role CRUD controller/endpoints were found | Confirm whether role creation/editing is intentionally out of scope; otherwise add secured management paths |
| High | Workflow archive is not routed | Service/controller methods exist, but no archive route is registered; DELETE maps to unused Draft deletion | Add a separate explicit archive endpoint only after authorization and active-state behavior are approved |
| High | Permission/role behavior is partly hardcoded | Dashboard variants, some sidebar branches, built-in DBAC roles, and approval exclusion use role-name checks | Keep business invariants explicit, but document which role semantics are not dynamically configurable; avoid claiming arbitrary roles are fully supported |
| Medium | Permission and assignment revocation state is not represented by active columns | Role has an active flag; permissions and `permission_role` have no active status in the inspected schema | Decide lifecycle semantics; avoid implementing UI toggles without a data model and safe cache invalidation design |
| Medium | Denied-attempt audit is not evident | Successful operations write audit rows; no centralized unauthorized-attempt logger was found | Confirm policy, redact sensitive details, and add rate-conscious security event logging if required |
| Medium | SRS v1.2 and live configuration are unavailable | No SRS file located; no database accessed | Supply SRS and separately authorize read-only production metadata/data checks |
| Medium | API authorization coverage cannot be assessed | API routing is commented out in `bootstrap/app.php` | Confirm whether APIs are out of scope; if introduced, apply selected-role, permission, and DBAC checks there too |
| Medium | Administrator approval denial is broader than the selected-role rule | `WorkflowExecutionService` denies actors with any active System Administrator assignment, even if another authorized role is selected | Confirm the intended dual-role behavior without granting approval authority to the Administrator role itself |

## Positive controls observed

- Selected role membership and active status are validated on each context lookup.
- Permission lookup uses the selected role rather than any role assigned to the user.
- Policies continue to protect resource/business conditions; no global policy removal was observed.
- Workflow request/task checks include current-step consistency, selected step role, self-approval denial, and officer/manager eligibility.
- Primary/Acting authority checks include effective periods and exact scope. Backup designation alone is insufficient.
- Workflow version and form-schema pins preserve the configuration associated with an existing request.
- Many configuration and execution mutations produce audit and workflow-history records.

## Safe follow-up sequence

1. Obtain the approved SRS v1.2 and create requirement IDs/traceability.
2. In a separate, explicitly approved code task, restore the workflow authority implementation and route alias first; add focused service and HTTP denial tests.
3. Verify workflow configuration routes, all mutation entry points, archive exposure, and existing request pin behavior without running migrations against the main database.
4. Decide permission-definition activation/CRUD requirements before changing the schema.
5. Obtain explicit authorization for any read-only live DB inspection; report actual role assignments, request types, published workflows/routes, current assignments, and migration state separately from code evidence.
6. Run regression tests on isolated test databases after implementation; this audit did not run them.

## Migration and data safety

No migration or seeder was executed and no database was modified. The existing [request pinning note](../request-form-schema-version-pinning.md) and [Migration 100 recovery note](../phase-2c-migration-100-recovery.md) explicitly describe unverified MySQL recovery behavior. Those source notes do not establish the live schema or migration ledger.

