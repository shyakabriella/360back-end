<?php

return [

    'supported_station_types' => [
        'kitchen',
        'grill',
        'bakery',
        'dessert',
    ],

    'profile_statuses' => [
        'active',
        'inactive',
    ],

    'operational_statuses' => [
        'open',
        'busy',
        'paused',
        'closed',
    ],

    'staff_roles' => [
        'head_chef',
        'chef',
        'kitchen_assistant',
    ],

    'staff_assignment_statuses' => [
        'active',
        'ended',
    ],

    'operational_transitions' => [

        'closed' => [
            'open',
        ],

        'open' => [
            'busy',
            'paused',
            'closed',
        ],

        'busy' => [
            'open',
            'paused',
        ],

        'paused' => [
            'open',
            'closed',
        ],

    ],

    'defaults' => [

        'maximum_concurrent_tickets' => 10,

        'default_preparation_minutes' => 30,

        'acceptance_required' => true,

        'estimate_required' => true,

        'automatic_priority_enabled' => true,

    ],

    'limits' => [

        'minimum_preparation_minutes' => 1,

        'maximum_preparation_minutes' => 480,

        'minimum_concurrent_tickets' => 1,

        'maximum_concurrent_tickets' => 200,

        'maximum_reason_length' => 1000,

    ],

    'ticket_statuses' => [
        'pending',
        'accepted',
        'preparing',
        'partially_ready',
        'ready',
        'collected',
        'cancelled',
        'rejected',
    ],

    'ticket_priorities' => [
        'normal',
        'high',
        'urgent',
    ],

];
