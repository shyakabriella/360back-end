# Module 02 Authentication API

Base URL: /api/v1/auth

## Public endpoints

POST /login
POST /forgot-password
POST /reset-password

## Protected endpoints

GET /me
POST /logout
POST /logout-all
POST /change-password
GET /sessions
DELETE /sessions/{id}
GET /login-history

## Authorization

Authorization: Bearer ACCESS_TOKEN

## Login request

{
    "email": "employee@example.com",
    "password": "YOUR_PASSWORD",
    "device_name": "Waiter Tablet"
}

## Password change request

{
    "current_password": "CURRENT_PASSWORD",
    "password": "NEW_PASSWORD",
    "password_confirmation": "NEW_PASSWORD"
}

## Response status codes

200 - Success
401 - Unauthenticated
403 - Forbidden
404 - Not found
422 - Validation error
429 - Too many requests
