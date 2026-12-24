# SRS v1.2 Traceability

## Status: source document unavailable

No SRS v1.2 file was found in the current workspace during filename discovery. Consequently, this document does **not** claim a requirement-by-requirement comparison against SRS v1.2.

Please provide the approved SRS v1.2 artifact before using this as formal requirements traceability. Do not treat seeders, UI labels, historical user requests, or this audit as a substitute for the approved specification.

## Current source evidence map (not SRS traceability)

| Topic | Current source evidence | Assessment |
|---|---|---|
| Selected-role RBAC | Selected role is stored in session and permissions query that role | Source verified |
| Permission administration | Role-permission assignment UI exists; permission-definition CRUD is denied/not routed | Partial |
| Department/record scope | `DataAccessScopeService` scopes requests, tasks, employees, reports, and activities | Source verified; live data unverified |
| Workflow definition versioning | Draft/published/superseded lifecycle and request workflow-version pin are present in source | Source verified; migration/live schema unverified |
| Exclusive workflow configuration authority | Routes refer to an unregistered alias; authority class/middleware files are empty | Not operationally verified; high-priority gap |
| Officer authority | Primary, Backup, Acting, effective periods, responsibility and exact scope are represented in source | Source verified; live assignments unverified |
| Actual request types and workflows | No live DB inspection; only code-defined `Leave Request` special handling and seed definitions reviewed | Unverified |
| Notifications/audit | Source services and schemas exist | Source verified; live event completeness unverified |

### Evidence

- [`README.md`](./README.md)
- [`roles-permissions.md`](./roles-permissions.md)
- [`workflow-configuration-and-execution.md`](./workflow-configuration-and-execution.md)
- [`data-access-and-scope.md`](./data-access-and-scope.md)
- [`officer-assignment-processes.md`](./officer-assignment-processes.md)

