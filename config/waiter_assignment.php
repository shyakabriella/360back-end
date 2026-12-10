<?php

return [

    'profile_statuses' => [
        'active',
        'inactive',
    ],

    'availability_statuses' => [
        'available',
        'busy',
        'on_break',
        'off_duty',
    ],

    'assignment_types' => [
        'primary',
        'backup',
    ],

    'assignment_sources' => [
        'manual',
        'automatic',
    ],

    'assignment_statuses' => [
        'active',
        'ended',
    ],

    'default_maximum_tables' => 5,

    'minimum_tables' => 1,

    'maximum_tables' => 100,

    'maximum_reason_length' => 1000,

    'automatic_assignment_strategy' => 'least_workload_ratio',

    'require_active_outlet_membership' => true,

    'require_active_hotel_membership' => true,

    'allow_backup_waiters' => true,

    'availability_transitions' => [

        'off_duty' => [
            'available',
        ],

        'available' => [
            'busy',
            'on_break',
            'off_duty',
        ],

        'busy' => [
            'available',
        ],

        'on_break' => [
            'available',
            'off_duty',
        ],

    ],

];
