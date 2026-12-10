# Module 08 - QR Code Management

## Implemented functionality

- Unique table QR codes
- Cryptographically secure 256-bit tokens
- Encrypted token storage
- SHA-256 token lookup
- SVG QR image generation
- QR regeneration
- QR revocation
- QR version history
- Transactional bulk generation
- Downloadable SVG images
- Printable HTML table cards
- Public QR resolution
- QR availability rules
- Ten API route definitions
- Eight permission definitions

## Database tables

- table_qr_codes
- table_qr_code_histories

## Business rules

- One current QR code per table.
- Regeneration invalidates the previous QR token.
- Revoked QR codes cannot be resolved.
- QR tokens are excluded from ordinary JSON responses.
- QR generation requires an eligible table and outlet.
- QR identification does not authorize customer actions.
- Scanning does not create a customer session.
- Bulk generation preserves existing active QR codes.

## Integration pending

- HotelQrAccessVerifier implementation.
- HotelSettingsRepository integration.
- Outlet-scoped authorization.
- Permission seeder registration.
- API route registration.
- Database persistence testing.
- Public API and rate-limit testing.
- QR regeneration and revocation integration tests.
- Physical QR scan verification.
- Customer session security.
- QR token redaction in application and proxy logs.
- Customer service frontend domain configuration.

## Production requirement

CUSTOMER_SERVICE_URL must use HTTPS.

The customer frontend must prevent token leakage
through referrers, analytics and third-party scripts.
