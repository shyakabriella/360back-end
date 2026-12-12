# Module 01 frontend API contract

Use the Laravel API base configured as `IRP_API_URL` in Next.js. Its local value ends in `/api/v1` on port 8000. Paths below are relative to that base. The Next.js server sends `Accept: application/json` and `Authorization: Bearer <session token>`. Send `Content-Type: application/json` for JSON bodies. The server should obtain the bearer token from the existing HttpOnly session cookie. Browser requests use same-origin Next.js routes. Keep the Laravel token out of browser response bodies and client state.

Module 01 requires an active account, no pending mandatory password change, and a Sanctum token with `*` or `module01`. The permission checks below apply in addition to token checks. An organization grant requires active organization membership. A hotel grant also requires active membership at that hotel. Tenant grants are unavailable while the parent organization is suspended. Laravel rechecks scope on each operation.

## Endpoints and permission checks

| Method | Path | Required authority | Success |
| --- | --- | --- | --- |
| GET | `/organizations` | `organizations.view` in platform or applicable organization scope, applied as a list filter | 200 |
| POST | `/organizations` | Platform `organizations.create` | 201 |
| GET | `/organizations/{organization}` | `organizations.view` for the organization | 200 |
| PATCH | `/organizations/{organization}` | `organizations.update` for the organization | 200 |
| PATCH | `/organizations/{organization}/activate` | `organizations.activate` | 200 |
| PATCH | `/organizations/{organization}/suspend` | `organizations.suspend` | 200 |
| GET | `/hotels` | `hotels.view` in applicable scope, applied as a list filter | 200 |
| POST | `/hotels` | `hotels.create` and visibility in the parent organization | 201 |
| GET | `/hotels/{hotel}` | `hotels.view` for the hotel | 200 |
| PATCH | `/hotels/{hotel}` | `hotels.update` for the hotel | 200 |
| PATCH | `/hotels/{hotel}/activate` | `hotels.activate` for the hotel | 200 |
| PATCH | `/hotels/{hotel}/suspend` | `hotels.suspend` for the hotel | 200 |
| DELETE | `/hotels/{hotel}` | `hotels.delete` for the hotel | 204 |
| PATCH | `/hotels/{hotel}/restore` | `hotels.restore` for the archived hotel | 200 |
| GET | `/hotels/{hotel}/settings` | `hotels.settings.view` | 200 |
| PATCH | `/hotels/{hotel}/settings` | `hotels.settings.update` plus applicable category permissions | 200 |
| GET | `/organizations/{organization}/members` | `organizations.members.view` | 200 |
| POST | `/organizations/{organization}/members` | Platform `organizations.members.assign` and tenant authorization, plus `roles.assign` when assigning roles | 201 |
| PATCH | `/organizations/{organization}/members/{member}` | `organizations.members.assign`, plus `roles.assign` when changing grants | 200 |
| DELETE | `/organizations/{organization}/members/{member}` | `organizations.members.remove` and authority over affected grants | 204 |
| GET | `/hotels/{hotel}/members` | `hotels.members.view` | 200 |
| POST | `/hotels/{hotel}/members` | `hotels.members.assign`, `roles.assign`, and active parent membership for the target | 201 |
| PATCH | `/hotels/{hotel}/members/{member}` | `hotels.members.assign` and `roles.assign` | 200 |
| DELETE | `/hotels/{hotel}/members/{member}` | `hotels.members.remove` and authority over affected grants | 204 |
| GET | `/roles`, `/roles/{role}` | `roles.view` for the catalog scope | 200 |
| GET | `/permissions` | `permissions.view` for the catalog scope | 200 |
| POST | `/hotels/{hotel}/roles` | `roles.create`, plus `permissions.assign` if supplying permission slugs | 201 |
| PATCH | `/hotels/{hotel}/roles/{role}` | `roles.update`, plus `permissions.assign` if replacing permission slugs | 200 |
| GET | `/auth/hotels` | A valid Module 01 token; results limited to active, discoverable hotels | 200 |
| POST | `/auth/hotels/{hotel}/select` | A valid Module 01 token and active, discoverable hotel | 200 |

Catalog requests default to platform authority. Use one of `?hotel={ulid}` or `?organization={ulid}` for a scoped catalog. Catalogs contain available entries in the requested scope. The hotel selection response contains the user's actual effective grants for the selected hotel.

## IDs, filters, and pagination

In module responses, `id` is a public ULID for organizations, hotels, memberships and roles. A hotel's `organization` is the parent's public ULID. A membership's `roles` is a list of role ULIDs. Permission identifiers are strings such as `hotels.settings.view`. The numeric account `id` in auth responses remains part of the existing account contract. Never use it for tenant URLs or membership requests.

Lists accept `page` (1–1,000,000), `per_page` (1–100, default 20) and an optional nonempty `search` (up to 100 characters). Search matches organization, hotel, role or member names, and permission slugs for the permissions catalog. Matching follows the database collation. Organizations accept `type` and `status`. Hotels accept `organization`, `business_type` and `status`. Membership lists accept `status`, and role lists accept `scope` and `status`. Use `active` or `suspended` for organizations and hotels, and `active` or `inactive` for memberships and roles. The hotel selector uses its own fixed 20-row page size.

Example list envelope for an authorized user before any hotels exist:

```json
{
  "data": [],
  "links": {"first": "/api/v1/hotels?page=1", "last": "/api/v1/hotels?page=1", "prev": null, "next": null},
  "meta": {
    "current_page": 1, "from": null, "last_page": 1,
    "links": [{"url": "/api/v1/hotels?page=1", "label": "1", "page": 1, "active": true}],
    "path": "/api/v1/hotels", "per_page": 20, "to": null, "total": 0
  }
}
```

Laravel normally returns absolute pagination links. `meta.links` can include previous and next entries. On writes that return an entity, render the contents of `data`. A 204 response has no JSON body.

## Organization and hotel forms

For both profiles, `name` is required on creation and accepts up to 255 characters. Optional nullable contact fields are `email` (email, 255), `phone` (40), `website` (HTTP or HTTPS, 2,048) and `country` (two letters, normalized to uppercase). PATCH requests may omit unchanged fields. Use `null` to clear a nullable field. Lifecycle status and identifiers are server-managed.

Organization creation requires `type` of `independent` or `group`. It accepts nullable `legal_name` and `registration_number` (255 each). Country is the existing organization location field. Full address fields belong to hotel profiles. The organization record owns its properties. Grant `hotel_owner` through organization membership.

```json
{"name":"Example Hospitality","type":"group","legal_name":"Example Hospitality Ltd","country":"RW","email":"office@example.test"}
```

Hotel creation requires `organization` (public ULID), `code` (1–32 characters, begins with an alphanumeric character and then allows alphanumerics, hyphens and underscores, normalized to uppercase), and `business_type` (`hotel`, `restaurant`, `bar` or `resort`). A hotel's code is unique in its organization, including archived properties. Optional fields include `logo_url` (HTTPS, 2,048), `province`, `district`, `sector` (255 each), `address` (500) and `description` (10,000). Omit `organization` from PATCH. Hotel registration creates one settings row in the same transaction.

```json
{"organization":"01J00000000000000000000001","name":"Example Kigali","code":"KGL","business_type":"hotel","country":"RW","address":"12 Example Road"}
```

```json
{
  "data": {
    "id":"01J00000000000000000000002","name":"Example Kigali","code":"KGL","business_type":"hotel",
    "email":null,"phone":null,"website":null,"logo_url":null,"country":"RW","province":null,
    "district":null,"sector":null,"address":"12 Example Road","description":null,"status":"active",
    "created_at":"2026-12-10T12:00:00.000000Z","updated_at":"2026-12-10T12:00:00.000000Z",
    "deleted_at":null,"organization":"01J00000000000000000000001"
  }
}
```

Independent organizations may own one property, including an archived property. Send no body to the activate, suspend or restore actions. Use the status returned by Laravel. Archiving preserves memberships and settings. A restore retains the old lifecycle status. Reactivation and restoration require an active parent organization. Suspended hotels block ordinary management, including settings and membership updates.

## Membership and access catalogs

Organization enrollment requires an existing active account's exact email and a `roles` array of zero to 20 unique organization role ULIDs. Hotel enrollment requires an active parent organization membership's ULID in `organization_member` and one to 20 unique hotel role ULIDs. Both update endpoints accept only the required role list for role replacement. DELETE deactivates membership and revokes affected grants. Re-enroll through POST or assign roles again through PATCH as appropriate. Re-enrolling an active member returns 409. A caller cannot manage their own membership or delegate roles beyond their authority. Organization removal also deactivates the user's hotel memberships and ends affected operational assignments.

```json
{"email":"manager@example.test","roles":[]}
```

```json
{"organization_member":"01J00000000000000000000003","roles":["01J00000000000000000000004"]}
```

```json
{"data":{"id":"01J00000000000000000000005","status":"active","created_at":"2026-12-10T12:00:00.000000Z","updated_at":"2026-12-10T12:00:00.000000Z","name":"Example Manager","roles":["01J00000000000000000000004"]}}
```

A custom role requires `name` (255), `slug` (100, starts with a lowercase letter and permits lowercase letters, digits and underscores), and `description` (2,000). Optional `status` is `active` or `inactive`. Optional `permissions` is a list of up to 20 distinct slugs (100 each). PATCH omits the immutable slug and replaces grants only when `permissions` is supplied. Laravel checks the caller's grants and the canonical custom-role allowlist. The role response contains `id`, `name`, `slug`, `description`, `scope`, `status` and `permissions`. A permission response contains `slug` and `description`.

```json
{"name":"Profile reader","slug":"profile_reader","description":"Reads this hotel profile.","permissions":["hotels.view"]}
```

## Hotel settings

The base settings endpoint and Module 05 share a single `hotel_settings` row. Defaults are RWF, Africa/Kigali, `en`, and zero tax and service charge. PATCH accepts `currency` (three uppercase letters), `timezone` (IANA identifier), `language` (two to three lowercase letters with optional uppercase region), and `tax_rate` and `service_charge_rate` (0–100 with up to two decimal places). Within `operations`, `accepts_orders` and `prices_include_tax` are booleans, and `check_in_time` and `check_out_time` are 24-hour `HH:mm`. Supplied operation keys merge with stored values. General fields require `settings.general.update`. Rates and `prices_include_tax` require `settings.billing.update`.

```json
{"tax_rate":18,"operations":{"accepts_orders":true}}
```

```json
{"data":{"currency":"RWF","timezone":"Africa/Kigali","language":"en","tax_rate":"18.00","service_charge_rate":"0.00","operations":{"accepts_orders":true},"updated_at":"2026-12-10T12:00:00.000000Z"}}
```

## Session capabilities and frontend integration

Both login and session verification now expose `capabilities.module01`. Laravel login returns it at `data.user.capabilities.module01`; Laravel `GET /auth/me` returns it at `data.capabilities.module01`. Update the existing Next.js `AuthUser` type and `readUser` decoder to preserve this payload. The current decoder drops fields outside its explicit return shape. A platform administrator on an empty database receives:

```json
{
  "capabilities": {
    "module01": {
      "view_organizations": true, "create_organizations": true,
      "view_hotels": true, "create_hotels": true,
      "view_platform_roles": true, "view_platform_permissions": true
    }
  }
}
```

Flags reflect platform grants or current tenant visibility and authority. A password-change-only token receives false for every flag. Recheck via `/auth/me` on session verification. These flags govern navigation and broad create affordances. A specific mutation still depends on its own scope, resource state and documented permissions.

- **Sidebar and route guard** — use `view_hotels || create_hotels` for Hotels and `view_organizations || create_organizations` for Organizations. Show unscoped Roles and Permissions using the corresponding platform flags. Add Organizations to the sidebar and protected route matcher. Replace the Hotels row-count probe in both the route guard and workspace construction. Show an empty state with a create action when permitted.
- **Organizations page** — list and filter using `GET /organizations`. Open details by ULID. Use the Create Organization form when `create_organizations` is true. Use profile PATCH or the explicit lifecycle endpoints for updates.
- **Hotels page and details** — list by `GET /hotels`, optionally filtered by the selected organization. Use `GET /hotels/{hotel}` for the detail page. Link `organization` to the parent when authorized.
- **Add and edit hotel** — load organization options from `GET /organizations?status=active`. If none exist, offer organization creation to authorized users. Use POST with the selected organization ULID and PATCH without it for edits. Render keyed Laravel validation errors inline.
- **Lifecycle** — call the explicit action, refresh the hotel details and selector, and surface rule failures. Use the previously known hotel ULID for restore because archived rows are omitted from standard lists. Never transfer a property by editing its profile.
- **Membership** — use parent membership records for hotel enrollment and the matching role catalog for choices. Render `403` and `404` without exposing tenant records. Re-fetch after role changes or revocation.
- **Hotel selector** — load `GET /auth/hotels` and read the top-level `selected_hotel` (ULID or null). Select through POST with no body. A successful selection returns `data.hotel`, `data.roles` (records with `id`, `slug`, `name`, `scope`), sorted `data.permissions`, and `data.membership` (organization and hotel membership ULIDs or null). Clear a stale UI selection when discovery returns null. This context is tied to the bearer token and never substitutes for scope checks.
- **Settings** — retrieve base settings via the hotel ULID. Use Module 05 category endpoints for extended category settings. Render tax and service charge as decimal values and preserve the difference between omitted and supplied operation keys.

Selection response excerpt:

```json
{"data":{"hotel":{"id":"01J00000000000000000000002","name":"Example Kigali","status":"active"},"roles":[{"id":"01J00000000000000000000004","slug":"general_manager","name":"General Manager","scope":"hotel"}],"permissions":["hotels.settings.view","hotels.view"],"membership":{"organization":"01J00000000000000000000003","hotel":"01J00000000000000000000005"}}}
```

## Error handling

| Status | Example | Client action |
| --- | --- | --- |
| 401 | `{"message":"Unauthenticated."}` | Return to sign-in when session verification confirms expiration or revocation. |
| 403 | `{"message":"The property is suspended."}` | Keep the session and explain the unavailable action. |
| 404 | `{"message":"Not Found"}` | Show an unavailable resource. The record can be absent or outside the caller's scope. |
| 409 | `{"message":"The user is already an active member."}` | Refresh membership and offer editing if authorized. |
| 422 | `{"message":"The code field is required.","errors":{"code":["The code field is required."]}}` | Keep the form data and display field errors. |
| 429 | `{"message":"Too Many Attempts."}` | Back off before retrying. |

Exact messages may vary. Use the status and `errors` keys for control flow. Laravel's authentication middleware can also return a `success: false` envelope.
