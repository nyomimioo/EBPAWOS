# Officer Assignment Processes

The code contains more than one assignment model. They must not be treated as interchangeable.

## Assignment concepts

| Concept | Purpose | Authority/effect |
|---|---|---|
| Department Manager assignment | Identifies Primary or Acting managers for a department | Active status and effective dates determine manager scope |
| Legacy Officer responsibility | Maps Department + HR/Finance/IT role to Primary Officer; separate Backup rows exist | Legacy resolver checks active officer eligibility and department |
| Dynamic Officer responsibility definition | Defines responsibility code/name and compatible Request Types | Used by workflow steps and dynamic allocations |
| Dynamic Officer allocation | Assigns a Primary or Backup to a Responsibility with scoped Department/Request Type pairs and effective dates | Primary can be used directly when unique, active, effective, and eligible |
| Acting Officer allocation | Formal, time-bounded substitution using a Primary allocation, Backup allocation, and one exact scope | Backup receives authority only during this active Acting window |
| Employee Registration HR ownership | Separate HR registration assignment path | Explicitly excluded from ordinary request-type allocation responsibilities |

## Dynamic allocation lifecycle

1. A responsibility is configured for an active HR, Finance, or IT role and one or more active Request Types.
2. The allocation must choose Primary or Backup, a valid effective start/end, and at least one Department/Request Type scope.
3. Officers must have an active account and active corresponding role.
4. Primary allocations cannot overlap for the same scope.
5. An Acting allocation must bind a Primary and Backup for the same responsibility, role, and exact scope; the period must fit inside both allocations and cannot overlap another acting period.
6. Revocation ends authority, closes/revokes dependent acting assignments, records allocation history, and writes audit events.
7. Workflow task assignment resolves the effective Primary or current Acting Backup and records a provenance snapshot.

## HR versus Finance/IT administration

Current service rules distinguish authority:

- A Department Manager with `officer-acting-assignments.manage` can manage the Officer allocation scope for authorized departments where the department's configured Officer role matches the responsibility.
- The System Administrator with `officer-work-allocations.manage-non-hr` can configure Finance/IT allocations; the service excludes HR responsibility configuration from this path.
- HR Leave uses a special cross-department allocation sourced from the active Human Resources department and the `HR_LEAVE` responsibility. The resolver verifies the Request Type is the active Leave Request and that the scoped assignment was made through the HR manager authority path.
- Employee Registration is configured through its separate registration ownership module rather than an ordinary request-type workflow responsibility.

These are source-defined authorization rules. The corresponding departments and assignments in the live database were not inspected.

## Backup is not approval authority

An allocation marked BACKUP is only eligible for use as an Acting Officer when it matches the Primary's responsibility/role/scope, remains active and effective, and is referenced by a valid active Acting assignment. The resolver rejects requester self-approval and ambiguous multiple effective assignments.

## Audit and history

Allocation creation/replacement/revocation and Acting assignment operations write audit records. Dynamic task reassignment requires the System Administrator selected role, the allocation-management permission, a reason, and a task that is still current and dynamically assigned; it resolves the current authorized Officer and records a provenance/history record.

### Evidence

- [`OfficerWorkAllocationService.php`](../../app/Services/OfficerWorkAllocationService.php)
- [`OfficerActingAuthorityResolver.php`](../../app/Services/OfficerActingAuthorityResolver.php)
- [`OfficerActingAssignmentService.php`](../../app/Services/OfficerActingAssignmentService.php)
- [`WorkflowExecutionService.php`](../../app/Services/WorkflowExecutionService.php)
- [`TaskAssignmentHistoryWriter.php`](../../app/Services/TaskAssignmentHistoryWriter.php)
- [`2026_12_19_060000_create_officer_acting_assignments_table.php`](../../database/migrations/2026_12_19_060000_create_officer_acting_assignments_table.php)
- [`2026_12_19_070000_create_officer_responsibilities_table.php`](../../database/migrations/2026_12_19_070000_create_officer_responsibilities_table.php)
- [`2026_12_21_160000_add_dynamic_officer_work_allocations.php`](../../database/migrations/2026_12_21_160000_add_dynamic_officer_work_allocations.php)

