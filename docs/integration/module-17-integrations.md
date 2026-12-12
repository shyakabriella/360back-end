# Module 17 integration and runtime

| Dependency | Classification | Verified boundary |
| --- | --- | --- |
| 01 Hotel and scoped RBAC | Present in Git, absent from checkout | `26c36b3` has canonical hotels, memberships and `TenantAccess`. The API adapter fails closed here. The permission seeder requires canonical permission columns. Production tenant role integration awaits consolidation. |
| 05 Settings | Available but incomplete | The settings registry includes hotel timezone, restaurant response, preparation estimates and notification escalation. Use the hotel settings repository when bound. Persisted Module 11 response deadlines remain authoritative. |
| 09 Sessions | Available and verified | Consume Eloquent creation of `CustomerSessionHistory` records, including `session_approved`, `payment_requested`, `session_completed` and `session_expired`. Use session fields for timestamps. |
| 11 Requests | Available and verified | The `ServiceRequestEvent::record` mechanism creates `CustomerServiceRequestHistory` for creation, acknowledgment, start, completion, cancellation, rejection and escalation. Reuse the owning row's timestamps and deadline. The source continues managing business escalation. |
| 12 Waiter Assignment | Available and verified for request/session intervals | Consume `WaiterAssignmentHistory`, using request assignment's parent session assignment and tenant-scoped waiter profile. Recover the old and replacement intervals around handovers. There is no authoritative handover initiation/completion pair for measuring a separate handover latency. |
| 13 Order Management | Present in Git, absent from checkout | Commit `518635e` defines `OrderEvent` with `historyId` and order context, including confirmation, station routing, item readiness and serving. The provider enables consumption only with an actual `OrderTimingSource` binding and event class. That adapter must establish order revision, batch, item, cancellation, readiness and verified serving semantics. Collection is tracked separately. |
| 14 Kitchen | Available but incomplete | Consume `KitchenTicketHistory`. Ticket/profile/station and item receipt, acceptance, preparation, quantity-ready and collection evidence are available. Order-level coordination and some cancellation/assignment detail depend on upstream integration. |
| 15 Bar | Available and verified for preparation evidence | Consume `BarTicketHistory`; use persisted ticket timestamps and estimates and item fulfillment methods. Module 15 remains the owner of collection, source delay escalation and downstream order links. |
| 16 Notifications | Available but incomplete | Module 16 independently consumes source histories. Module 17 has no transport or duplicate escalation listener. `ServiceTargetBreached` is a committed event for eligible newly overdue live timers outside sources with their own alerts. No Module 16 breach consumer is registered in this checkout. |
| Payment settlement | Missing authoritative integration | Concurrent Payment foundation value objects and provider contract supply no verified payment initiation or settlement timestamp for Module 17. Request acknowledgment and session closure are disclosed under their own operational types. |
| Customer timing view | Planned subject to approval | A dedicated participant-scoped policy and authoritative order estimate/fulfillment source are required. |

## Delivery and replay

The provider subscribes to real history-model creation. Source workflows that write histories within a transaction insert the Module 17 inbox item in the same database transaction, so a rollback removes both. Raw history inserts, history sets predating the migration, and code paths that bypass Eloquent require reconciliation. If a source writes its history outside a transaction, the source write and inbox insert are separate statements and reconciliation covers the gap.

The monitor claims a bounded slice by availability, processes each item within its own transaction and updates the inbox receipt with the resulting measurements. Failures remain pending with a five-minute backoff. The identity key deduplicates retries. Projecting reads current authoritative source facts and uses the recorded business timestamp, so reordered deliveries converge without reopening completed lifecycles. The trigger history ID identifies the projection input, which may precede or follow the source milestone being measured. A missing evidence row produces no projection.

Breach rows are locked and unique by measurement. The post-commit event carries the measurement ULID, breach ID, scoped hotel and outlet IDs, source and deadline. Use the breach ID as the deduplication identity for any future Module 16 adapter. The database breach is durable; delivery of the in-process post-commit event is best effort. A durable Module 16 consumer must reconcile against the breach ledger or supply its own outbox. Historical imports mark the projection as replayed and suppress historical alert emission. Notification acknowledgment cannot affect service timing.

## Runtime setup

1. Restore the canonical Module 01 schema and permission registry and bind Module 05 settings storage before enabling staff APIs.
2. Apply the migration through the normal deployment migration process. Seed definitions with `php artisan db:seed --class=ServiceTimePermissionSeeder --no-interaction` and grant permissions to scoped roles. The seeder grants no role permissions.
3. Set `SERVICE_TIME_SCHEDULE_ENABLED=true` in the intended deployment configuration and refresh cached configuration. Run the existing scheduler. The monitor uses one-minute cadence and five-minute overlap protection. Use a shared scheduler cache and a single scheduler leader or operationally equivalent configuration for a multi-instance deployment.
4. Verify the application route list, schedule list and scoped staff credentials in staging. Use the command manually when checking the first ingestion batch.

```sh
php artisan irp:service-time-monitor --limit=250 --no-interaction
php artisan irp:service-time-reconcile service_request --hotel=15 --outlet=48 --from=2026-12-01 --to=2026-12-08 --limit=250 --dry-run --no-interaction
php artisan irp:service-time-reconcile service_request --hotel=15 --outlet=48 --after=12600 --limit=250 --no-interaction
```

The reconciliation cursor is the last successful source history ID. Continue with `--after` and the same filters. UTC dates use an inclusive start and exclusive end. Dry-run counts matches without writes. No scheduler or worker starts in tests. The source model history schema is the integration interface; Module 17 creates neither preparation timers from client input nor notification recipients.
