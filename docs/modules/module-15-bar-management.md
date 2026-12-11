# Module 15 Bar Management

Module 15 executes beverage preparation for an outlet station. Order Management owns confirmation, preparation routing, serving, order amendments and all customer financial state. A waiter may collect available beverages while the rest of the order is still in preparation. Collection records the physical handoff to the waiter. Serving remains an Order Management operation.

## Station and staff

A Bar profile belongs to one Module 06 preparation station inside one hotel and outlet. Active Module 06 station types `bar` and `coffee` can operate through this module. Juice and cocktail products can route to a `bar` station. Their names are not extra Module 06 station types.

Profiles are created active and closed. Managers can configure capacity, default estimate, whether staff must supply an estimate, and automatic priority escalation. Opening and resuming require eligible beverage staff. Busy and paused profiles retain confirmed tickets and permit existing preparation to continue. New acceptance requires an open profile with capacity. Pending and fully ready tickets do not use preparation slots. Pending tickets and ready items awaiting collection remain obligations. Closing and deactivation require verification of locally unresolved tickets and authoritative unimported obligations. Deactivation also requires a closed profile.

The default capacity is 15 and the allowed range is 1–200. Estimates range from 1 to 120 minutes and default to 10. On creation, Module 05 Bar settings supply the profile defaults when a settings repository is available. Explicit station configuration takes precedence and persists on the profile. Authorized acceptance and estimate changes supply the ticket-level duration. Subsequent changes to hotel defaults apply to new profiles. Existing profiles retain their saved configuration. Automatic acceptance is rejected. Delay escalation uses the hotel notification settings when available. Reports use the hotel timezone for calendar dates and timestamps are stored in the application's UTC timezone.

The eligibility adapter requires a current active user, an authoritative active hotel membership, active matching outlet membership, and an active station. If the station belongs to a department, the user must be an active member of that department. A bartender needs a `bartender` outlet assignment at a bar station. A barista uses Module 06's existing `bartender` outlet qualification at a coffee station. A bar manager needs an outlet manager or supervisor assignment. A bar assistant needs an employee or bartender outlet assignment. Each role is also checked against an existing Bar permission. The module uses authoritative outlet assignment and gate decisions because a separate employment and certification registry is unavailable here.

A local station assignment confers no global grant. An eligible bartender or barista with ticket acceptance permission can see unassigned pending work and claim it by accepting. Once assigned, preparation responsibility is individual. Scoped managers with the station management assignment and station-wide view permission can see all station tickets and take operations their gates allow. Global permissions and local station responsibilities must both be valid. Waiter collection uses order/session assignment, independently of preparation staff assignments.

Managers can assign, transfer or choose the least loaded eligible worker. Balancing counts unresolved assigned tickets and breaks ties by assignment order. Staff handover transfers unresolved tickets and releases the previous assignment transactionally. It requires a reason, an eligible replacement, and transfer and release permissions. Service history retains the original acceptor, timestamps and estimates. Account suspension can proceed immediately. A manager can hand over the suspended worker's obligations afterward.

## Tickets and quantities

A ticket imports through the trusted Order gateway, keyed by a preparation-batch ULID. The gateway must return the authoritative confirmed batch and item snapshots. A retry with an identical snapshot returns the original ticket and receipt time. A changed snapshot returns a reconciliation conflict. A legacy item can gain missing fulfillment metadata on a verified retry with matching original snapshots. The service audits that backfill. The current Order branch appends revisions inside a station batch, so this checkout cannot safely reconcile revised batches automatically.

The normal flow is pending, accepted, preparing, partially ready, ready, then collected. Rejection and cancellation are terminal. Work can begin at item level. Direct-stock items can be made ready from the accepted state. A mixed ticket stays partly ready while remaining items are in preparation, even if the waiter already collected all currently available items. Terminal tickets cannot be reopened by preparation; a retry at the same cumulative target adds no history.

Fulfillment method comes from the preparation snapshot:

- `direct_stock` uses the recorded beverage classification and allows fulfillment immediately after acceptance. Stock verification runs when the inventory gateway is bound.
- `fresh_preparation` requires a recorded preparation start. A fresh beverage can also have a recipe.
- `recipe_based` requires a recorded start and preserves authoritative product, recipe and version references when supplied. Inventory owns recipe ingredients, measurements and unit conversion.

Readiness and collection requests use cumulative targets. The ordered quantity is immutable through the services. Historical ready quantity includes replacements. Effective readiness equals historical ready less disposed. Collection is bounded by effective readiness less already collected. Cancellation reduces the authorized order quantity only with Order Management approval. Cancellation of prepared, uncollected units adds a prepared disposition and preserves the original readiness fact. The system conservatively disallows cancellation of collected quantities.

Prepared beverage waste records quantity, reason, actor and operation ULID in ticket history, separately from order cancellation. A damaged or spilled prepared drink can be disposed and replaced without increasing the customer's authorized quantity. Pre-preparation ingredient loss, location-only incidents and arbitrary measurement units require the future Inventory and Consumption and Losses integration. Rejection records an authorized operational issue through the Order resolution contract. Any remaining prepared or collected items must be resolved before rejection. Bar operations leave settlement and financial remedies to their owning modules.

Reports show the first original estimated-ready deadline, current revised deadline, first full-ready timing, and collection timing. Staff preparation totals use the recorded actor of each readiness operation. Reported replacement volume is the quantity prepared above original ordered quantities, a lower bound when tickets are still in flight. Metrics are operational beverage quantities.

## Audit, transactions and notifications

The six Bar tables are `bar_station_profiles`, `bar_staff_assignments`, `bar_tickets`, `bar_ticket_items`, `bar_ticket_histories` and `bar_operational_histories`. Existing public ULID uniqueness and foreign keys are preserved. The forward migration adds baseline estimates, fulfillment metadata, disposition, unique operation ULIDs, and SQLite/MySQL trigger checks for statuses, capacity, active staff slots and quantity bounds. Station, ticket and item ownership is scoped through the existing foreign keys. The global unique order-item reference is preserved because the separate Module 13 schema also associates each order item with one preparation batch. Actual Order foreign keys depend on the integration schema.

Mutations lock hotel, outlet, station, profile, ticket and relevant items before authorizing or updating preparation. The common hotel/outlet lock also coordinates with local table and waiter handover operations. An Order adapter must share the transaction, retain its own authoritative locks through synchronization, use the same tenant lock order for new confirmations, and prevent shared field updates through the generic Order preparation endpoints for Bar-routed items.

A ticket audit row also produces a `BarTicketChanged` event after commit. Its type comes from the audit event, and the payload contains an operation ULID plus hotel, outlet, station, ticket and order public IDs. Priorities and delays are annotated in the history. A normal ticket aged at least 30 minutes moves ahead of younger tickets to avoid starvation. Within the aged group, order is by receipt time and ticket ID. Other tickets sort urgent, high, normal, then by receipt time and ID.

Run `php artisan irp:bar-escalate-delays --batch=100 --after=0 --dry-run` to inspect a bounded batch. Remove `--dry-run` to record overdue acceptance, start, preparation or collection. A missed original preparation deadline survives estimate revisions. Each delay type is reported once per ticket. The opt-in scheduler uses an overlap lock and a rotating cursor. No process is started by the module. Order reconciliation requires an authoritative enumerator and stable batch revision semantics, so the reconciliation command is pending.

Future Module 16 notifications should resolve the current responsible waiter through Module 13 and Module 12 before delivery. The after-commit event is in-process. Reliable external delivery needs a durable outbox or a consumer that reconciles operation ULIDs from committed history. Event delivery does not change preparation or payment state.

## Integration status

| Module | Responsibility and current dependency |
| --- | --- |
| 01–03 | This checkout lacks the Hotel model and production tenant membership and RBAC bindings. The eligibility adapter denies access if the membership dependency is missing. Production registration also needs the employee public-ID directory. |
| 05 | Uses the existing Bar, general and notification registry keys. Hotel overrides require a configured settings repository. |
| 06 | Uses active bar/coffee station types, outlet memberships and department references. |
| 10 | The authoritative menu/preparation snapshot needs a supported fulfillment method plus product and optional recipe references. Product names never determine classification. |
| 12 | The responsibility verifier reads live session assignments and current waiter eligibility. The production Order gateway must resolve the authoritative session and invoke that verifier transactionally. |
| 13 | Exists only on a separate branch. Its item lifecycle uses whole-line states and lacks Bar's cumulative collection, disposition and revision synchronization contract. It must provide confirmed snapshots, synchronization, rejection and cancellation approval, and unimported obligations. |
| 14 | Bar has no dependency on Kitchen services. A shared Order routing decision must explicitly give `bar` and `coffee` batches one preparation writer. Coordination requires integration tests after Order Management is available. |
| 16, 17 | Consume committed operation identifiers for scoped notifications and reporting. Serving and billing remain downstream. |
| 22–26 | Supply authoritative product and recipe IDs, conversions, reservations and durable consumption/waste posting. Availability verification does not deduct stock. The proposed consumption trigger is a successful readiness increment, or stock fulfillment for direct-stock items. An adapter must persist the request with the readiness transaction and deduplicate delivery by operation ULID. |
| 31, 32 | Consume station workload, actor-attributed performance and operational beverage quantities. Settlement and revenue use their own authoritative sources. |

Production registration remains disabled. SQLite workflow/HTTP tests use the actual Bar services and isolate unavailable integration boundaries. The full checkout's MySQL migrations require a pre-existing Hotel schema and stop at Module 09's oversized `customer_session_invitations_customer_session_id_expires_at_index`. The six Bar migrations were separately applied, rolled back and reapplied on a disposable MySQL 8.0.46 instance with a Hotel fixture.

The isolated Bar test suite passed 147 tests with 445 assertions, including the original 136 tests. It covers scoped API registration, mixed-drink preparation and collection, real waiter session handover, staff replacement, assignment, reporting, concurrent-update invariants at the service boundary, and rollback and after-commit behavior. Separate MySQL processes contended on import, acceptance, readiness and collection. The MySQL run also checked raw quantity integrity, foreign keys and transaction rollback. Pint and PHP syntax checks passed for the Bar change set.

## Change-set files

### Created (30)

- `app/Console/Commands/EscalateBarDelays.php`
- `app/Modules/Bar/Contracts/BarEmployeeDirectory.php`
- `app/Modules/Bar/Contracts/BarOrderObligationVerifier.php`
- `app/Modules/Bar/Contracts/BarOrderResolutionGateway.php`
- `app/Modules/Bar/Controllers/BarDisplayController.php`
- `app/Modules/Bar/Events/BarTicketChanged.php`
- `app/Modules/Bar/Resources/BarStaffAssignmentResource.php`
- `app/Modules/Bar/Resources/BarStationProfileResource.php`
- `app/Modules/Bar/Resources/BarTicketHistoryResource.php`
- `app/Modules/Bar/Resources/BarTicketItemResource.php`
- `app/Modules/Bar/Resources/BarTicketResource.php`
- `app/Modules/Bar/Services/BarAudit.php`
- `app/Modules/Bar/Services/BarCancellationService.php`
- `app/Modules/Bar/Services/BarDelayEscalationService.php`
- `app/Modules/Bar/Services/BarEmployeeEligibility.php`
- `app/Modules/Bar/Services/BarEstimateService.php`
- `app/Modules/Bar/Services/BarReportingService.php`
- `app/Modules/Bar/Services/BarStaffHandoverService.php`
- `app/Modules/Bar/Services/BarTicketAssignmentService.php`
- `app/Modules/Bar/Services/BarTicketPriorityService.php`
- `app/Modules/Bar/Services/BarTicketRejectionService.php`
- `app/Modules/Bar/Services/BarWaiterResponsibility.php`
- `app/Modules/Bar/Services/BarWasteService.php`
- `app/Modules/Bar/Services/SynchronizesBarTicketStatus.php`
- `config/bar_additional_permissions.php`
- `database/migrations/2026_12_11_090904_extend_bar_preparation_tracking.php`
- `docs/api/module-15-api.md`
- `docs/modules/module-15-bar-management.md`
- `routes/modules/bar.php`
- `tests/Feature/Bar/BarWorkflowTest.php`

### Modified (18)

- `app/Models/BarTicket.php`
- `app/Models/BarTicketHistory.php`
- `app/Models/BarTicketItem.php`
- `app/Modules/Bar/Contracts/BarInventoryGateway.php`
- `app/Modules/Bar/Contracts/BarOrderGateway.php`
- `app/Modules/Bar/Policies/BarTicketAuthorization.php`
- `app/Modules/Bar/Services/BarCollectionService.php`
- `app/Modules/Bar/Services/BarItemPreparationService.php`
- `app/Modules/Bar/Services/BarOperationalService.php`
- `app/Modules/Bar/Services/BarProfileService.php`
- `app/Modules/Bar/Services/BarStaffAssignmentService.php`
- `app/Modules/Bar/Services/BarTicketLifecycleService.php`
- `app/Modules/Bar/Services/BarTicketReceivingService.php`
- `app/Modules/Bar/Services/BarTicketRules.php`
- `app/Modules/Bar/Services/BarTicketWorkloadVerifier.php`
- `app/Providers/AppServiceProvider.php`
- `config/bar.php`
- `routes/console.php`
