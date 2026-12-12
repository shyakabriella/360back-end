# Module 16 — Real-time Notifications

Module 16 turns committed operational history into recipient-specific inbox entries and optional WebSocket alerts. It owns notification delivery, read state, acknowledgement, repeat attempts and delivery audit. The originating modules own operational state and business escalation. Acknowledging a notification leaves its source request, order, preparation ticket or payment state untouched.

## Architecture and storage

The application registers `NotificationServiceProvider` in `bootstrap/providers.php`. `NotificationSources` allowlists source histories and converts them to fixed messages. `RecipientResolver` resolves current responsibility through the source modules. `NotificationStore` persists notifications, recipient state and audit records. `NotificationDelivery` claims and finalizes delivery attempts through `NotificationTransport`. The HTTP layer uses a recipient-scoped inbox and dedicated preferences, reporting and channel endpoints.

| Table | Purpose and key constraints |
| --- | --- |
| `notification_outbox` | One durable record per source and history ID. The due-work index covers processed, failed, available and identity columns. |
| `operational_notifications` | Public ULID, one notification per outbox record, scoped outlet and optional session composite foreign keys, safe title/message, type, category, priority, expiry and resolution. Indexes support outlet ordering, session resolution and scheduled checks. |
| `notification_recipients` | One row per notification and employee or customer participant. Composite foreign keys enforce participant/session/notification scope. SQLite and MySQL-family triggers enforce identity shape, employee outlet membership at creation, immutable identity and delivery state transitions. Status/due and lease indexes support workers. Actor/read indexes support inbox access. |
| `notification_delivery_attempts` | One row per recipient and attempt sequence. Records channel, outcome and timestamps. A lease timeout records an ambiguous attempt before a new sequence is issued. |
| `notification_preferences` | One row per hotel, outlet and employee. Stores optional sound, voice and language overrides. |
| `notification_histories` | Append-only application audit entries with scope, action and time. Recipient and audit actor foreign keys support internal accountability. Reports omit those identities. |

Historical records retain their timestamps after authorization changes, resolution or expiry. The existing Module 11 and 12 composite indexes on participants and sessions are prerequisites. MySQL/MariaDB and SQLite are the intended database engines. SQLite migration rollback and reapplication are tested. MySQL 8.0.46 accepted the generated DDL and integrity tests in an offline scratch database.

Categories cover service requests, waiter assignments, orders, kitchen, bar, customer sessions, payment requests, operational escalations, management and system. Management and system are reserved categories with no automatic source in this branch. Priorities are `low`, `normal`, `high` and `urgent`. Unknown source priorities normalize to `normal`. Escalation alerts use `urgent`. Exact source type mappings are in `NotificationSources::EVENTS`.

## Recipient and authorization rules

- Employees need an active account, completed password setup, active hotel employment, active outlet membership and an explicit scoped notification grant. Operational delivery additionally checks source permissions and applicable assignment eligibility.
- A request uses an active request assignment or session assignment where applicable, followed by eligible table coverage. Backup coverage follows Module 12 configuration. A handover assigns a new recipient and cancels the old recipient's outstanding alerts at reconciliation. The former recipient retains their historical entry.
- Kitchen and Bar alerts use active station staff and the owning module's eligibility contract. A ticket assignee narrows the audience. Bar delays may reach the assigned employee and eligible station managers. Ready alerts use the authoritative order's session to identify a waiter and the originating participant, controlled by the source readiness settings.
- Service escalation and session approval or payment alerts reach active outlet supervisors or managers with the corresponding scoped action. Payment also routes to the assigned waiter and session host where eligible.
- Customer tokens go through Module 09. An active session and valid participant credential are required. Service outcomes go to the originating participant. Scope checks also enforce hotel QR access and active outlet status.
- Grant `notifications.view` for the employee inbox, personal actions and preferences. `notifications.report` grants scoped reporting. `notifications.retry` grants scoped failed-delivery retry. The module's seeder records permission definitions and leaves all role grants to administrators. Existing Module 05 permissions govern hotel settings.

## Settings and lifecycle

The Module 05 registry provides hotel settings. Module 16 applies outlet-scoped employee preferences for sound, voice and language on top of the hotel settings. Preferences can mute audio and choose a supported language. Hotel disablement and authorization rules take precedence.

| Module 05 key | Default | Effect |
| --- | --- | --- |
| `notifications.enabled` | `true` | Gates creation and delivery. |
| `notifications.sound_alerts_enabled` | `true` | Enables sound metadata. |
| `notifications.voice_alerts_enabled` | `true` | Enables speech metadata. |
| `notifications.voice_volume` | `80` | Provides a percentage to the client. |
| `notifications.repeat_alert_seconds` | `30` | Interval between eligible transport attempts. Valid range is 10–600 seconds. |
| `notifications.escalation_enabled` | `true` | Gates Module 16 escalation alerts. |
| `notifications.escalation_seconds` | `120` | Consumed by the owning escalation services. Valid range is 10–3600 seconds. |
| `notifications.push_notifications_enabled` | `false` | Reserved by the existing registry. Web Push is unavailable in this implementation. |
| `general.language` | `en` | Speech locale fallback. The registry supports `en`, `fr`, `rw` and `sw`. |

Recipient delivery starts at pending, moves through processing, and ends in transport accepted or failed. Transport acceptance means the inbox is available or the configured driver accepted the event. It is independent of read and acknowledgement timestamps. Business resolution, authorization loss and expiry stop outstanding attempts. Read and unread are reversible user actions. Acknowledgement is recipient-specific, idempotent and auditable. It stops repeat scheduling and requires a current actionable recipient on the first acknowledgement.

Actionable WebSocket notifications can repeat up to five times and expire 30 minutes after their source history timestamp. Each attempt rechecks responsibility, hotel controls and source state. Retry delays are 15, 60 and 180 seconds. The scheduler determines the actual pickup time. Scoped operators can schedule up to two additional attempts before expiry. Inbox-only mode relies on REST recovery and does not schedule redundant WebSocket repeats. The audit ledger distinguishes creation, assignment, reads, acknowledgements, attempts, repeats, retries, acceptance, failures, expiry, cancellation, resolution and preference changes.

Report metrics cover notification creation and escalation counts, delivery state, read and acknowledgement counts, urgent pending acknowledgements, retry attempts and average elapsed seconds from source occurrence to recipient acknowledgement. These metrics describe the notification workflow. Module 17 owns service-time measurement and SLA analysis.
