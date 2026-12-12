# Module 16 Integrations

| Source | Capture and routing |
| --- | --- |
| Module 09 | Eloquent customer-session histories capture requests, approvals, payment requests and terminal transitions. `CustomerSessionClosed` schedules an immediate recheck of actionable alerts. Closed or expired sessions lose customer inbox access when their credentials become invalid. |
| Module 11 | Persisted service-request history is captured in the source transaction. The existing `ServiceRequestEvent` subclasses also feed an idempotent after-commit replay path. Creation, priority and withdrawal target responsible staff. Customer outcomes target the original participant. Escalations use the owning module's history and reach qualified supervisors. |
| Module 12 | Session assignment, session transfer, request assignment and request-transfer histories drive staff alerts. The reconciliation pass updates recipients when ownership changes. |
| Module 13 | Commit `518635e` provides `OrderEvent(type, historyId, orderPublicId, hotelId, outletId, sessionId, tableId, stationId, actorId, waiterProfileId)`. Its `order_histories` table is authoritative. The optional adapter handles submission, confirmation, rejection, cancellation, approved amendment/cancellation and readiness. The event and table are absent on the current branch. |
| Module 14 | Kitchen ticket history records receipt, acceptance, preparation start, ready quantity and collection. Full readiness is derived from a ready quantity history whose resulting status is `ready`. The inspected Kitchen code has no committed delay, rejection or cancellation history producer. |
| Module 15 | Bar ticket histories are captured atomically. `BarTicketChanged` also feeds an idempotent replay path using the operation ID and ticket ID to find the canonical history. Receipt, acceptance, assignment, transfer, preparation start, readiness, delay, collection, cancellation and rejection are supported. |
| Module 17 | Measure from source histories and timestamped business transitions. Use notification acknowledgement only for notification-response reporting. Future separately approved supervisor alerts can use a persisted, scoped Module 17 history identity. |

Modules 14 and 15 can notify assigned station staff without Module 13. Once the canonical `orders` table is available, preparation notices can use its scoped session and original participant to resolve readiness recipients. A ticket's stored order number or table name is insufficient to resolve a customer reliably.

## Transactions and recovery

Eloquent history creation listeners append the outbox on the same database connection. Atomicity depends on the source operation writing the history inside its transaction. A rolled-back history and its outbox entry both disappear. Queue dispatch after commit is a latency optimization. If it fails, the scheduler can pick up the outbox or recipient row.

Module 13 inserts history with the query builder and emits after commit. If it is integrated, its listener is restart-safe only after the outbox row exists. Scheduled `--reconcile` can recover recognized history writes committed in the preceding 24 hours without an outbox row, including missed callbacks and query-builder audit writes. Capture outside a source transaction has the same reconciliation dependency. Alert expiry still uses the original source timestamp. Neither replay nor scheduling promises recovery outside this lookback for missed outbox writes.

The outbox unique constraint is `(source, history_id)`. Delivery jobs use a locked notification record and a recipient lease. Persisted attempt sequence numbers are unique per recipient. An interrupted send can leave its outcome ambiguous. Recovered workers create a new attempt once the lease expires. The client should key inbox entries by public ULID and deduplicate repeated frames by public ULID plus sequence. Send retries can cause duplicate frames.

## Runtime setup

Restore the canonical Module 01 hotel schema, model, `TenantAccess` and scoped permission registry first. Bind the existing hotel membership, settings repository, QR access, waiter eligibility and station eligibility contracts. Keep source module permissions and role grants scoped to active employment and assignments. Use the current Module 01 migration and merge process to reconcile the placeholder ACL tables in this checkout.

Run the Module 16 migration and permission seeder in the intended deployment environment as part of the existing change process.

```sh
php artisan migrate --no-interaction
php artisan db:seed --class=NotificationPermissionSeeder --no-interaction
php artisan queue:work database --queue=notifications --timeout=30 --no-interaction
php artisan schedule:work --no-interaction
```

In production, run the queue under a process supervisor. Configure one scheduler or use shared cache locks. Laravel cron can invoke `schedule:run` each minute and will continue through the minute for the 30-second notification task. Keep the queue reservation timeout above the worker timeout; the current database queue default is 90 seconds. The notification lease lasts 75 seconds. The `irp:notifications-process --reconcile` command can verify intake and recover work in a controlled runtime. Failed outbox jobs back off and become terminal after three exhausted queue-job runs. Review Laravel's failed job store and the module ledger when investigating a terminal failure.

```dotenv
NOTIFICATION_QUEUE_CONNECTION=database
NOTIFICATION_QUEUE=notifications
NOTIFICATION_SCHEDULE_ENABLED=true
```

With no notification broadcast connection configured the inbox remains available through REST. For an approved Reverb installation, use Laravel's `php artisan install:broadcasting --reverb` workflow in a branch and preserve the module's broadcasting configuration and custom auth routes during install. Reverb and its Pusher protocol dependency are absent from the checked-in lockfile. Configure the Reverb app credentials through the deployment secret store and restrict allowed origins to the frontend.

```dotenv
NOTIFICATION_BROADCAST_CONNECTION=reverb
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_HOST=your-websocket-host
REVERB_PORT=443
REVERB_SCHEME=https
```

Run `php artisan reverb:start --host=127.0.0.1 --port=8080` under a process supervisor behind TLS termination. Verify broadcaster acceptance, actual WebSocket receipt, live reconnects and authorization across tenant and participant boundaries in staging. Redis is optional for a single Reverb instance and database-backed queues. To use Redis queues and shared cache in staging, provision a Redis service and approved client, set `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PORT`, secrets, `CACHE_STORE=redis` and `NOTIFICATION_QUEUE_CONNECTION=redis`, then run `php artisan queue:work redis --queue=notifications --timeout=30`. Configure `REVERB_SCALING_ENABLED=true` for multi-instance Reverb. The repository has Laravel Redis connection configuration. This runtime has neither PhpRedis nor Predis.

## Frontend contract

Discover the opaque private channel using the relevant employee or participant API. Use a Pusher-compatible authorizer and the same credential to obtain the socket signature. The `notification.available` event contains `public_id` and `sequence` only. In Laravel Echo, the private channel argument omits the protocol's `private-` prefix and the custom auth request includes it. Re-fetch the item via REST and recover through the inbox on connection, reconnect and periodic refresh. A previously signed socket can remain connected until transport disconnect, so the payload contains only an opaque ID and sequence, with fresh authorization required for every detail lookup.

Use the backend's alert flags, priority, volume, locale and localization key. The fixed English message provides a display fallback. Client translations and speech synthesis depend on supported browser voices. Require a user gesture to enable sound and speech because browsers commonly block autoplay. Avoid playing audio for expired, resolved or already acknowledged alerts. REST polling keeps the inbox usable when an audio or socket capability is unavailable.
