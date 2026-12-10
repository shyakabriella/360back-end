# Module 07 - Table Management API

Base URL:
/api/v1/hotels/{hotel}/outlets/{outlet}/tables

GET /
POST /
POST /bulk
PUT /layout
GET /{table}
PATCH /{table}
PATCH /{table}/activate
PATCH /{table}/deactivate
PATCH /{table}/status
GET /{table}/history

## Bulk table creation

{
    "prefix": "T",
    "name_prefix": "Table",
    "quantity": 20,
    "start_number": 1,
    "capacity": 4,
    "shape": "square",
    "qr_ordering_enabled": true
}

## Authorization

Authorization: Bearer ACCESS_TOKEN

Routes require tenant-scoped permissions.
Route registration remains pending integration.
