<?php

return [

    'statuses' => [
        'active',
        'inactive',
    ],

    'service_statuses' => [
        'available' => 'Available',
        'reserved' => 'Reserved',
        'occupied' => 'Occupied',
        'cleaning' => 'Cleaning',
        'out_of_service' => 'Out of Service',
    ],

    'shapes' => [
        'square' => 'Square',
        'rectangle' => 'Rectangle',
        'round' => 'Round',
        'oval' => 'Oval',
        'other' => 'Other',
    ],

    'service_transitions' => [

        'available' => [
            'reserved',
            'occupied',
            'cleaning',
            'out_of_service',
        ],

        'reserved' => [
            'available',
            'occupied',
        ],

        'occupied' => [
            'cleaning',
        ],

        'cleaning' => [
            'available',
            'out_of_service',
        ],

        'out_of_service' => [
            'available',
        ],

    ],

    'minimum_capacity' => 1,

    'maximum_capacity' => 100,

    'maximum_bulk_creation' => 100,

];
