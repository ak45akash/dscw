<?php

return [

    'business' => [
        'name' => 'Diamond Steam Car Wash',
        'tagline' => 'Premium car care with steam-powered precision',
    ],

    /*
    | Initial admin created by AdminUserSeeder. Both email and password must
    | be supplied via the environment; seeding never creates an admin with a
    | known/default password, and re-seeding never resets an existing one.
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Super Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'booking' => [
        // Minutes an unpaid online booking holds its slot before expiry.
        'payment_hold_minutes' => (int) env('BOOKING_PAYMENT_HOLD_MINUTES', 20),
    ],

    'featured_services' => [
        'max' => 5,
        'min' => 3,
    ],

    'permissions' => [
        'dashboard.view',
        'bookings.view',
        'bookings.manage',
        'services.view',
        'services.manage',
        'content.view',
        'content.manage',
        'marketing.view',
        'marketing.manage',
        'business.view',
        'business.manage',
        'reports.view',
        'system.view',
        'system.manage',
    ],

    'roles' => [
        'super_admin' => [
            'label' => 'Super Admin',
            'permissions' => ['*'],
        ],
        'admin' => [
            'label' => 'Admin / Manager',
            'permissions' => [
                'dashboard.view',
                'bookings.view',
                'bookings.manage',
                'services.view',
                'services.manage',
                'content.view',
                'content.manage',
                'marketing.view',
                'marketing.manage',
                'business.view',
                'business.manage',
                'reports.view',
            ],
        ],
    ],

    'settings_groups' => [
        'business',
        'theme',
        'booking',
        'seo',
        'payment',
        'email',
        'analytics',
        'sms',
    ],

    /*
    | Media uploads disk: "public" (local) or "s3".
    | For S3, set AWS_* env vars and `composer require league/flysystem-aws-s3-v3`.
    */
    'media_disk' => env('MEDIA_DISK', 'public'),

];
