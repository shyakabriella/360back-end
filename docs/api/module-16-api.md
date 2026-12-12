# Module 16 API

Use JSON requests and bearer credentials. Employee routes use Sanctum tokens with full account access. Customer routes use the current participant credential from Module 09. All notification IDs and employee hotel/outlet route parameters are public ULIDs.

Employee prefix `/api/v1/hotels/{hotel}/outlets/{outlet}/notifications`

Customer prefix `/api/v1/customer/notifications`

| Method | Relative path | Employee | Customer |
| --- | --- | --- | --- |
| GET | `/` | Own inbox | Own inbox |
| GET | `/{publicId}` | Own detail | Own detail |
| GET | `/{publicId}/history` | Own audit events | Own audit events |
| GET | `/counts` | Unread and pending acknowledgement | Unread and pending acknowledgement |
| POST | `/{publicId}/read` | Yes | Yes |
| POST | `/{publicId}/unread` | Yes | |
| POST | `/{publicId}/acknowledge` | Actionable alerts | Actionable alerts |
| POST | `/bulk-read` | Up to 100 distinct own ULIDs | |
| GET, PATCH | `/preferences` | Current outlet preferences | |
| GET | `/channel` | Current private channel | Current private channel |
| POST | `/channel/auth` | Authenticate channel subscription | Authenticate channel subscription |
| GET | `/reports/summary` | Scoped report grant | |
| GET | `/reports/failures` | Scoped report grant | |
| GET | `/reports/history` | Scoped report grant | |
| POST | `/reports/{publicId}/retry` | Scoped retry grant | |

Collection filters are `category`, `priority`, `read` and `acknowledged` (0 or 1), and inclusive `from` and `to` calendar dates (YYYY-MM-DD, application timezone). Example `GET /api/v1/customer/notifications?priority=urgent&read=0&per_page=10`. Pages use newest-first ordering, with an internal tie-breaker, and default to 25 results. The page size is limited to 100. The inbox collection uses Laravel's `data`, `links` and `meta` resource envelope.

Example notification detail:

```json
{
  "data": {
    "public_id": "01KBXQHAG77PYMF039BEAXAC0X",
    "subject_public_id": "01KBXQHAG83DKJE4XS3JN05WQH",
    "category": "service_request",
    "type": "request_created",
    "priority": "urgent",
    "title": "Service request",
    "message": "A customer is requesting assistance.",
    "delivery_status": "accepted",
    "alerts": {
      "sound": true,
      "voice": true,
      "voice_volume": 80,
      "language": "en",
      "message_key": "notifications.request_created",
      "repeat_seconds": 30
    },
    "actionable": true,
    "read_at": null,
    "acknowledged_at": null,
    "transport_accepted_at": "2026-12-11T08:01:01.000000Z",
    "resolved_at": null,
    "created_at": "2026-12-11T08:01:00.000000Z",
    "expires_at": "2026-12-11T08:31:00.000000Z"
  }
}
```

- Bulk read accepts `{"ids":["01KBXQHAG77PYMF039BEAXAC0X"]}`. Every ID must belong to the authenticated recipient. The transaction fails if any ID is inaccessible.
- Single and bulk mutations return `{"data":{"updated":1}}`. Repeating an already applied action returns `updated: 0`.
- Counts return `{"data":{"unread":2,"pending_acknowledgment":1}}`. Terminal and expired alerts are excluded from live counts and retained in the inbox.
- Preference patches accept `{"sound":false,"voice":true,"language":"rw"}`. Setting `language` to `null` restores the hotel language.
- Channel auth accepts `{"channel_name":"private-irp.notifications.<opaque-digest>","socket_id":"123.456"}`. Use the exact name from channel discovery. The Pusher-compatible client expects the signature object at the top level.
- Management retry returns `{"data":{"scheduled":1}}`. The worker rechecks the source, recipient, settings and expiry. A retry request does not guarantee a send.

Missing or invalid credentials return 401. Missing grants and mismatched channel names return 403. Inaccessible recipient records return 404. Acknowledging an alert that is no longer actionable returns 409. Validation errors return 422. A missing configured broadcaster returns 503 after authorization. The application rate-limits both route families. Tokens and private source notes do not appear in API or broadcast payloads.
