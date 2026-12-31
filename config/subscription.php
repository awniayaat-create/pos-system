<?php

// Subscriptions: a shop's copy works while it holds a valid subscription code signed by
// the vendor (whoever sells Nuqta POS). Off by default (own shop, demo, tests).
// See docs/adr/0011-subscriptions.md.
return [
    // Check subscriptions on this server (a shop's copy).
    'enabled' => (bool) env('SUBSCRIPTION_ENABLED', false),

    // The vendor's Ed25519 public key (base64) that signs subscription codes.
    'public_key' => env('SUBSCRIPTION_PUBLIC_KEY'),

    // A new copy runs this many days before it needs a code.
    'trial_days' => (int) env('SUBSCRIPTION_TRIAL_DAYS', 14),

    // After the paid period ends: days of warnings before selling stops.
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 3),

    // Where the shop renews: the vendor's WhatsApp number and website.
    'vendor_phone' => env('SUBSCRIPTION_VENDOR_PHONE'),
    'vendor_url' => env('SUBSCRIPTION_VENDOR_URL'),

    // The vendor's own server: issues codes (needs the private key) and takes shop sign-ups.
    'vendor' => (bool) env('SUBSCRIPTION_VENDOR', false),
    'private_key' => env('SUBSCRIPTION_PRIVATE_KEY'),

    // The free plan: where a copy goes when its trial or its paid period ends, instead of stopping. One register sells for
    // good, with everything the shop entered; the back office pages of the locked modules open again with a code.
    // What was set up in them before keeps working on the cashier screen, and nothing is deleted.
    'free' => [
        'enabled' => (bool) env('SUBSCRIPTION_FREE', true),
        'registers' => 1,
        'locked_modules' => ['Purchasing', 'Accounting', 'Invoices', 'Recipes', 'BranchSync', 'Staff', 'Pricelists', 'Loyalty', 'SelfOrder', 'Reservations', 'StoreMap', 'Market'],
        'locked_routes' => ['admin.roles.*'],
    ],

    // Plans offered on the sign-up page, prices in the local currency's minor units per month.
    'plans' => [
        'basic' => ['registers' => 1, 'price' => (int) env('SUBSCRIPTION_PRICE_BASIC', 25000)],
        'pro' => ['registers' => 3, 'price' => (int) env('SUBSCRIPTION_PRICE_PRO', 50000)],
        'chain' => ['registers' => null, 'price' => (int) env('SUBSCRIPTION_PRICE_CHAIN', 100000)],
    ],
];
