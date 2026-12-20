# Phase 2C Migration 100 preflight and recovery

`2026_12_20_100000_add_workflow_approval_routes_and_form_schema_pins` is resumable at individual DDL-object boundaries. It validates existing columns, indexes, and foreign keys by definition; compatible indexes or foreign keys under another name are accepted. Incompatible or incomplete definitions stop with an object-specific error.

The migration performs its data backfills in a transaction **after** all DDL has been verified. This protects the data phase but does not make MySQL DDL transactional. If a DDL operation fails, reconcile that exact object and rerun the migration. Do not drop objects or edit the migration ledger to force progress.

Before applying Migration 100, run `php artisan workflow:migration-100-preflight` only after configuring a separate `phase2c_preflight` connection that satisfies all of these safeguards:

- The application environment is not `production`.
- The driver is MySQL, the database name is exactly `ebpawos_phase2c_preflight`, and the account is exactly `phase2c_preflight_ro`.
- The host is `localhost`, `127.0.0.1`, or `::1`, and refers to a disposable, isolated MySQL instance—not a production host or tunnel.
- The account has SELECT/metadata-inspection privileges only. The command itself issues read-only queries and does not run migrations or seeders.
- The isolated database has prerequisite migrations through 090 applied.

The report lists each Workflow Version’s proposed pin or reason it remains unpinned, active releases that would be ineligible, non-positive step orders, and conflicting route/group associations. The migration never chooses the latest Published schema as a fallback. Resolve every reported conflict and decide how to configure active unpinned Workflows before deployment.

Migrations 080, 090, and 100 are intentionally irreversible after their business data can be written. Their `down()` methods refuse rollback. Use a separately approved forward-recovery plan; do not use rollback commands to recover a partial deployment.

The command and migration have not been run against any database as part of this remediation. MySQL 8.0.46 partial-DDL recovery and locking behavior still require verification on a separately authorized disposable instance.
