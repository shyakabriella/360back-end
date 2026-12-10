<?php

return [

    'customer_url' => env(
        'CUSTOMER_SERVICE_URL',
        'http://localhost:3000'
    ),

    'customer_path' => '/service/table',

    'token_bytes' => 32,

    'image_size' => 600,

    'image_margin' => 4,

    'statuses' => [
        'active',
        'revoked',
    ],

    'history_actions' => [
        'generated',
        'regenerated',
        'revoked',
    ],

    'maximum_bulk_generation' => 100,

    'scan_rate_limit' => 60,

];
