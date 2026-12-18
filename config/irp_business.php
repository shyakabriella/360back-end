<?php

return [
    'types' => [
        'hotel' => 'Hotel',
        'restaurant' => 'Restaurant',
        'bar' => 'Bar',
        'lounge' => 'Lounge',
        'cafe' => 'Coffee Shop',
        'resort' => 'Resort',
        'guest_house' => 'Guest House',
        'bakery' => 'Bakery',
        'fast_food' => 'Fast Food',
        'catering' => 'Catering',
        'takeaway' => 'Takeaway',
        'other' => 'Other',
    ],

    'default_outlet_types' => [
        'restaurant' => 'restaurant',
        'bar' => 'bar',
        'lounge' => 'lounge',
        'cafe' => 'cafe',
        'bakery' => 'cafe',
        'fast_food' => 'restaurant',
        'takeaway' => 'takeaway',
        'catering' => 'other',
    ],

    'structures' => [
        'single_location',
        'multiple_locations',
    ],

    'modules' => [
        'apartment_categories' => ['name' => 'Apartment Categories', 'prefixes' => ['apartment-categories.']],
        'departments' => [
            'name' => 'Departments',
            'prefixes' => ['departments.'],
        ],
        'outlets' => [
            'name' => 'Outlets',
            'prefixes' => ['outlets.'],
        ],
        'tables' => [
            'name' => 'Tables',
            'prefixes' => ['tables.'],
        ],
        'qr_codes' => [
            'name' => 'QR Codes',
            'prefixes' => ['qr-codes.'],
        ],
        'customer_sessions' => [
            'name' => 'Customer Sessions',
            'prefixes' => ['customer-sessions.'],
        ],
        'menu' => [
            'name' => 'Digital Menu',
            'prefixes' => ['menus.'],
        ],
        'service_requests' => [
            'name' => 'Service Requests',
            'prefixes' => ['service-requests.'],
        ],
        'waiter_assignment' => [
            'name' => 'Waiter Assignment',
            'prefixes' => ['waiter-assignments.'],
        ],
        'orders' => [
            'name' => 'Orders',
            'prefixes' => ['orders.'],
        ],
        'kitchen' => [
            'name' => 'Kitchen',
            'prefixes' => ['kitchen.'],
        ],
        'bar' => [
            'name' => 'Bar',
            'prefixes' => ['bar.'],
        ],
        'notifications' => [
            'name' => 'Notifications',
            'prefixes' => ['notifications.'],
        ],
        'service_time' => [
            'name' => 'Service Time',
            'prefixes' => ['service-time.'],
        ],
        'billing' => [
            'name' => 'Billing',
            'prefixes' => ['billing.', 'bills.'],
        ],
        'payments' => [
            'name' => 'Payments',
            'prefixes' => ['payments.'],
        ],
        'cashier' => [
            'name' => 'Cashier',
            'prefixes' => ['cashier.', 'cash-registers.'],
        ],
        'finance' => [
            'name' => 'Finance',
            'prefixes' => ['finance.'],
        ],
        'inventory' => [
            'name' => 'Inventory',
            'prefixes' => ['inventory.'],
        ],
        'recipes' => [
            'name' => 'Recipes',
            'prefixes' => ['recipes.'],
        ],
    ],

    'module_defaults' => [
        'restaurant' => [
            'departments', 'outlets', 'tables', 'qr_codes',
            'customer_sessions', 'menu', 'service_requests',
            'waiter_assignment', 'orders', 'kitchen', 'bar',
            'notifications', 'service_time', 'billing',
            'payments', 'cashier', 'finance', 'inventory',
            'recipes',
        ],
        'takeaway' => [
            'departments', 'outlets', 'menu', 'orders',
            'kitchen', 'notifications', 'billing',
            'payments', 'cashier', 'finance', 'inventory',
            'recipes',
        ],
        'catering' => [
            'departments', 'outlets', 'menu', 'orders',
            'kitchen', 'notifications', 'billing',
            'payments', 'cashier', 'finance', 'inventory',
            'recipes',
        ],
    ],

    'defaults' => [
        'country' => 'RW',
        'currency' => 'RWF',
        'timezone' => 'Africa/Kigali',
        'language' => 'en',
        'primary_color' => '#575bd5',
    ],

    'branding' => [
        'logo_required' => true,
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        'maximum_size_kb' => 5120,
        'maximum_width' => 4096,
        'maximum_height' => 4096,
        'disk' => 'local',
    ],

    'onboarding' => [
        'steps' => [
            1 => 'Business information',
            2 => 'Business branding',
            3 => 'Operational preferences',
            4 => 'Review and completion',
        ],
    ],
];
