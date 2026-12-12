# Module 01 Hotel Management

An organization is the business owner. Independent organizations are limited to one property, including an archived property. A group can register multiple properties. To add a second property to an independent organization, change its type to `group` first. Properties can represent hotels, restaurants, bars or resorts. Hotel branding is an HTTPS logo URL. The module stores the URL without fetching it or accepting uploads.

| Table | Relationships and constraints |
| --- | --- |
| `organizations` | Internal integer primary key, unique public ULID, business registration and contact data, lifecycle status. |
| `hotels` | One organization per property, unique public ULID, unique code per organization, lifecycle and soft-delete timestamps. |
| `hotel_settings` | One settings record per property, created with the hotel in one transaction. |
| `organization_memberships` | One record per organization/user, public ULID, active/inactive status. |
| `hotel_memberships` | One record per hotel/user, public ULID, active/inactive status. Composite foreign keys require the property and organization membership to belong to the same organization. |
| `module_one_audits` | Transactional records for tenant mutations, successful platform reads and administrator provisioning, with actor, action, public resource identifier, timestamp and selected details. |

Hotel settings default to RWF, Africa/Kigali, English (`en`) and zero tax and service charge. Rates are percentages with up to two decimal places. A settings update merges supplied keys into operational settings. This release stores flags and check-in/check-out times for downstream modules.

An owner can view a suspended property's profile and request recovery if the parent organization is active. Suspended properties block ordinary operations. Suspending the organization blocks all its tenant grants until platform reactivation. Hotel deletion archives the profile and keeps its configuration and memberships. Restoration preserves the previous property status. Organization membership removal revokes the user's grants throughout that organization and inactivates its hotel memberships. Re-enrollment requires explicit grants.

The tenant migration must follow the existing user migration. A second migration completes the four existing RBAC tables after the tenant tables exist. It refuses a populated RBAC scaffold because the original schema carries no information to backfill safely. Verify the destination's migration history and that any legacy scaffold rows have been handled before production rollout. Rolling back these migrations drops Module 01 data and is suitable only for disposable databases.

## Integration

The authentication API exposes Module 01 navigation capabilities independently of collection row counts. An authorized administrator can enter an empty workspace and create the first organization and hotel. Module 05 uses the same hotel settings record.

[Frontend API contract](../api/module-01-api.md) · [Completion and verification](../integration/module-01-completion-report.md)
