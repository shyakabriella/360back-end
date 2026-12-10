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

## Modifiers

GET /{menu}/modifier-groups
POST /{menu}/modifier-groups
POST /{menu}/modifier-groups/{group}/modifiers
PATCH /{menu}/modifier-groups/{group}/modifiers/{modifier}
PATCH /{menu}/modifier-groups/{group}/modifiers/{modifier}/price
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

Customer endpoints require customer session credentials.

## Price change request

{
    "price": "12000.00",
    "reason": "Approved price adjustment"
}

## Availability update request

{
    "availability_status": "sold_out"
}

## Route availability

Route definitions are not registered until application
integration and tenant authorization are verified.
