# Module 09 - Customer Session Management

## Implemented foundation

- Customer session requests through table QR codes
- Staff approval and rejection
- One live visit per table
- Automatic table occupancy synchronization
- Multiple customer participants
- Private customer access tokens
- Hashed customer credential storage
- Single-use guest invitations
- Five-minute invitation expiration
- Customer credential renewal and rotation
- Participant access revocation
- Pending session expiration
- Payment-pending session state
- Financial clearance contract
- Table cleaning transition
- Customer and staff API controllers
- 14 API route definitions
- 12 permission definitions

## Database tables

- customer_sessions
- customer_session_participants
- customer_session_histories
- customer_session_invitations

## Business rules

- QR identification is separate from customer authentication.
- Scanning does not automatically occupy a table.
- Session approval requires staff authorization.
- Customers cannot automatically join an existing visit.
- Additional guests require single-use invitations.
- Guest count must not exceed table capacity.
- Customers have individual access credentials.
- Credential expiration does not terminate a live visit.
- Financial clearance is mandatory before closing a live visit.
- Closing a visit revokes customer access.
- Completed visits cannot be reopened.

## Integration pending

- Hotel and organization authorization integration
- Permission seeder integration
- Outlet-scoped staff authorization
- Route registration
- Staff-created customer visits
- Expired credential recovery
- Explicit invitation revocation
- Guest-count modification workflow
- Financial clearance implementation
- Waiter assignment and notifications
- Scheduler configuration
- Complete database and API integration tests
- Concurrent transaction verification on MySQL
- Public request abuse prevention
- Token redaction in logs

## Financial protection

The system must not close active visits without verified
financial clearance from the order and payment modules.
