<?php

return [
    'queue_connection' => env('NOTIFICATION_QUEUE_CONNECTION'),
    'queue' => env('NOTIFICATION_QUEUE', 'notifications'),
    'broadcast_connection' => env('NOTIFICATION_BROADCAST_CONNECTION'),
    'schedule_enabled' => env('NOTIFICATION_SCHEDULE_ENABLED', true),
];
