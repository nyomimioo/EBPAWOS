# System Architecture

## Product and technical boundaries

The application is a Laravel 12 web application using PHP 8.2, Blade, and Vite. The active route entry point is [`routes/web.php`](../../routes/web.php). `bootstrap/app.php` registers the `selected.role` alias, appends system-message locale middleware to the web group, and comments out API route registration. This audit therefore found a browser/web route surface, not a registered API surface.

The source follows a layered pattern:

```mermaid
flowchart TD
    Browser[Browser / Blade + Vite] --> Routes[Web routes]
    Routes --> Middleware[Auth + selected-role + can checks]
    Middleware --> Controllers[Web controllers / FormRequests]
    Controllers --> Services[Application services]
    Services --> Repositories[Repositories / Eloquent]
    Repositories --> DB[(MySQL schema defined by migrations)]
    Services --> Audit[Audit logs]
    Services --> Notify[Notifications / system messages]
```

## Selected-role authorization

`EnsureSelectedRole` obtains the authenticated user's active roles. It selects the sole active role automatically, redirects users with multiple roles to role selection until one is selected, and denies accounts with no active roles. `SelectedRoleContext::currentRole()` loads the session role through the user's role relationship and requires the role to remain active. Switching role regenerates the session.

`User::hasPermission()` resolves the session role ID, queries only that user's role membership, requires the role to be active, and checks the role-permission relation. This is database-backed at authorization time; there is no permission cache in the inspected implementation.

`AppServiceProvider` defines a dotted-ability Gate hook. It normally delegates to `hasPermission()`, with explicit restrictions for `approvals.*` and `system-messages.*`. Model policies remain separately registered in `AuthServiceProvider`.

## Main data domains

The migration set defines the following domains:

| Domain | Representative tables |
|---|---|
| Identity and access | `users`, `roles`, `permissions`, `role_user`, `permission_role`, positions |
| Organization | `departments`, manager assignments, positions |
| Request processing | `request_types`, `requests`, attachments, request status history |
| Workflow | workflows, versions, rules, conditions/groups, routes, steps, instances, tasks, approval actions, histories |
| Officer authority | responsibilities, allocations, scopes, acting assignments, assignment histories |
| Platform operations | lookup categories/values, system settings/messages, notifications, audit logs |
| Employee onboarding | employee registrations, invitations, HR ownership assignments |

The repository contains 79 migrations and 12 seeder files at the time of inspection. `DatabaseSeeder` calls six seeders; several other permission/notification seeders exist but are not called from it. This is a source inventory only; it does not establish which migrations or seeders ran in a live environment.

## Request and workflow data model

`requests` stores requester, selected submission role (added by a later migration), request type, department, status, request data, and submission time. Form-schema migrations add a schema-version reference. A workflow instance stores the chosen workflow version; tasks and approval actions retain step/version references. The request's workflow and schema pins are assigned by application services rather than requester-submitted IDs.

See [request lifecycle](./request-lifecycle.md) and [workflow configuration and execution](./workflow-configuration-and-execution.md).

## Runtime data not established

No runtime database inspection was performed. The source alone cannot establish actual users, which roles they hold, permission assignments, configured request types, active workflow releases, current approval routes, notification data, or pending tasks.

### Evidence

- [`bootstrap/app.php`](../../bootstrap/app.php)
- [`EnsureSelectedRole.php`](../../app/Http/Middleware/EnsureSelectedRole.php)
- [`SelectedRoleContext.php`](../../app/Services/SelectedRoleContext.php)
- [`User.php`](../../app/Models/User.php)
- [`AppServiceProvider.php`](../../app/Providers/AppServiceProvider.php)
- [`AuthServiceProvider.php`](../../app/Providers/AuthServiceProvider.php)
- [`DatabaseSeeder.php`](../../database/seeders/DatabaseSeeder.php)
- [`2026_12_07_094016_create_requests_table.php`](../../database/migrations/2026_12_07_094016_create_requests_table.php)

