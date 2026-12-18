<?php

return [
    'max_kb' => (int) env('APARTMENT_PHOTO_MAX_KB', 10240),
    'frontend' => env('APARTMENT_FRONTEND_PATH', base_path('../360-front-end')),
    'actions' => ['view', 'create', 'update', 'delete', 'restore', 'publish', 'images', 'reorder'],
];
