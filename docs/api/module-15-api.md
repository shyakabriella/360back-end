# Module 15 Bar Display System API

Base path is `/api/v1/hotels/{hotel}/outlets/{outlet}/bar`. The 36 method/path combinations below were registered in an isolated test. Global production API registration requires tenant authorization and Order Management integration. All path identifiers are public ULIDs. Every request uses an active staff Sanctum bearer token with the normal account-security checks.

Paths beginning with `/P` below are relative to `/profiles/{profile}`. Paths beginning with `/T` are relative to `/profiles/{profile}/tickets/{ticket}`.

| Method | Path | Payload or filters |
| --- | --- | --- |
| GET | `/profiles` | `per_page` |
| POST | `/profiles` | `station` ULID and optional configuration |
| GET | `/P` | Profile details |
| PATCH | `/P` | Capacity, default duration, estimate requirement or automatic priority |
| POST | `/P/activate`, `/P/deactivate` | Empty |
| POST | `/P/operations` | `status` of open, busy, paused or closed |
| GET | `/P/staff` | `per_page` |
| POST | `/P/staff` | `employee` ULID, `role`, optional `reason` |
| POST | `/P/staff/{assignment}/release` | `reason` |
| POST | `/P/staff/{assignment}/handover` | `replacement` assignment ULID and `reason` |
| GET | `/P/tickets` | Optional `status` and `per_page` |
| GET | `/P/queues/incoming`, `/P/queues/mine`, `/P/queues/unassigned`, `/P/queues/delayed`, `/P/queues/awaiting-collection` | Optional `status` and `per_page` |
| GET | `/T`, `/T/history` | History supports `per_page` |
| POST | `/T/accept` | `minutes` when required by station |
| POST | `/T/start` | Start all unstarted fresh and recipe items |
| POST | `/T/estimate` | Revised `minutes` from original acceptance and `reason` |
| POST | `/T/priority` | `priority` of normal, high or urgent and `reason` |
| POST | `/T/assign`, `/T/transfer` | Target `assignment` ULID and `reason` |
| POST | `/T/balance` | `reason` |
| POST | `/T/reject` | `reason` |
| POST | `/T/cancel` | `operation_id` ULID, `reason`, optional `items` |
| GET | `/T/items/{item}/collection` | Item availability for the responsible waiter |
| POST | `/T/items/{item}/start` | Start one fresh or recipe item |
| POST | `/T/items/{item}/fulfill-stock` | Cumulative prepared `quantity` for a direct-stock item |
| POST | `/T/items/{item}/ready` | Cumulative prepared `quantity` |
| POST | `/T/items/{item}/collect` | Cumulative collected `quantity` |
| POST | `/T/items/{item}/waste` | Incident `quantity`, `operation_id` ULID and `reason` |
| GET | `/P/workload` | Live summary, staffing and capacity |
| GET | `/P/performance` | `from` and `to` hotel-local dates in YYYY-MM-DD format |

Collection authorization belongs to the current waiter for the authoritative order/session. The collection endpoint returns only the authorized beverage item. Ticket detail includes permission-filtered available actions. Writes revalidate capacity, order state and item quantities in their own transactions. Tickets and histories expose scoped operational fields and omit internal IDs, menu prices and credentials. Outlet and station managers use the gate listed in the existing Bar permissions file for the corresponding operation. Cancellation adds `bar.tickets.cancel`, and waste adds `bar.waste.record` in `config/bar_additional_permissions.php`. The existing 24 entries remain in `config/bar_permissions.php`. No role grants are created by either file.

List responses have standard Laravel resource pagination and accept a page size from 1 to 100. Scoped unknown resources return HTTP 404, unauthenticated requests return HTTP 401, and insufficient privileges return HTTP 403. Invalid quantities, estimates or transitions return HTTP 422. Conflicting operation IDs and incompatible ticket assignments return HTTP 409. An unavailable Order or Employee directory boundary returns HTTP 503 for the routes that require it.

### Collection example

For `POST /T/items/{item}/collect`, send the total collected so far. If two have already been collected and one more is available, send the following body.

```json
{"quantity": 3}
```

The response describes physical collection. A retry at the same cumulative target has no effect.

```json
{
  "data": {
    "public_id": "01ARZ3NDEKTSV4RRFFQ69G5FAV",
    "product": "Bottled water",
    "variant": null,
    "modifiers": [],
    "instructions": null,
    "fulfillment_method": "direct_stock",
    "ordered_quantity": 3,
    "ready_quantity": 3,
    "available_collection_quantity": 0,
    "collected_quantity": 3,
    "cancelled_quantity": 0,
    "disposed_quantity": 0,
    "remaining_preparation_quantity": 0,
    "status": "collected"
  }
}
```

### Approved partial cancellation example

Send the cumulative cancelled quantity for each affected beverage. The active Order resolution adapter must authorize the amendment. Omitting `items` requests full cancellation. Use the same operation ID and payload on retry.

```json
{
  "operation_id": "01ARZ3NDEKTSV4RRFFQ69G5FAW",
  "reason": "Approved beverage amendment",
  "items": [{"item": "01ARZ3NDEKTSV4RRFFQ69G5FAV", "quantity": 1}]
}
```
