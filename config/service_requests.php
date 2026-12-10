<?php

return [

    'types' => [

        'call_waiter' => 'Call Waiter',

        'make_order' => 'Make Order',

        'request_payment' => 'To Pay',

        'request_cancellation' => 'Cancel',

    ],

    'statuses' => [

        'pending',

        'acknowledged',

        'in_progress',

        'completed',

        'cancelled',

        'rejected',

    ],

    'active_statuses' => [

        'pending',

        'acknowledged',

        'in_progress',

    ],

    'terminal_statuses' => [

        'completed',

        'cancelled',

        'rejected',

    ],

    'priorities' => [

        'normal',

        'high',

        'urgent',

    ],

    'transitions' => [

        'pending' => [

            'acknowledged',

            'cancelled',

            'rejected',

        ],

        'acknowledged' => [

            'in_progress',

            'completed',

            'cancelled',

            'rejected',

        ],

        'in_progress' => [

            'completed',

            'cancelled',

            'rejected',

        ],

        'completed' => [],

        'cancelled' => [],

        'rejected' => [],

    ],

    'session_statuses' => [

        'call_waiter' => [
            'pending',
            'active',
            'payment_pending',
        ],

        'make_order' => [
            'active',
        ],

        'request_payment' => [
            'active',
            'payment_pending',
        ],

        'request_cancellation' => [
            'active',
            'payment_pending',
        ],

    ],

    'feature_settings' => [

        'call_waiter' => 'restaurant.call_waiter_enabled',

        'make_order' => 'restaurant.qr_ordering_enabled',

        'request_payment' => 'restaurant.payment_request_enabled',

        'request_cancellation' => 'restaurant.order_cancellation_enabled',

    ],

    'default_response_seconds' => 60,

    'default_escalation_seconds' => 120,

    'schedule_enabled' => env('SERVICE_REQUEST_SCHEDULE_ENABLED', false),

    'default_priority' => 'normal',

    'maximum_note_length' => 1000,

    'maximum_open_requests_per_participant' => 4,

    'customer_rate_limit_per_minute' => 10,

];
