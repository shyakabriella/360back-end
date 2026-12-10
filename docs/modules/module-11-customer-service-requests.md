# Module 11 Customer Service Requests

The module records customer requests from authorized QR visits. Each request resolves to a participant, session, table, outlet, and hotel. Staff can acknowledge, start, complete, cancel, reject, change priority, or escalate requests within their authorization scope. The module tracks response deadlines, elapsed response time, and audit history.

| Customer action | Request type | Session states |
| --- | --- | --- |
| Call Waiter | call_waiter | Pending, active, payment pending |
| Make Order | make_order | Active |
| To Pay | request_payment | Active, payment pending |
| Cancel | request_cancellation | Active, payment pending |

## Lifecycle and security

- Requests begin pending. Pending requests can be acknowledged, cancelled, or rejected. Acknowledged requests can be started, completed, cancelled, or rejected. In-progress requests can be completed, cancelled, or rejected. Terminal requests cannot reopen.
- Acknowledgment records the employee and timestamp. Response time measures the interval between creation and acknowledgment. Staff cancellation and rejection require reasons. Customers can withdraw their own pending requests, with a default customer-withdrawal reason.
- Customer writes recheck the credential and scoped ownership under locks. Staff require an active Sanctum user, an action-specific hotel and outlet grant, and an active assignment or outlet-wide supervision permission. An unavailable assignment verifier denies ordinary waiter access.
- An idempotency key is scoped to a participant. An identical normalized type and note returns the original while the caller retains access, including after operating conditions change. Different payloads with the same key are rejected. An active slot limits each participant to one unresolved request per type. Other participants can submit independent requests.
- Module 05 settings determine enabled features and the response deadline. Ordering checks Module 06 outlet and table status, operating hours in the hotel timezone, dine-in and QR settings, and the table’s service area. An authorized customer can still request assistance or payment when ordering is closed, subject to feature flags and live-table consistency. Suspended hotels remain subject to the hotel QR-access policy. Outstanding obligations require an authorized staff settlement workflow.

## Database

| Table | Constraints |
| --- | --- |
| customer_service_requests | Unique public ULID, participant/session composite foreign key, unique participant idempotency key, and unique participant/type/active slot |
| customer_service_request_histories | Request, staff, and participant foreign keys, plus a trigger that enforces participant session ownership |

The forward migration adds SQLite and MySQL insert and update guards. Active statuses require slot 1 and terminal statuses require a null slot. Request participant and session ownership is immutable. Participant session ownership is immutable so histories cannot become cross-session references after insertion. The history migration uses a short explicit foreign-key name to fit MySQL’s identifier limit. Existing inconsistent rows block the forward migration before it installs guards. Apply it with writes quiesced and trigger privileges.

## Escalation and session synchronization

Run `php artisan irp:service-requests-escalate` to scan candidates in chunks of 100. Automatic escalation becomes eligible at **the stored response deadline plus the hotel’s current notifications.escalation_seconds interval**. Only unanswered pending requests in eligible sessions qualify. Staff with the escalate permission and assignment or supervision scope can escalate earlier by giving a reason. Both paths lock and recheck the request, preserve the original deadline and creation time, record escalation time and history, and promote normal priority to high. Higher priorities are preserved. Repeated runs do not escalate a request twice.

Add `--reconcile` to close stale waiter calls from terminal sessions. The system records a cancellation and releases the active slot. Order, payment, and cancellation tickets remain available for business resolution. Each request or session is handled independently. The command reports examined, escalated, reconciled, and failed counts. Failures produce a nonzero exit code.

`SERVICE_REQUEST_SCHEDULE_ENABLED=true` enables the once-per-minute schedule entry, overlap prevention, and the Module 09 closure listener. An existing scheduler runner is required. Multiple scheduler hosts need a shared lock-capable cache. Module 09 pending-session rejection and expiry emit CustomerSessionClosed after commit. The listener locks the session before its requests, matching the write lock order. Future completion paths should dispatch the same event in their committing transaction. Reconciliation covers previously closed visits and missed listener runs.

## Events and external boundaries

The application emits ServiceRequestCreated, ServiceRequestAcknowledged, ServiceRequestStarted, ServiceRequestCompleted, ServiceRequestCancelled, ServiceRequestRejected, ServiceRequestEscalated, and ServiceRequestPriorityChanged after commit. Events carry the public request ID, internal routing IDs, request type, status, priority, and history ID. Payloads omit participant identity, credentials, hashes, and notes. Module 16 should use the history ID for deduplication and add a transactional outbox or an equivalent durable mechanism if restart-safe delivery is required.

| Integration | Required behavior |
| --- | --- |
| Module 09 Customer Sessions | Emit the closure event on future terminal paths and require authenticated participant credentials. |
| Module 12 Waiter Assignment | Implement ServiceRequestAssignmentVerifier with current membership, matching hotel/outlet/table ownership, and revocation and reassignment checks. Assignment integration can group notifications by table and type while preserving each request. |
| Module 13 Order Management | Verify order creation or cancellation through ServiceRequestResolutionVerifier. |
| Module 16 Real-time Notifications | Consume committed events, resolve recipients, deduplicate delivery, and implement notifications. |
| Module 17 Service Time Management | Consume deadline, acknowledgment, escalation, and history information for metrics. |
| Modules 18 and 19 Billing and Payments | Verify settlement and financial resolution before completing sensitive requests or clearing obligations. |

Completing a ticket does not modify orders, settle bills, or record payments. Sensitive request types fail closed without a business resolution verifier. Staff-created tickets remain deferred until customer attribution and order and billing authorization are defined.

## Verification

The isolated Module 11 suite passed 83 tests and 416 assertions. Coverage includes customer middleware and credentials, staff Sanctum requests with scoped test grants, tenant rejection, idempotency, lifecycle, transactional events, escalation, and Module 09 expiry reconciliation.

All three migrations applied, rolled back, and reapplied on SQLite and disposable MySQL 8.0.46. MySQL rejected inconsistent slots, participant reparenting, cross-session history, and a concurrent duplicate active request submitted through a second connection. Full MySQL application concurrency remains unverified. The ten route definitions remain outside global registration. Integrated authorization requires the real Hotel model and schema, committed outlet dependencies, tenant gates and permissions, the hotel QR-access verifier, and the settings repository. Tests use a hotel fixture and boundary doubles. [API reference](../api/module-11-api.md)
