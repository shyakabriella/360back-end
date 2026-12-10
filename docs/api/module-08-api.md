# Module 08 - QR Code API

## Protected outlet endpoints

GET /api/v1/hotels/{hotel}/outlets/{outlet}/qr-codes

POST /api/v1/hotels/{hotel}/outlets/{outlet}/qr-codes/bulk

## Protected table endpoints

Base URL:
/api/v1/hotels/{hotel}/outlets/{outlet}/tables/{table}/qr-code

GET /
POST /generate
POST /regenerate
POST /revoke
GET /download
GET /print
GET /history

## Public endpoint

POST /api/v1/public/qr/resolve

Request body:

{
    "token": "QR_TOKEN"
}

## Regeneration or revocation request

{
    "reason": "Printed QR code damaged"
}

## Bulk generation request

{
    "tables": [
        "TABLE_PUBLIC_ULID_1",
        "TABLE_PUBLIC_ULID_2"
    ]
}

## Route availability

Routes remain inactive until tenant authorization
and public QR security integration are verified.
