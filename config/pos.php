<?php

// Point-of-sale settings. Amounts are stored as integers in the currency's
// smallest unit (see docs/adr/0001-money-as-integers.md).
return [
    'currency' => env('POS_CURRENCY', 'IQD'),
    'currency_decimals' => (int) env('POS_CURRENCY_DECIMALS', 0),

    // Other currencies the shop takes as banknotes (payment type foreign_cash). Rates: Currencies module.
    'foreign_currencies' => [
        'USD' => ['decimals' => 2, 'symbol' => '$'],
        'EUR' => ['decimals' => 2, 'symbol' => '€'],
    ],

    // Round cash totals to this step in minor units. 0 = none. Iraqi dinar defaults to 250
    // (small change is not in use); the Sales settings page overrides it.
    'cash_rounding' => (int) env('POS_CASH_ROUNDING', env('POS_CURRENCY', 'IQD') === 'IQD' ? 250 : 0),
    // nearest | down (customer's favour) | up
    'rounding_mode' => env('POS_ROUNDING_MODE', 'nearest'),

    // Allow selling below zero stock. Offline sales are always accepted.
    'allow_negative_stock' => (bool) env('POS_ALLOW_NEGATIVE_STOCK', true),

    // Folders that hold modules (each module is a folder with a module.json).
    'module_paths' => [base_path('modules')],

    'sync' => [
        'batch_size' => 50,
        'changes_poll_seconds' => 60,
    ],

    // Local hardware bridge (hardware-bridge/, Rust).
    'bridge_url' => env('POS_BRIDGE_URL', 'http://127.0.0.1:9100'),

    // The shop's local time: promotions by weekday and hour, and daily reports, use it.
    'timezone' => env('POS_TIMEZONE', 'Asia/Baghdad'),

    'pin' => [
        'max_attempts' => 5,
        'lock_minutes' => 5,
    ],

    'locales' => [
        'ar' => ['name' => 'العربية', 'dir' => 'rtl'],
        'ckb' => ['name' => 'کوردی', 'dir' => 'rtl'],
        'en' => ['name' => 'English', 'dir' => 'ltr'],
    ],
];
