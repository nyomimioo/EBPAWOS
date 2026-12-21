# Phase 2C Migration 100 preflight and recovery

`2026_12_20_100000_add_workflow_approval_routes_and_form_schema_pins` is resumable at individual DDL-object boundaries. It validates existing columns, indexes, and foreign keys by definition; compatible indexes or foreign keys under another name are accepted. Incompatible or incomplete definitions stop with an object-specific error.

The migration performs its data backfills in a transaction **after** all DDL has been verified. This protects the data phase but does not make MySQL DDL transactional. If a DDL operation fails, reconcile that exact object and rerun the migration. Do not drop objects or edit the migration ledger to force progress.

Migrations 080 and 090 use the same fail-closed retry approach for their schema objects. Migration 080 creates any wholly missing table and resumes missing indexes or foreign keys on a complete compatible table; an existing table with a partial or unexpected column set is rejected for manual reconciliation. Migration 090 preserves the nullable request pin and can add its missing index or foreign key on retry. Both helpers validate actual column, index, primary-key, engine, foreign-key, and referenced-column definitions where applicable. Existing request data and pins are not backfilled or replaced. These checks are source-level safeguards and have not been verified against MySQL metadata behavior.

Before applying Migration 100, run `php artisan workflow:migration-100-preflight` only after configuring a separate `phase2c_preflight` connection that satisfies all of these safeguards:

- The application environment is not `production`.
- The driver is MySQL, the database name is exactly `ebpawos_phase2c_preflight`, and the account is exactly `phase2c_preflight_ro`.
- The host is `localhost`, `127.0.0.1`, or `::1`, and refers to a disposable, isolated MySQL instance—not a production host or tunnel.
- The account has SELECT/metadata-inspection privileges only. The command itself issues read-only queries and does not run migrations or seeders.
- The isolated database has prerequisite migrations through 090 applied.

The report lists each Workflow Version’s proposed pin or reason it remains unpinned, active release readiness based on publication validation and current Primary/Acting assignee resolution, non-positive legacy step orders, and conflicting route/group associations. When assignment inputs cannot be established, the active release is marked `REQUIRES DATA AUDIT`. The migration never chooses the latest Published schema as a fallback. Resolve every reported conflict and decide how to configure active unpinned Workflows before deployment.

Migrations 080, 090, and 100 are intentionally irreversible after their business data can be written. Their `down()` methods refuse rollback. Use a separately approved forward-recovery plan; do not use rollback commands to recover a partial deployment.

The command and migrations have not been run against any database as part of this remediation. MySQL 8.0.46 partial-DDL recovery, metadata introspection, and locking behavior still require verification on a separately authorized disposable instance. SQLite can provide pure planner coverage but cannot establish MySQL recovery behavior.
