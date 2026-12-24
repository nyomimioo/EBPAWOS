# Notifications and Audit Trail

## Notifications

Notifications are persisted for a recipient user and may reference a related model. `NotificationService` resolves a system-message code and parameters before calling the repository. Notification listing, unread counts, and read-state changes are user-specific through the repository relationship.

Source-generated notification events include request/task assignment and outcomes, department-manager acting assignments, employee registration/invitation, and related lifecycle events. `LookupValueSeeder` defines the baseline notification type codes. Actual notification rows and enabled message translations are unverified.

System messages have separate view/create/update permissions and are resolved by message code and locale. This allows text to be maintained separately from the code path, but does not make authorization dynamic by itself.

## Audit logs

The `audit_logs` table stores nullable actor ID, action, module, description, target type/ID, IP address, and creation timestamp. The Audit Log page is read-only in the route surface and supports filtering by module, action, actor, search term, date, and sorting.

Multiple services write audit events for role-permission changes, workflow changes/publication, workflow actions, officer assignments/reassignments, settings, Request Types, and other administrative operations. Approval execution also writes workflow-instance history, request/task status history, and approval-action records, which form a business-history trail separate from the generic audit log.

## Monitoring gap

The inspected middleware and authorization paths do not show a centralized audit event for denied authorization attempts. Successful state-changing operations commonly log events, but the source does not establish that unauthorized direct-URL or backend attempts are recorded. Confirm the required audit policy and add centralized, privacy-conscious denied-attempt logging in a separate implementation task if required.

## Data handling note

This audit contains no user names, addresses, credentials, live request contents, or database records.

### Evidence

- [`NotificationService.php`](../../app/Services/NotificationService.php)
- [`NotificationRepository.php`](../../app/Repositories/NotificationRepository.php)
- [`AuditLogService.php`](../../app/Services/AuditLogService.php)
- [`AuditLogController.php`](../../app/Http/Controllers/Web/AuditLogController.php)
- [`2026_12_07_094155_create_notifications_table.php`](../../database/migrations/2026_12_07_094155_create_notifications_table.php)
- [`2026_12_07_094201_create_audit_logs_table.php`](../../database/migrations/2026_12_07_094201_create_audit_logs_table.php)
- [`LookupValueSeeder.php`](../../database/seeders/LookupValueSeeder.php)

