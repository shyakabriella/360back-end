# Module 10 Digital Menu Management

## Catalog and publication

Menus belong to a hotel and outlet and start as drafts. Publication requires an active outlet and at least one active product in an active category with an eligible preparation station. Customer browsing returns published menus, active categories, and active products. Sold-out products remain visible with ordering disabled. An inactive station, inactive preparation department, or required modifier group with too few available choices also disables ordering.

Staff can move products between categories in the same menu and between active preparation stations in the same hotel and outlet. Staff can edit and activate or deactivate modifier groups, variants, and modifiers. Menus, categories, products, variants, and modifiers are soft-deleted when archived, preserving historical references and price records. A published menu must be unpublished before it can be archived. Publication, unpublication, and archive operations write structured application log entries after commit with record, tenant, actor, and timestamp information. Staff requests supply the authenticated actor.

## Database tables

| Table | Purpose |
| --- | --- |
| `menus` | Outlet catalogs and publication state |
| `menu_categories` | Categories within a menu |
| `menu_items` | Products, availability, preparation stations, and base prices |
| `menu_item_variants` | Product choices with replacement prices |
| `menu_price_histories` | Base price audit history |
| `menu_modifier_groups` | Reusable groups and selection limits |
| `menu_modifiers` | Group choices and price additions |
| `menu_item_modifier_groups` | Menu-scoped product and group assignments |
| `menu_item_images` | Private image metadata |
| `menu_option_price_histories` | Variant and modifier price audit history |

The existing translation migration adds JSON columns to menus, categories, items, variants, modifier groups, and modifiers. These models deserialize translations as arrays. Supported languages are English (`en`), French (`fr`), Kinyarwanda (`rw`), and Swahili (`sw`). Missing localized fields fall back to the original text. Only display text is translatable.

The forward ownership migration checks existing rows before installing MySQL and SQLite triggers. It enforces same-hotel and same-outlet station assignment, same-menu option history, and one option reference of the appropriate type per history row. The ownership keys that these checks depend on are immutable. Apply the migration with catalog writes quiesced and an account with trigger privileges. Existing ownership violations must be reconciled before applying it.

## Prices and images

Use decimal strings for prices. Whole-number inputs remain compatible and floating-point inputs are rejected. Ordinary catalog edits cannot change prices. Staff price changes require a dedicated permission and a reason. The price and its history are committed together. The audit stores old and new prices, currency, actor, reason, and timestamp. Equivalent prices produce no new history. Variant prices replace the product price and modifier prices are added to the selected selling price. Module 13 must validate choices server-side and persist immutable order price snapshots.

Each item supports up to five JPEG, PNG, or WebP images, each up to 5 MB and 4096 × 4096 pixels. SVG and invalid files are rejected. Images use random filenames on private storage, with public ULIDs used in responses. Setting the current primary again is safe. Deleting the primary promotes the first remaining image by sort order and ID. An unsuccessful image creation cleans up its file. Image deletion removes the file after the database transaction commits.

## Verification and dependencies

- Isolated SQLite suite passed 120 tests with 651 assertions. Coverage includes translation round trips, private image storage, upload and deletion, primary replacement, price audit transactions, lifecycle operations, tenant constraints, migration rollback and reapplication, and unauthenticated staff access.
- Disposable MySQL 8.0.46 verified all Module 10 migrations, rollback, and reapplication with fixture dependency tables. MySQL application workflows and concurrency remain unverified.
- The 41 route definitions remain outside global registration. End-to-end staff authorization requires the real Hotel model and schema, staff hotel and outlet permission gates and seeding, and the committed outlet module. Successful customer requests also require the real `HotelQrAccessVerifier` and settings repository bindings. The database workflow tests use a hotel fixture and a currency settings double, with no authorization substitutes.
- Exercise real authorized and forbidden staff requests and the customer credential, hotel suspension, outlet availability, and image-delivery matrix before enabling the routes. Centralized lifecycle audit retention depends on application logging configuration.
