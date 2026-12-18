<?php

return [

    'property_code' => env(
        'APARTMENT_PROPERTY_CODE',
        '360-KABEZA'
    ),

    'property_public_id' => env(
        'APARTMENT_PROPERTY_PUBLIC_ID'
    ),

    'code_prefix' => 'UNT',

    'statuses' => [
        'active',
        'maintenance',
        'out_of_service',
        'inactive',
    ],

    'furnishing' => [
        'furnished',
        'semi_furnished',
        'unfurnished',
    ],

    'actions' => [
        'view',
        'create',
        'update',
        'delete',
        'restore',
        'activate',
        'deactivate',
        'maintenance',
        'history',
        'reorder',
    ],

];
