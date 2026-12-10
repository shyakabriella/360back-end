# Module 10 - Digital Menu Management

## Implemented foundation

- Multiple menus per outlet
- Draft and published menu lifecycle
- Menu categories
- Food and beverage products
- Preparation station assignment
- Product variants and sizes
- Required and optional modifier groups
- Reusable product extras
- Decimal selling prices
- Base price change history
- Variant and modifier price history
- Product availability management
- Product image management
- Private image delivery
- English, French, Kinyarwanda and Swahili translations
- Menu, category and product archiving
- Customer menu service
- Staff catalog controllers
- 20 permission definitions
- 38 API route definitions

## Database tables

- menus
- menu_categories
- menu_items
- menu_item_variants
- menu_price_histories
- menu_modifier_groups
- menu_modifiers
- menu_item_modifier_groups
- menu_item_images
- menu_option_price_histories

## Financial rules

- Use decimal strings for selling prices.
- Variant prices replace base prices.
- Modifier prices add to the selected price.
- Price updates require separate authorization.
- Price changes require a reason.
- Confirmed order prices must be immutable snapshots.

## Availability rules

- Draft and inactive menus are hidden from customers.
- Inactive categories and products are hidden.
- Sold-out products remain visible but cannot be ordered.
- Customers cannot order without an active authorized visit.
- Preparation stations must be eligible to receive orders.

## Integration pending

- Actual hotel and outlet permission gates
- Route registration
- Permission seeder integration
- Full customer and staff HTTP tests
- Preparation station composite foreign key
- Option price history database-level ownership constraints
- Functional price audit transaction tests
- Image upload and deletion workflow tests
- Image compression and thumbnails
- Modifier group editing and lifecycle operations
- Variant and modifier archive and restore operations
- Menu restoration
- Publication and archive audit events
- Currency-change policy and rounding
- Product recategorization and station reassignment
- Order price snapshots
- MySQL migration and concurrency tests
- Pagination and performance tests for large customer menus

## Safety

Do not enable the management or customer routes until
tenant authorization and application integration pass.
