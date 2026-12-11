<?php

return [

    'delay_schedule_enabled' => false,

    'supported_station_types' => [
        'bar',
        'coffee',
        'juice',
        'cocktail',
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
        'bar_manager',
        'bartender',
        'barista',
        'bar_assistant',
    ],

    'preparation_roles' => [
        'bartender',
        'barista',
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

        'maximum_concurrent_tickets' => 15,

        'default_preparation_minutes' => 10,

        'acceptance_required' => true,

        'estimate_required' => true,

        'automatic_priority_enabled' => true,

    ],

    'limits' => [

        'minimum_preparation_minutes' => 1,

        'maximum_preparation_minutes' => 120,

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
