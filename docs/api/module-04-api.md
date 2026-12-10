# Module 04 Department Management API

Base URL: /api/v1

All endpoints require authentication and scoped authorization.

## Department templates

GET /department-templates

## Department management

GET /hotels/{hotel}/departments
POST /hotels/{hotel}/departments
POST /hotels/{hotel}/departments/initialize

GET /hotels/{hotel}/departments/{department}
PATCH /hotels/{hotel}/departments/{department}
DELETE /hotels/{hotel}/departments/{department}

PATCH /hotels/{hotel}/departments/{department}/activate
PATCH /hotels/{hotel}/departments/{department}/deactivate

## Department employees

GET /hotels/{hotel}/departments/{department}/members
POST /hotels/{hotel}/departments/{department}/members
DELETE /hotels/{hotel}/departments/{department}/members/{user}

## Department managers

GET /hotels/{hotel}/departments/{department}/managers
POST /hotels/{hotel}/departments/{department}/managers
DELETE /hotels/{hotel}/departments/{department}/managers/{user}

## Create department request

{
    "name": "Restaurant",
    "code": "RES",
    "description": "Restaurant operations"
}

## Initialize department templates

{
    "codes": ["ADM", "RES", "KIT", "BAR", "HR", "FIN"]
}

## Assign employee or manager

{
    "user_id": 1
}

## Route status

Routes are defined but must not be activated
until authorization integration is completed.
