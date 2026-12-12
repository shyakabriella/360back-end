# Module 17 completion report

## Status

The Service Time backend is implemented and verified for the available customer-session, service-request, waiter-assignment, Kitchen and Bar sources. Production staff access, end-to-end Order timing, payment settlement timing and notification delivery from Module 17 breaches remain dependency-blocked. They are excluded from claims of completion.

## Repository and baseline

The run began on `feature/module-15-bar-management` at `0be9c24`. The repository had one registered worktree and uncommitted Bar, notification, routing and instruction changes. Bar advanced independently to `9859af9`, and Module 16 documentation and Module 19 Payment foundation files appeared in the shared tree during this run. Module 17 added one entry to the existing bootstrap provider array. It did not change other modules' source files, seeders, routes, tests, configuration or environment files.

Installed versions were PHP 8.4.27, Laravel 13.46.0, Sanctum 4.5.0 and Pest 5.4.0. The actual application database was configured for MySQL. All PHP automated tests ran with an explicit SQLite in-memory configuration, foreign keys enabled and an empty URL override. The new test class additionally refused other database configurations.

| Run | Passed | Failed | Deprecated reported | Assertions | Duration |
| --- | ---: | ---: | ---: | ---: | ---: |
| Initial full baseline | 763 | 0 | 0 | 2,466 | 21.145 s |
| Affected Modules 05, 09, 11, 12, 14, 15 and 16 | 537 | 0 | 0 | 1,723 | 25.159 s |
| Final Module 17 focused | 16 | 0 | 0 | 146 | 1.929 s |
| Final shared-checkout full suite | 815 | 0 | 0 | 2,721 | 20.388 s |

The shared-checkout comparison includes the concurrent Bar, notification and Payment work. The final command enabled deprecation output. The historical Module 11 HTTP 404 and Module 15 permission-count mismatch did not recur in this run. The existing Module 11 public-ID route correction predates Module 17. Central route registration remains incomplete for some other source modules. Module 17 loads its own routes at application startup and uses the source modules' persisted facts independently of their HTTP exposure.

## Delivered and verified

- Five tables cover target versions, measurements, breaches, audit and source inbox. Composite tenant foreign keys, target-reference guards, measurement uniqueness, breach uniqueness, inbox identity and bounded-query indexes are described in the module guide.
- Measurements include response, waiting, processing, resolution, escalation, session activation and duration, assignment coverage, station queue and preparation, readiness, collection and estimate comparison. Configured targets use effective periods, scope precedence and historical snapshots.
- The API registers 42 routes in the main application. It serves paginated measurements, active/overdue/own/station lists, target revisions, history, classification, invalidation and grouped reports. Nine permission definitions are seeded explicitly with no automatic role assignments.
- `irp:service-time-monitor` processes bounded source and breach sets. `irp:service-time-reconcile` performs scoped, cursor-based, dry-run-capable replay. The one-minute monitor registration was verified with scheduling enabled and isolated array cache.
- Tests exercised observed business timestamps, atomic rollback, out-of-order replay, idempotent breach processing, tenant and target scope checks, historical handover attribution, station access revocation, invalidation, request cancellation, direct stock, partial preparation milestones, immutability of targets, operating hours and report accuracy.
- SQLite verified migration rollback and reapplication, foreign keys and the target snapshot guards. MySQL 8.0.46 offline initialization applied, rolled back and reapplied the generated DDL and triggers against isolated prerequisites, then inserted a valid measurement and breach. The sandbox blocked a live socket bind, so the Laravel-to-MySQL connection and live concurrency remain unverified.
- Pint ran on explicit Module 17 paths to avoid formatting other work in the shared tree. PHP lint and `git diff --check` passed. No PHPStan, Larastan or Psalm configuration or executable was available.

## Files

| Area | Files |
| --- | --- |
| Module | `app/Modules/ServiceTime/` — contracts, authorization, services, controllers, validation, API resources and breach event |
| Startup and commands | `app/Providers/ServiceTimeServiceProvider.php`, `app/Console/Commands/MonitorServiceTime.php`, `app/Console/Commands/ReconcileServiceTime.php` |
| Configuration and API | `config/service_time.php`, `routes/modules/service-time.php` |
| Database | `database/migrations/2026_12_11_120000_create_service_time_tables.php`, `database/seeders/ServiceTimePermissionSeeder.php` |
| Tests | `tests/Feature/ServiceTime/ServiceTimeTest.php` |
| Documentation | `docs/modules/module-17-service-time-management.md`, `docs/api/module-17-api.md`, `docs/integration/module-17-integrations.md`, and this report |
| Shared file modified | `bootstrap/providers.php` registers Module 17 alongside the existing providers |

## Integration boundaries and limitations

- Canonical Module 01 and Module 13 source code remain outside the working tree. Tests exercise the scope boundary with an isolated authorization collaborator and fixture schema. Canonical role grants and authenticated staging operation remain unverified.
- Durable measurement and breach records are present. The post-commit breach event has no Module 16 delivery adapter. Module 11, Kitchen and Bar keep their own alert ownership. No historical alert delivery or customer notification was added.
- There are no confirmed pause rules, separate handover latency timestamps, authoritative payment settlement timestamps, or an approved customer timing endpoint. Full Order readiness, verified delivery and mixed preparation batches require the real order integration. Partial preparation and collection are reported as first and full milestones, without unit-level FIFO duration allocations.
- Assigned coverage and historical waiter attribution are available. A measurement can span multiple employee coverage intervals. The API does not assign a share of the elapsed duration to each employee. Kitchen and Bar are reported at station level when individual attribution is not established.
- A future-deadline filter supports an operator-selected time horizon. There is no confirmed Module 17 warning or urgent escalation threshold. The source escalation policies remain authoritative.
- Correction supports invalidation with a reason, with original facts retained. It does not support replacing source timestamps or pausing measurements. Export and precomputed aggregates are outside the supplied endpoints. Reports are bounded and calculated from stored measurements.

## Deployment and frontend

The migration, seeder and scheduler setup are in the [integration guide](../integration/module-17-integrations.md). Enable the scheduler after migrating a staging database that includes canonical tenant dependencies. Verify role grants, source projection and tenant boundaries there before production rollout.

Dashboard clients can use grouped results for trends and comparisons, and active/overdue cursor lists for live work. Refresh elapsed values as needed and distinguish projected estimates from actual milestones. Customers have no access to these staff endpoints. The response shapes and null semantics are in the [API guide](../api/module-17-api.md).

The branch and other work remain intact, with Module 17 files uncommitted. No push, deployment, dependency installation or development database migration was performed. The next integration step is to consolidate Module 01 and Module 13 and validate real grants and source events in staging. Existing Module 11 documentation identifies Module 18 as Billing, with settlement and financial resolution shared with Module 19 Payments. Detailed Module 18 requirements should be confirmed separately.
