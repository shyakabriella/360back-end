<?php

return [

    'statuses' => [
        'pending',
        'active',
        'payment_pending',
        'completed',
        'cancelled',
        'expired',
    ],

    'live_statuses' => [
        'active',
        'payment_pending',
    ],

    'terminal_statuses' => [
        'completed',
        'cancelled',
        'expired',
    ],

    'transitions' => [

        'pending' => [
            'active',
            'cancelled',
            'expired',
        ],

        'active' => [
            'payment_pending',
            'completed',
            'cancelled',
        ],

        'payment_pending' => [
            'active',
            'completed',
            'cancelled',
        ],

        'completed' => [],

        'cancelled' => [],

        'expired' => [],

    ],

    'sources' => [
        'qr',
        'staff',
    ],

    'participant_types' => [
        'host',
        'guest',
    ],

    'participant_statuses' => [
        'active',
        'revoked',
    ],

    'request_timeout_minutes' => 10,

    'default_duration_minutes' => 180,

    'maximum_duration_minutes' => 1440,

    'minimum_guest_count' => 1,

    'maximum_guest_count' => 100,

    'maximum_participants' => 100,

    'token_bytes' => 32,

    'require_staff_approval' => true,

    'allow_automatic_join' => false,

];
