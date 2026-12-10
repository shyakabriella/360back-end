# Module 05 - System Settings API

Base URL: /api/v1

## Endpoints

GET /configuration/defaults

GET /hotels/{hotel}/configuration

GET /hotels/{hotel}/configuration/categories

GET /hotels/{hotel}/configuration/{category}

PATCH /hotels/{hotel}/configuration/{category}

POST /hotels/{hotel}/configuration/{category}/reset

## Example restaurant settings update

{
    "settings": {
        "waiter_approval_required": true,
        "customer_session_minutes": 180,
        "waiter_response_seconds": 60
    }
}

## Example kitchen settings update

{
    "settings": {
        "default_preparation_minutes": 30,
        "acceptance_required": true
    }
}

## Authorization

Authorization: Bearer ACCESS_TOKEN

Category-specific view and update permissions are required.

## Route availability

Routes remain inactive until repository and authorization
integration are completed.
