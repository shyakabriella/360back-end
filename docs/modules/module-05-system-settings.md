# Module 05 - System Settings Management

## Architecture

Central settings registry with hotel-specific overrides.

The module reuses the Module 01 hotel_settings storage.
No duplicate hotel settings table is introduced.

## Categories

- General
- Restaurant
- Kitchen
- Bar
- Notifications
- Billing
- Payments
- Inventory
- Human Resources
- Payroll
- Security
- Branding

## Implemented components

- Default settings registry
- Configuration validation
- Numeric normalization
- Boolean normalization
- Decimal percentage preservation
- Hotel settings repository contract
- Hotel settings management service
- Category authorization service
- 25 permission definitions
- Settings update request
- Settings API controller
- Six API route definitions

## Security

- Unknown settings are rejected.
- Category-level permissions are required.
- Login activity logging cannot be disabled.
- Settings changes require authenticated users.
- Hotel-specific storage must enforce tenant isolation.
- Billing and security configuration require strict authorization.

## Integration pending

- Concrete hotel settings repository.
- Module 01 hotel settings storage mapping.
- Module 03 permission and role integration.
- Settings audit history.
- Route registration.
- Complete API and database isolation tests.
- Enforcement of settings by operational modules.
