# Module 11 Service Requests API

HTTP path IDs are public ULIDs. The application defines four customer routes and six staff routes. Global registration is pending integration verification.

## Customer routes

Base path `/api/v1/customer/service-requests`. Send the customer participant credential in `Authorization: Bearer <customer-token>`. Valid credentials are scoped to the current visit and participant. Employee tokens use a separate authentication flow.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | / | Paginate the caller’s own requests |
| POST | / | Create or replay a request |
| GET | /{serviceRequest} | View the caller’s request |
| POST | /{serviceRequest}/withdraw | Cancel the caller’s pending request |

    {
      "request_type": "call_waiter",
      "idempotency_key": "1b8c54df-3416-48ca-8cd2-73a7450b5fea",
      "customer_note": "Could we have a high chair?"
    }

A new request returns 201. The same normalized payload and key return the original with HTTP 200 and `created: false`. A conflicting key, duplicate active type, or unavailable feature returns 422. Missing, expired, or revoked credentials return 401. Requests outside the caller’s scope return 404. The default write limit is ten attempts per minute per authenticated participant, with a separate IP limit on the route group.

    {
      "success": true,
      "created": true,
      "data": {
        "public_id": "01ARZ3NDEKTSV4RRFFQ69G5FAV",
        "request_type": "call_waiter",
        "status": "pending",
        "customer_note": "Could we have a high chair?",
        "response_time_seconds": null,
        "can_withdraw": true
      }
    }

The example omits timestamp fields. Customer responses omit staff notes, employee identifiers, credentials, and internal ownership fields. Withdrawal accepts an optional reason. The server supplies a default reason when omitted.

## Staff routes

Base path `/api/v1/hotels/{hotel}/outlets/{outlet}/service-requests`. Send an active employee’s Sanctum bearer token. Operation permissions apply within the selected hotel and outlet. Ordinary staff also need a current assignment. The `service-requests.view-all` permission allows authorized outlet supervisors to bypass the assignment restriction.

| Method | Path | Permission |
| --- | --- | --- |
| GET | / | service-requests.view |
| GET | /{serviceRequest} | service-requests.view |
| PATCH | /{serviceRequest}/status | service-requests.acknowledge, .start, .complete, .cancel, or .reject |
| PATCH | /{serviceRequest}/priority | service-requests.priority.update |
| POST | /{serviceRequest}/escalate | service-requests.escalate |
| GET | /{serviceRequest}/history | service-requests.history.view |

The list accepts `request_type`, `status`, `priority`, `table` (ULID), and `per_page` (1–100). A status update body can be `{"status":"acknowledged"}`. Cancellation and rejection also require a reason. Priority updates accept normal, high, or urgent plus a reason. Manual escalation accepts `{"reason":"Supervisor follow-up"}` and returns the updated request.

Missing or invalid bearer credentials return 401. Denied permissions or assignments return 403. An out-of-scope record returns 404. A disallowed transition or unverified business resolution returns 422. The module retains twelve permission definitions. The creation and reporting permissions have no staff endpoints in this release.
