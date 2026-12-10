# Module 09 - Customer Session API

Base URL: /api/v1

## Public endpoints

POST /public/customer-sessions
POST /public/customer-sessions/join

## Customer authenticated endpoints

GET /customer/session
POST /customer/session/renew

Customer credentials use:

Authorization: Bearer cst_TOKEN

## Staff endpoints

Base path:

/hotels/{hotel}/outlets/{outlet}/customer-sessions

GET /
GET /{session}
POST /{session}/approve
POST /{session}/reject
POST /{session}/request-payment
POST /{session}/close
GET /{session}/history
GET /{session}/participants
POST /{session}/invitations
DELETE /{session}/participants/{participant}

## Create customer session

{
    "qr_token": "TABLE_QR_TOKEN",
    "guest_count": 3,
    "display_name": "Customer"
}

## Join existing visit

{
    "invitation_token": "csi_INVITATION_TOKEN",
    "display_name": "Guest"
}

## Security

Invitation tokens are single-use.

Customer tokens must not be placed in URLs or logs.

All staff operations require scoped authorization.

## Route availability

Routes remain inactive until application integration
and tenant authorization are verified.
