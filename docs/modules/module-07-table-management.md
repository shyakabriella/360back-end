# Module 07 - Table Management

## Implemented functionality

- Individual table creation
- Bulk table creation
- Unique table codes per outlet
- Table capacity and shape
- Service area assignment
- Table information updates
- Table activation and deactivation
- Table service status transitions
- Table status history
- Floor layout positioning
- QR ordering availability configuration
- Ten API route definitions
- Ten permission definitions

## Database tables

- outlet_tables
- outlet_table_status_histories

## Service statuses

- available
- reserved
- occupied
- cleaning
- out_of_service

## Business rules

- Tables belong to one hotel and outlet.
- Service areas must belong to the same outlet.
- Table codes are unique within an outlet.
- Bulk creation is transactional.
- Occupied and reserved tables cannot be deactivated.
- Manual status changes cannot create or end occupancy.
- Customer sessions will control occupancy.
- Out-of-service transitions require a reason.

## Integration pending

- Outlet-level authorization
- Permission registry integration
- API route registration
- Customer session integration
- Database persistence and tenant isolation tests
- Table archive dependency protection
- QR code integration
