# Module 01 completion report

## Implementation and recovery

Commit `26c36b3` on `feature/module-01-hotel-management` established the tenant model, scoped RBAC, public ULIDs, controllers and policies. The implementation on `integration/modules-01-07` adds hotel selection, shared Module 05 settings, and scoped integration with departments, outlets and tables. Those canonical components were already recovered into this working tree before this task. This pass verified and extended them without creating replacement models, routes or tables.

The recovery archive at `/tmp/ashbhub-module01.Tngixt/module01-files.tar.gz` captures affected source files before edits. The private directory also holds the branch, commit and worktree inventory. The archive excludes environment files, credentials and database contents.

The live read-only check confirmed 236 permission definitions, 27 roles, one active platform administrator with the canonical unscoped assignment, 95 permissions attached to the platform Super Admin role, and all four scope triggers. The schema has the canonical organization, hotel, membership, token-context, settings and RBAC columns. Organization and hotel collections were empty. No MySQL writes, schema changes or seed runs were performed.

## Completed behavior

- Verified organization registration, profile validation, lifecycle, search and scoped pagination. Country is the existing organization location field. Street and subnational address fields belong to hotels.
- Verified hotel registration with a public ULID, one shared settings row, profile edits, scoped search and filters, and lifecycle transitions. Existing independent-organization and archived-code rules remain in force.
- Verified membership enrollment, reactivation, role replacement, revocation, and access to multiple authorized hotels. Membership writes now reject inactive accounts while still allowing revocation. The canonical policies and database constraints enforce tenant and role-assignment boundaries.
- Kept Module 01 and Module 05 on the same `hotel_settings` row. Verified category authorization, defaults, selective updates and audit recording.
- Added `capabilities.module01` to login and session responses. It derives from actual platform and tenant grants. Limited tokens, inactive memberships, and suspended tenancy do not advertise ordinary navigation access.
- Generated collection links from validated query parameters for organizations, hotels and catalogs. Verified public identifiers and exclusion of unrelated parameters.
- Verified 29 registered Module 01 routes and two authenticated hotel-context routes, with no duplicate method and URI pairs. No new route paths were needed. The endpoint and permission matrix covers all registrations. [Frontend API contract](../api/module-01-api.md)

## Frontend handoff

The live hotel count of zero explains why the current Next.js `canViewPage` hides Hotels. It requires `meta.total > 0` even for a user authorized to create the first property. The current `AuthUser` type and `readUser` decoder also discard capabilities. Preserve and validate the field in the decoder, replace the row-count predicate with `view_hotels || create_hotels`, and apply the same decision in the workspace navigation and proxy. Add the Organizations entry and protected matcher using its corresponding flags. The backend continues to enforce the permissions in the endpoint matrix regardless of sidebar state.

Next.js files were inspected without edits. Browser navigation and the Module 01 screens still need to consume the new contract. No backend schema or route-registration blocker remains. [Frontend implementation instructions](../api/module-01-api.md#session-capabilities-and-frontend-integration)

## Files

Created in this task

- `docs/api/module-01-api.md`
- `docs/modules/module-01-hotel-management.md`
- `docs/integration/module-01-completion-report.md`

Modified in this task

- `app/Domain/HotelManagement/TenantAccess.php`
- `app/Domain/HotelManagement/TenantManagement.php`
- `app/Http/Controllers/Api/V1/AccessCatalogController.php`
- `app/Http/Controllers/Api/V1/HotelController.php`
- `app/Http/Controllers/Api/V1/OrganizationController.php`
- `app/Modules/Authentication/Resources/AuthenticatedUserResource.php`
- `app/Modules/Authentication/Services/AuthenticationService.php`
- `tests/Feature/ModuleOneTest.php`

## Verification

The focused run exercised Module 01, Modules 01–07 integration, administrator provisioning and authentication. The final full suite also covers the new public-ID, lifecycle and audit assertions. All automated tests ran with SQLite in memory.

| Run | Passed | Failed | Assertions |
| --- | ---: | ---: | ---: |
| Focused authentication, seeding and tenant integration | 45 | 0 | 457 |
| Final full suite | 845 | 0 | 3,200 |

Targeted Pint, PHP syntax checking, API route inspection and Git whitespace checking passed.

```bash
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= php artisan config:show database.default --no-interaction
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= php artisan test --compact tests/Feature/ModuleOneTest.php tests/Feature/ModuleIntegrationTest.php tests/Feature/InitialDatabaseSeederTest.php tests/Feature/Authentication/AuthenticationTest.php
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= php artisan test --compact
php artisan route:list --name=module01 --no-interaction
php artisan route:list --name=auth.hotels --no-interaction
php -l app/Domain/HotelManagement/TenantAccess.php
vendor/bin/pint --dirty --format agent --config /tmp/ashbhub-module01.Tngixt/pint.json
git diff --check
```

The temporary Pint configuration limits formatting to this task's PHP files. PHP syntax checking covered all eight changed PHP files.
