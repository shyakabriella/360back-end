# Database seeding and initial administrator

The canonical Module 01 implementation from `integration/modules-01-07` is present in this checkout. Database seeding requires its tenant and RBAC migrations. The configured local MySQL schema was verified empty and left untouched.

## Roles and grants

There are 27 canonical templates in three scopes. Hotel templates gain authority through assignments tied to an active organization and hotel membership. The seeder adds the documented grants and preserves manual grants and tenant-specific roles.

| Scope | Canonical slugs |
| --- | --- |
| Platform | `super_admin`, `platform_support` |
| Organization | `hotel_owner` |
| Hotel | `general_manager`, `operations_manager`, `department_manager`, `food_beverage_manager`, `restaurant_manager`, `restaurant_supervisor`, `waiter`, `head_chef`, `chef`, `kitchen_assistant`, `bar_manager`, `bartender`, `cashier`, `procurement_manager`, `procurement_officer`, `inventory_manager`, `storekeeper`, `finance_manager`, `accountant`, `internal_auditor`, `hr_manager`, `hr_officer`, `payroll_officer`, `employee` |

- `super_admin` receives the 95 canonical Modules 01–07 permissions through the pivot. Platform authority checks require an active role and an assignment with both tenant IDs null.
- `platform_support` receives `organizations.view` and `hotels.view`.
- `hotel_owner` receives the baseline within its organization scope, excluding `organizations.create`, `organizations.activate` and `organizations.suspend`. Policies also enforce the platform-only enrollment boundary.
- `general_manager` receives hotel profile, settings and membership grants, role assignment and catalog reads, department, outlet and table permissions, and the approved settings categories.
- `operations_manager` receives hotel profile read and basic hotel, general and billing settings access.
- `restaurant_manager`, `restaurant_supervisor`, `bar_manager` and `waiter` receive hotel, outlet, service area, operating hours and table reads. `restaurant_manager` also receives outlet open and close and table status update.
- Other hotel templates receive `hotels.view`. The later module registries have no approved default role mappings in this checkout. Assignments for those permissions require a separate authorization decision.

## Administrator

The default identity is ASHBHUB Administrator at `admin@ashbhub.com`. First creation validates against the shared authentication password rules, stores a hash, marks the account active and verified, assigns the unscoped Super Admin grant and records the provisioning audit in the same transaction. An assignment or audit failure rolls back account creation. A rerun verifies the existing active, verified administrator and preserves its hash. A case-insensitive email collision with an unprivileged account requires separate explicit authorization.

## Migration and rollout

The users, login activities and Sanctum personal access token migrations precede tenant management. The four original RBAC migrations create ID and timestamp scaffolds. The canonical forward migrations complete them with public ULIDs, scoped grants, unique keys, foreign keys and scope triggers.

- `2026_12_10_160330_create_module_one_tenant_tables.php` creates the canonical organizations, hotels, memberships, hotel settings and audit tables before departments and outlets.
- `2026_12_10_160331_complete_module_one_role_scaffolds.php` adds authorization constraints to the original RBAC tables.
- `2026_12_10_170000_add_integrated_settings_and_token_hotel.php` adds hotel context to Sanctum tokens and configuration to hotel settings.
- The customer session invitation migration uses an explicit index name that fits MySQL's 64-character identifier limit.

From the backend root, confirm Laravel uses the intended local configuration and that the target is the empty local schema. Apply the migrations and seed only after confirming both checks.

```bash
php artisan config:show app.env --no-interaction
php artisan config:show database.default --no-interaction
php artisan migrate --no-interaction && php artisan db:seed
```

Enter the new administrator's password at the hidden prompt. For unattended initialization, supply `IRP_ADMIN_PASSWORD` through the process environment or secret configuration and run `php artisan db:seed --no-interaction`.

## Browser integration

Next.js has same-origin endpoints for sign-in and session verification. Its configured API target is the local Laravel instance on port 8000. The login page still posts no request and shows a placeholder message. Wire the form to `POST /api/auth/login` and navigate to `/dashboard` on success. Protect the dashboard layout by verifying the session with Laravel through the existing server-side proxy helpers. Admin-only data should come from Laravel-authorized endpoints. The frontend checkout was inspected without edits.

## Verification

- All 63 migrations ran on a private MySQL 8.0.46 instance. A real terminal seeding run verified hidden password entry and created the active, verified administrator with the canonical unscoped `super_admin` grant.
- Live HTTP requests verified `POST /api/v1/auth/login`, bearer-authenticated `GET /api/v1/auth/me`, and access to the protected organization, role and permission APIs. Requests to `/auth/me` without a token returned 401.
- The Cashier placeholder was replaced by journal persistence and rollback tests on SQLite in memory.
- The full SQLite suite passed all 841 tests with 3,120 assertions. PHP syntax checks passed for all 72 added or changed PHP files. The API route list contained 165 registrations with unique method and URI combinations.

## Exact permission identifiers

The current branch supplies 236 distinct identifiers, of which 95 belong to the canonical Modules 01–07 baseline. Order Management has a registry on `feature/module-13-order-management`. Its 20 identifiers become eligible when that module's registry is integrated. Authentication uses account and token policies, and Module 03 uses the existing scoped RBAC foundation. No standalone registry is available here for Billing, Payments, Finance and Accounting, Inventory Product Management or Recipe Management.

### organizations (8)

- `organizations.create`
- `organizations.view`
- `organizations.update`
- `organizations.activate`
- `organizations.suspend`
- `organizations.members.view`
- `organizations.members.assign`
- `organizations.members.remove`

### hotels (12)

- `hotels.create`
- `hotels.view`
- `hotels.update`
- `hotels.activate`
- `hotels.suspend`
- `hotels.delete`
- `hotels.restore`
- `hotels.settings.view`
- `hotels.settings.update`
- `hotels.members.view`
- `hotels.members.assign`
- `hotels.members.remove`

### roles (4)

- `roles.view`
- `roles.create`
- `roles.update`
- `roles.assign`

### permissions (2)

- `permissions.view`
- `permissions.assign`

### department-templates (1)

- `department-templates.view`

### departments (12)

- `departments.view`
- `departments.create`
- `departments.update`
- `departments.activate`
- `departments.deactivate`
- `departments.archive`
- `departments.members.view`
- `departments.members.assign`
- `departments.members.remove`
- `departments.managers.view`
- `departments.managers.assign`
- `departments.managers.remove`

### settings (25)

- `settings.defaults.view`
- `settings.general.view`
- `settings.general.update`
- `settings.restaurant.view`
- `settings.restaurant.update`
- `settings.kitchen.view`
- `settings.kitchen.update`
- `settings.bar.view`
- `settings.bar.update`
- `settings.notifications.view`
- `settings.notifications.update`
- `settings.billing.view`
- `settings.billing.update`
- `settings.payments.view`
- `settings.payments.update`
- `settings.inventory.view`
- `settings.inventory.update`
- `settings.hr.view`
- `settings.hr.update`
- `settings.payroll.view`
- `settings.payroll.update`
- `settings.security.view`
- `settings.security.update`
- `settings.branding.view`
- `settings.branding.update`

### outlets (21)

- `outlets.view`
- `outlets.create`
- `outlets.update`
- `outlets.archive`
- `outlets.activate`
- `outlets.deactivate`
- `outlets.open`
- `outlets.close`
- `outlets.areas.view`
- `outlets.areas.create`
- `outlets.areas.update`
- `outlets.areas.archive`
- `outlets.hours.view`
- `outlets.hours.update`
- `outlets.members.view`
- `outlets.members.assign`
- `outlets.members.remove`
- `outlets.stations.view`
- `outlets.stations.create`
- `outlets.stations.update`
- `outlets.stations.archive`

### tables (10)

- `tables.view`
- `tables.create`
- `tables.bulk-create`
- `tables.update`
- `tables.archive`
- `tables.activate`
- `tables.deactivate`
- `tables.status.update`
- `tables.history.view`
- `tables.layout.update`

### qr-codes (8)

- `qr-codes.view`
- `qr-codes.generate`
- `qr-codes.regenerate`
- `qr-codes.revoke`
- `qr-codes.download`
- `qr-codes.bulk-generate`
- `qr-codes.history.view`
- `qr-codes.print`

### customer-sessions (12)

- `customer-sessions.view`
- `customer-sessions.create`
- `customer-sessions.approve`
- `customer-sessions.reject`
- `customer-sessions.update`
- `customer-sessions.complete`
- `customer-sessions.cancel`
- `customer-sessions.payment.request`
- `customer-sessions.participants.view`
- `customer-sessions.participants.add`
- `customer-sessions.participants.revoke`
- `customer-sessions.history.view`

### menus (20)

- `menus.view`
- `menus.create`
- `menus.update`
- `menus.publish`
- `menus.unpublish`
- `menus.archive`
- `menus.categories.view`
- `menus.categories.create`
- `menus.categories.update`
- `menus.categories.archive`
- `menus.items.view`
- `menus.items.create`
- `menus.items.update`
- `menus.items.archive`
- `menus.items.price.update`
- `menus.items.availability.update`
- `menus.variants.manage`
- `menus.modifiers.manage`
- `menus.images.manage`
- `menus.translations.manage`

### service-requests (12)

- `service-requests.view`
- `service-requests.view-all`
- `service-requests.create`
- `service-requests.acknowledge`
- `service-requests.start`
- `service-requests.complete`
- `service-requests.cancel`
- `service-requests.reject`
- `service-requests.priority.update`
- `service-requests.escalate`
- `service-requests.history.view`
- `service-requests.reports.view`

### waiter-assignment (22)

- `waiter-assignment.profiles.view`
- `waiter-assignment.profiles.create`
- `waiter-assignment.profiles.update`
- `waiter-assignment.profiles.activate`
- `waiter-assignment.profiles.deactivate`
- `waiter-assignment.availability.view`
- `waiter-assignment.availability.update`
- `waiter-assignment.availability.self`
- `waiter-assignment.tables.view`
- `waiter-assignment.tables.assign`
- `waiter-assignment.tables.release`
- `waiter-assignment.tables.transfer`
- `waiter-assignment.tables.auto-assign`
- `waiter-assignment.sessions.view`
- `waiter-assignment.sessions.assign`
- `waiter-assignment.sessions.transfer`
- `waiter-assignment.requests.view`
- `waiter-assignment.requests.assign`
- `waiter-assignment.requests.transfer`
- `waiter-assignment.workload.view`
- `waiter-assignment.history.view`
- `waiter-assignment.reports.view`

### kitchen (24)

- `kitchen.profiles.view`
- `kitchen.profiles.create`
- `kitchen.profiles.update`
- `kitchen.profiles.activate`
- `kitchen.profiles.deactivate`
- `kitchen.operations.view`
- `kitchen.operations.update`
- `kitchen.staff.view`
- `kitchen.staff.assign`
- `kitchen.staff.release`
- `kitchen.tickets.view`
- `kitchen.tickets.view-all`
- `kitchen.tickets.accept`
- `kitchen.tickets.reject`
- `kitchen.tickets.start`
- `kitchen.tickets.ready`
- `kitchen.tickets.priority.update`
- `kitchen.tickets.estimate.update`
- `kitchen.tickets.assign`
- `kitchen.tickets.transfer`
- `kitchen.tickets.collect`
- `kitchen.tickets.history.view`
- `kitchen.workload.view`
- `kitchen.reports.view`

### bar (26)

- `bar.profiles.view`
- `bar.profiles.create`
- `bar.profiles.update`
- `bar.profiles.activate`
- `bar.profiles.deactivate`
- `bar.operations.view`
- `bar.operations.update`
- `bar.staff.view`
- `bar.staff.assign`
- `bar.staff.release`
- `bar.tickets.view`
- `bar.tickets.view-all`
- `bar.tickets.accept`
- `bar.tickets.reject`
- `bar.tickets.start`
- `bar.tickets.ready`
- `bar.tickets.priority.update`
- `bar.tickets.estimate.update`
- `bar.tickets.assign`
- `bar.tickets.transfer`
- `bar.tickets.collect`
- `bar.tickets.history.view`
- `bar.workload.view`
- `bar.reports.view`
- `bar.tickets.cancel`
- `bar.waste.record`

### notifications (3)

- `notifications.view`
- `notifications.report`
- `notifications.retry`

### service-time (9)

- `service-time.view`
- `service-time.view-assigned`
- `service-time.view-own`
- `service-time.report`
- `service-time.employee-report`
- `service-time.manage-targets`
- `service-time.target-history`
- `service-time.classify`
- `service-time.correct`

### cashier (5)

- `cashier.registers.manage`
- `cashier.registers.assign`
- `cashier.shifts.operate`
- `cashier.shifts.review`
- `cashier.reports.view`

