# Module 17 API

Hotel measurement and report routes use `/api/v1/hotels/{hotel}/service-time`. Outlet routes use `/api/v1/hotels/{hotel}/outlets/{outlet}/service-time`. Hotel, outlet, station and measurement route identifiers are ULIDs. These routes use full-access Sanctum bearer credentials, active accounts and explicit scoped permissions. Hotel APIs require active hotel and organization membership. Outlet APIs also require active outlet membership. Grants are explicit and ordinary staff need only the appropriate own/assigned capability. The default authorization adapter denies access until canonical Module 01 is available.

| Method and suffix | Function | Permission |
| --- | --- | --- |
| GET `/measurements`, `/measurements/active`, `/measurements/overdue` | Paginated scope-wide timing data | `service-time.view` |
| GET `/measurements/own`, `/measurements/own-active`, `/measurements/own-overdue` | Outlet only. Own measurements; running work rechecks current assignment | `service-time.view-own` |
| GET `/measurements/stations/{station}` | Outlet only. Active timers in assigned Kitchen or Bar station | `service-time.view-assigned` |
| GET `/measurements/{measurement}`, `/measurements/{measurement}/history` | Scoped measurement, audit events and persisted breach timing | `service-time.view` |
| POST `/measurements/{measurement}/classify` | Classify a delayed measurement with a required reason | `service-time.classify` |
| POST `/measurements/{measurement}/invalidate` | Preserve the record and exclude it from successful performance, with a required reason | `service-time.correct` |
| GET `/dashboard`, `/reports/summary` | Dashboard totals and distributions grouped by source, type and category | `service-time.report` |
| GET `/reports/day`, `/reports/outlet`, `/reports/department`, `/reports/station`, `/reports/delay` | Summary with the specified dimension | `service-time.report` |
| GET `/reports/kitchen`, `/reports/bar` | Station summaries limited to the source | `service-time.report` |
| GET `/reports/employee` | Employee performance with the same metric definitions | `service-time.report` and `service-time.employee-report` |
| GET `/targets` | Hotel-only target version history. System history at `/api/v1/service-time/targets` | `service-time.target-history` |
| POST `/targets` | Append a configured, changed, activated or deactivated target version at hotel or system scope | `service-time.manage-targets` |

List and report filters include `source`, `category`, `measurement_type`, `status`, `breached=0|1`, `department`, `station`, `target_version` and privileged `employee` (internal user ID). Lists accept `per_page` from 1 to 100 and an opaque `cursor`. `period` accepts `today`, `yesterday`, `this_week`, `this_month` or `custom`, with inclusive local `from` and `to` dates for custom ranges. `operating_date` accepts one outlet service day and cannot be combined with calendar filters. `due_within_seconds` narrows running work to the chosen future deadline horizon and does not activate an alert policy. Active and overdue lists default to all dates. Other measurement collections and reports default to today. Include an explicit date range for historical views.

Example target revision body:

```json
{
  "measurement_type": "request_resolution",
  "category": "call_waiter",
  "duration_seconds": 300,
  "active": true
}
```

Omit `effective_at` for immediate effect or supply a future timestamp with an explicit offset. Provide an optional outlet, department or station public identifier for narrower scope. To deactivate a scope/category append a revision for the same scope, type and category with `active: false`. These example values illustrate the payload.

Example correction request body:

```json
{"reason":"The source clock was misconfigured during the shift."}
```

Representative measurement response fields:

```json
{
  "data": {
    "id": "01M9J4BFEBZP4T4B2W0T0EV6GC",
    "source": "service_request",
    "type": "request_response",
    "category": "call_waiter",
    "status": "completed",
    "target_policy": "source_deadline",
    "target_version": null,
    "target_seconds": 60,
    "gross_seconds": 75,
    "net_seconds": 75,
    "paused_seconds": 0,
    "delay_seconds": 15
  }
}
```

Report rows return the dimensions, `total`, `completed`, `active`, `overdue`, `on_time`, `late`, `cancelled`, `rejected`, `unconfigured`, `incomplete`, `sample_size`, `target_sample_size`, `average_seconds`, `median_seconds`, `p90_seconds`, `max_delay_seconds` and `compliance_percent`. The envelope includes the timezone and inclusive/exclusive UTC boundaries. Use separate rows for separate service measurements. Missing estimates and targets are null; some timing types are unavailable due to source coverage.

API errors follow existing JSON conventions. Invalid credentials return 401. Scope/permission denial returns 403 or 404. Invalid filters or payloads return 422. An invalid operation on an existing measurement returns 409. Throttling returns 429. There is no customer timing endpoint, manual measurement creation, or arbitrary timestamp update.
