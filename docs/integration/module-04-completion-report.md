# Module 04 - Department Management

## Backend

The existing department management implementation is retained.

Existing functionality includes:

- 16 department templates
- Custom hotel departments
- Department hierarchy
- Department activation and deactivation
- Department archiving
- Employee assignments
- Manager assignments
- Tenant-scoped authorization

## Workspace integration

GET /api/v1/hotels/{hotel}/department-workspace

Requires:

- Authenticated active account
- Full authentication token
- Completed mandatory password change
- Hotel-scoped departments.view permission

Returns:

- Hotel context
- Authorized department permissions
- Department statistics
- Paginated department directory
- Active parent department options
- Available templates
- Selected department
- Paginated department employees and managers
- Eligible active hotel employees

Supported query parameters:

- search
- status
- page
- department
- employee_search
- employee_page
- member_page
- manager_page

The existing department mutation services remain responsible
for final validation, lifecycle restrictions and authorization.

No automatic permissions are granted to assigned managers.

## Frontend

Protected page:

/departments

Features:

- Property selection
- Department statistics
- Search and status filtering
- Department registration and editing
- Parent department selection
- Department hierarchy
- Template initialization
- Employee and manager assignments
- Activation and deactivation
- Archival
- Permission-controlled actions

## Verification

Automated backend tests, TypeScript, ESLint and production
build results must be recorded from actual command output.

Live acceptance testing remains required with registered
organizations, hotels and authorized user accounts.

## Database

No replacement department tables are introduced.
No existing permission grants are modified.
