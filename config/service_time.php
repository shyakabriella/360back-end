<?php

return [
    'schedule_enabled' => env('SERVICE_TIME_SCHEDULE_ENABLED', false),
    'permissions' => [
        'service-time.view' => 'View operational measurements in the authorized scope',
        'service-time.view-assigned' => 'View timers for a currently assigned preparation station',
        'service-time.view-own' => 'View own service measurements',
        'service-time.report' => 'View scoped timing reports',
        'service-time.employee-report' => 'View employee attribution and reports',
        'service-time.manage-targets' => 'Manage scoped service timing targets',
        'service-time.target-history' => 'View service target configuration history',
        'service-time.classify' => 'Record service delay classifications',
        'service-time.correct' => 'Invalidate a measurement with an auditable reason',
    ],
];
