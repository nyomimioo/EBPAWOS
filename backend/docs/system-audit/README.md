# EBPAWOS System Audit

**Source snapshot reviewed:** 2026-12-24
**Scope:** Laravel application source, migrations, seeders, routes, models, middleware, services, policies, Blade views, and existing documentation.
**Output:** Evidence-based source audit only; no application, test, migration, seeder, or database changes were made.

## Important evidence limits

- No live database was queried. Actual request-type rows, published workflows, active assignments, migration ledger, users, and role-permission assignments are therefore **unverified**.
- Environment files and database backup/archive contents were not inspected.
- No SRS v1.2 file was found in the workspace. Requirements-to-SRS traceability is **not verifiable** until that source document is supplied.
- Seeders describe intended baseline data, not current production values. `RolePermissionSeeder` uses additive synchronization, so existing live assignments may differ.
- The worktree already contained extensive modified and untracked application files when the audit began. Those changes were preserved.
- Automated tests were not run; this documentation-only task did not authorize application/test changes or database interaction.

## Executive assessment

The source implements a custom role-permission system using `role_user`, `permission_role`, and a session-selected active role. Dotted permission abilities are resolved against the selected role by `User::hasPermission()` and the `Gate::before` hook. DBAC query scopes centralize much of request, task, employee, department, report, and activity visibility.

The most urgent source-state issue concerns workflow configuration authorization. Workflow configuration routes reference `workflow.config`, but the Laravel 12 middleware alias list registers only `selected.role`; the referenced authority service and middleware files are zero bytes in this worktree. `WorkflowService` calls the empty authority class, and other public workflow mutation services do not call it. This means configuration paths are not demonstrably operational or protected by the intended exclusive administrator invariant in this snapshot.

Other material limitations: the Access Control screen manages assignments among existing permission rows but does not create, edit, or deactivate permission definitions; the permission schema has no active flag; and role-specific navigation/dashboard behavior still contains role-name checks.

## Audit documents

1. [System architecture](./system-architecture.md)
2. [Roles and permissions](./roles-permissions.md)
3. [Module inventory](./module-inventory.md)
4. [Request lifecycle](./request-lifecycle.md)
5. [Workflow configuration and execution](./workflow-configuration-and-execution.md)
6. [Data access and scope](./data-access-and-scope.md)
7. [Officer assignment processes](./officer-assignment-processes.md)
8. [User journeys](./user-journeys.md)
9. [Notifications and audit trail](./notifications-and-audit-trail.md)
10. [SRS v1.2 traceability](./srs-v1.2-traceability.md)
11. [Gap analysis and recommendations](./gap-analysis-and-recommendations.md)
12. This index and executive summary.

## Existing related documentation

- [Request form and workflow version pinning](../request-form-schema-version-pinning.md)
- [Phase 2C migration 100 preflight and recovery](../phase-2c-migration-100-recovery.md)

## Evidence labels used in this audit

- **Source verified:** directly supported by current source files.
- **Seeded baseline:** present in seed code; not proof of live data.
- **Test-only evidence:** present in test setup/assertions; not proof of deployed runtime behavior.
- **Unverified:** requires the unavailable SRS or an explicitly authorized, read-only live-data inspection.

