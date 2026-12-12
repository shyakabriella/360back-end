# Module 17 — Service Time Management

Module 17 projects business timestamps into tenant-scoped measurements, retains target versions and breaches, and supplies management and staff timing data. Source modules own operational state transitions. Module 16 owns notifications.

## Source measurements

| Source | Measurements |
| --- | --- |
| Service request | Request to acknowledgment, service start, completion, escalation and first assignment. Acknowledgment to start. Start to completion. Cancellation and rejection close unfinished intervals when timestamped. `request_payment` supports business request acknowledgment. |
| Customer session | Request to activation, active duration, session request to first waiter coverage, and payment request to session closure. Session closure provides a service milestone only. |
| Waiter assignment | Start to end of request and session coverage for each Module 12 assignment, preserving successive assignments across handover. Initial waiting and operational elapsed intervals remain visible separately. |
| Kitchen | Receipt to acceptance and readiness, acceptance to preparation and full readiness, preparation to first evidenced readiness and full readiness, readiness to first subsequent collection and full collection, and individual item preparation, readiness and collection. |
| Bar | The same supported ticket and item milestones. Item category follows `direct_stock`, `fresh_preparation` or `recipe_based` when present. Direct stock has readiness and collection measurements. Acceptance-to-readiness captures the estimate as a separate value. |
| Order and payment settlement | Unavailable in this checkout. See the integration matrix. |

First partial readiness and collection use recorded quantity-history milestones. Full item and ticket readiness and collection use their dedicated timestamps. Preparation across multiple items can run concurrently. Aggregate reports group measurement types and do not sum parallel duration into customer elapsed time. Kitchen and Bar measurements have station attribution. Waiter request attribution uses the assignment valid at the completion milestone, or current responsibility for running work. If the source lacks a matching assignment, attribution is absent. To assess individual processing, review the separate assignment coverage and service metrics together. A result attributed at a milestone does not apportion the entire interval among everyone who covered it.

## Database and lifecycle

| Table | Purpose and integrity |
| --- | --- |
| `service_time_targets` | Public ULID, scope, category, duration, effective instant, activation flag and actor. Each row is a version. Indexed by hotel, measurement type and effective instant. |
| `service_time_measurements` | Public ULID; unique source, subject ULID and measurement type; source trigger history ID; target revision and snapshot; UTC milestones; integer duration, delay and estimate; state and quality. Tenant/date, employee/date and active deadline indexes support reads and scanning. |
| `service_time_breaches` | One per measurement. The measurement has one immutable target snapshot. Stores deadline, detection, resolution and elapsed delay at detection or resolution. |
| `service_time_histories` | Audit trail ordered by measurement and ID, with actor for staff actions. Source projections record timing and attribution evidence. Classification and invalidation retain reason and previous values. |
| `service_time_source_events` | Unique source and source-history ID, availability and processing timestamps, retry count and due-work index. |

Composite foreign keys enforce outlet, department and station tenant context. Triggers enforce target scope and target snapshot references on SQLite and MySQL-family engines. Employee and audit actor identifiers reference users. Source rows retain their own history; the projection records the trigger history ID and source subject ULID.

Measurements start running with documented start evidence and become completed, cancelled or rejected when supported by an authoritative timestamp. Missing start or terminal evidence, reversed timestamps and future timestamps produce invalid data. A newer compatible projection may repair a source-quality row; a manually invalidated record stays invalidated. An authorized invalidation preserves the original facts and audit history. It can resolve a live breach. Staff cannot create timers or rewrite authoritative timestamps.

Elapsed seconds use UTC Unix-second differences. Equal start and end produce zero. The deadline is start plus snapshotted target seconds; an exact deadline finish is on time. Delay is the positive difference beyond the deadline. A running timer can have a persisted breach before completion. The monitor stores when it detected the breach independently from the deadline, and the resolution uses source completion or termination time. For live display, the API calculates elapsed, remaining and overdue time at request time.

No approved pause policy was found. Recorded pause seconds are zero and net equals gross. Regular operational waits remain part of elapsed time.

## Target policy

Module 11's persisted `response_due_at` is authoritative for request response. It comes from the owning service and Module 05 settings. Kitchen and Bar estimates remain comparison data. Neither estimates nor Module 16 escalation or retry intervals establish service-level targets. Other eligible types remain unconfigured until a manager saves an approved duration.

Precedence is station, department, outlet, hotel, then system. Within each scope, exact category precedes wildcard. Latest effective revision at the start wins within that scope/category. Ties use revision insertion order. An inactive revision disables that scope/category and resolution falls through. Targets have a bounded duration of 1–604,800 seconds. Prospective changes append revisions. Measurements freeze the selected revision, seconds and deadline when first projected. Backfill resolves against the policy effective at the source start. System targets require an explicit platform permission.

## Reporting

Reports group by source, type and category, with optional date, outlet, department, station, employee or delay dimension. All durations use completed rows with measured seconds. Median averages the two central values for even samples. The 90th percentile is nearest rank at position `ceil(0.9 × n)`. Compliance is 100 × on-time completed targeted measurements divided by completed targeted measurements. It is null when the denominator is zero. Sample counts, unconfigured and incomplete rows, active/overdue, cancelled and rejected totals and maximum delay are returned independently.

Filter by the local calendar date of the start. Missing starts use the documented terminal timestamp for inclusion in date windows. Reports use Module 05 hotel timezone or the registry default until the repository is integrated. An outlet's explicitly selected operating date uses its configured opening and closing hours, including after-midnight closing. Operating schedule revisions are unavailable, so historical operating-date queries use the current schedule. A synchronous report is limited to 31 days and 20,000 records. Date windows are half-open. Drill-down lists use cursor pagination.

See the [API](../api/module-17-api.md), [integration and runtime guide](../integration/module-17-integrations.md) and [completion report](module-17-completion-report.md).
