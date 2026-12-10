# Module 10 - Digital Menu API

Base path:

/api/v1/hotels/{hotel}/outlets/{outlet}/menus

## Menus

GET /
POST /
GET /{menu}
PATCH /{menu}
DELETE /{menu}
POST /{menu}/publish
POST /{menu}/unpublish

## Categories

GET /{menu}/categories
POST /{menu}/categories
PATCH /{menu}/categories/{category}
DELETE /{menu}/categories/{category}

## Products

GET /{menu}/items
POST /{menu}/items
GET /{menu}/items/{item}
PATCH /{menu}/items/{item}
DELETE /{menu}/items/{item}
PATCH /{menu}/items/{item}/availability
PATCH /{menu}/items/{item}/price
GET /{menu}/items/{item}/price-history

## Variants

GET /{menu}/items/{item}/variants
POST /{menu}/items/{item}/variants
PATCH /{menu}/items/{item}/variants/{variant}
PATCH /{menu}/items/{item}/variants/{variant}/price
DELETE /{menu}/items/{item}/variants/{variant}

## Modifiers

GET /{menu}/modifier-groups
POST /{menu}/modifier-groups
PATCH /{menu}/modifier-groups/{group}
POST /{menu}/modifier-groups/{group}/modifiers
PATCH /{menu}/modifier-groups/{group}/modifiers/{modifier}
PATCH /{menu}/modifier-groups/{group}/modifiers/{modifier}/price
DELETE /{menu}/modifier-groups/{group}/modifiers/{modifier}
PUT /{menu}/items/{item}/modifier-groups/{group}
DELETE /{menu}/items/{item}/modifier-groups/{group}

## Option price history

GET /{menu}/option-price-history

## Content management

PUT /{menu}/translations/{type}/{record}
GET /{menu}/items/{item}/images
POST /{menu}/items/{item}/images
PATCH /{menu}/items/{item}/images/{image}/primary
DELETE /{menu}/items/{item}/images/{image}

## Customer endpoints

GET /api/v1/customer/menu
GET /api/v1/customer/menu/images/{image}

Customer endpoints require a valid customer participant bearer credential. Employee tokens are a separate credential type. Pending and payment-pending sessions can browse when otherwise eligible. Ordering is enabled only for active sessions that also pass hotel, outlet, table, schedule, and catalog checks. Images use the same browsing eligibility as the catalog and are limited to the session hotel and outlet and published, visible items.

## Price change request

{
    "price": "12000.00",
    "reason": "Approved price adjustment"
}

## Availability update request

{
    "availability_status": "sold_out"
}

## Updates and permissions

- Staff credentials use Sanctum bearer tokens and require active accounts. Authorizing a request requires a hotel and outlet permission check. Catalog models bind by public ULID, and a record outside the selected hotel, outlet, or parent catalog returns 404 after the applicable scope checks.
- Menu actions use `menus.view`, `menus.create`, `menus.update`, `menus.publish`, `menus.unpublish`, and `menus.archive`.
- Category actions use `menus.categories.view`, `menus.categories.create`, `menus.categories.update`, and `menus.categories.archive`.
- Product actions use `menus.items.view`, `menus.items.create`, `menus.items.update`, `menus.items.archive`, `menus.items.price.update`, and `menus.items.availability.update`. Product creation and creation of priced options also require `menus.items.price.update`.
- Variant, modifier, image, and translation operations use `menus.variants.manage`, `menus.modifiers.manage`, `menus.images.manage`, and `menus.translations.manage` respectively. Variant and modifier price actions additionally require `menus.items.price.update`.
- Product updates accept `category_public_id` for an active category in the same menu and `station_public_id` for an active station in the same hotel and outlet.
- Group, variant, and modifier updates accept a `status` of `active` or `inactive`. Group updates also accept a name, selection type, selection limits, and sort order. Archive operations return 204 and preserve history.
- Image upload uses multipart `image` and optional `alt_text`. Each item supports five private JPEG, PNG, or WebP files up to 5 MB and 4096 × 4096 pixels each. API responses omit storage paths.
- Translation updates accept `language` and `name`, with optional `description` for menus, categories, and items. Supported codes are `en`, `fr`, `rw`, and `sw`. Missing fields fall back to original content.

## Route availability

There are 41 route definitions and no globally registered Module 10 endpoints. Staff authentication rejection is covered in isolated tests. Successful staff and customer HTTP requests remain pending the hotel and outlet permission gates, the Hotel model and schema, the hotel QR-access verifier, and settings repository integration.
