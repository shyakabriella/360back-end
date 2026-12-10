# Module 04 - Department Management

## Status

Core implementation created.
Hotel membership and authorization integration pending.

## Database tables

- department_templates
- departments
- department_memberships
- department_managers

## Implemented functionality

- 16 reusable department templates
- Custom hotel departments
- Department hierarchy
- Circular hierarchy prevention
- Department activation
- Department deactivation
- Department archiving
- Employee assignments
- Multiple department memberships
- Department manager assignments
- Multiple managers per department
- Request validation
- API resources
- API controllers
- 15 API route definitions
- 13 permission definitions

## Business rules

- Departments belong to individual hotels.
- Department names and codes must be unique within a hotel.
- Parent departments must belong to the same hotel.
- Circular department relationships are prohibited.
- Employees must have active hotel memberships.
- Managers must have active department memberships.
- Removing a department membership deactivates
  its corresponding manager assignment.
- Departments with active dependencies cannot be archived.
- Manager assignment does not automatically grant permissions.

## Integration requirements

- Module 01 Hotel model and hotel membership verification.
- Module 03 scoped authorization gates.
- DepartmentSeeder registration in DatabaseSeeder.
- Registration of routes/modules/departments.php.
- Hotel suspension enforcement.
- Membership revocation synchronization.
- Audit logging.
- Complete functional and tenant security tests.
