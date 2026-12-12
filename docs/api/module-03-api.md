# Module 03 - Roles and Permissions Management

## Architecture

Module 03 extends the existing tenant-scoped RBAC foundation.

The module reuses:

- users
- roles
- permissions
- role_permissions
- user_roles
- organizations
- hotels
- organization_memberships
- hotel_memberships
- module_one_audits

No duplicate authorization tables are introduced.

## Role scopes

- Platform
- Organization
- Hotel

System roles are protected from hotel-level modification.

Custom role grants remain restricted to the existing
approved custom-role permission allowlist.

## Authentication

Protected endpoints require a valid Sanctum bearer token.

Account administration additionally requires:

- Active user account.
- Completed mandatory password change.
- Full token ability.
- Active canonical platform Super Admin assignment.
- Existing organizations.members.assign permission.

Ordinary users and platform support cannot administer
global user accounts.

## User management endpoints

GET /api/v1/users
POST /api/v1/users
GET /api/v1/users/{user}
PATCH /api/v1/users/{user}
PATCH /api/v1/users/{user}/suspend
PATCH /api/v1/users/{user}/activate

User identifiers are existing numeric account IDs.

### List users

Supported query parameters:

- search
- status: active or suspended
- page
- per_page: 1 to 100

Returns data and pagination metadata.

### Create user

Required fields:

- name
- email
- password
- password_confirmation

Existing AccountPassword validation applies.

Emails are normalized to lowercase.

New users are active and must change their initial password.

Account creation does not assign roles, permissions,
organization memberships or hotel memberships.

Role assignment must use the existing authorized
membership endpoints.

### Update user

Accepted profile field:

- name

Email and password changes are excluded from this endpoint.

Role changes must use authorized membership operations.

### Suspend user

Sets the account status to suspended.

Revokes all personal access tokens.

Invalidates existing password reset requests.

Clears the remember token.

Retains role and membership records.

### Activate user

Restores a suspended account to active status.

Existing role and membership grants are retained.

Previously revoked sessions are never restored.

### Protected accounts

Self-management through ordinary account endpoints is denied.

Accounts possessing platform role assignments cannot be
modified through ordinary account lifecycle endpoints.

Platform administrator management requires a separate
controlled administrative process.

## Role endpoints

GET /api/v1/roles
GET /api/v1/roles/{role}
GET /api/v1/permissions

POST /api/v1/hotels/{hotel}/roles
PATCH /api/v1/hotels/{hotel}/roles/{role}

Hotel scoped role catalogs return:

- is_system
- can_update
- capabilities.can_create
- capabilities.assignable_permissions

Laravel remains the authority for access decisions.

## Membership integration

POST /api/v1/organizations/{organization}/members
PATCH /api/v1/organizations/{organization}/members/{member}
DELETE /api/v1/organizations/{organization}/members/{member}

POST /api/v1/hotels/{hotel}/members
PATCH /api/v1/hotels/{hotel}/members/{member}
DELETE /api/v1/hotels/{hotel}/members/{member}

The existing tenant and role delegation restrictions apply.

## Audit actions

- user.account.created
- user.account.updated
- user.account.suspended
- user.account.activated

Account passwords and access tokens must not be
included in audit event details.

## Response status codes

- 200: Successful request
- 201: Account created
- 401: Authentication required
- 403: Access denied
- 404: Record unavailable
- 409: Invalid lifecycle transition
- 422: Validation error
- 429: Rate limit exceeded

## Automated verification

- tests/Feature/ModuleThreeTest.php
- tests/Feature/ModuleThreeAccountsTest.php

Existing Module 01 and Module 02 regression tests
must continue passing.

## Remaining integration boundaries

The existing operational permission matrix is unchanged.

Additional operational grants require approval during
the respective module integrations.

Full employee HR management is outside this implementation.

Frontend user management and live MySQL acceptance testing
must be completed separately.

Production credential delivery and security review remain
deployment acceptance requirements.
