<?php

return [

    'menu_types' => [
        'general' => 'General Menu',
        'breakfast' => 'Breakfast',
        'lunch' => 'Lunch',
        'dinner' => 'Dinner',
        'drinks' => 'Drinks',
        'room_service' => 'Room Service',
        'buffet' => 'Buffet',
        'special' => 'Special Menu',
    ],

    'menu_statuses' => [
        'draft',
        'published',
        'inactive',
    ],

    'item_types' => [
        'food',
        'beverage',
        'dessert',
        'combo',
        'other',
    ],

    'statuses' => [
        'active',
        'inactive',
    ],

    'availability_statuses' => [
        'available',
        'sold_out',
        'temporarily_unavailable',
    ],

    'allergens' => [
        'gluten',
        'milk',
        'eggs',
        'peanuts',
        'tree_nuts',
        'soy',
        'fish',
        'shellfish',
        'sesame',
        'mustard',
        'celery',
        'sulphites',
        'lupin',
        'molluscs',
    ],

    'minimum_price' => 0,

    'maximum_price' => 999999999,

    'maximum_preparation_minutes' => 240,

    'maximum_images_per_item' => 5,

    'maximum_variants_per_item' => 30,

    'allow_free_items' => true,

    'require_preparation_station' => true,

];
