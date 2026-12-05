<?php

// The offline edition (one Windows PC in the shop), see offline/README.md.
// The package's .env sets OFFLINE_EDITION=true; a hosted server leaves it off.
return [
    'edition' => (bool) env('OFFLINE_EDITION', false),

    // An offline copy works only after it is activated with a code from the
    // licensing portal (shared with the clinic and Masmari systems). Off only in the package's smoke test.
    'activation' => (bool) env('OFFLINE_ACTIVATION', true),

    'license_server' => rtrim((string) env('OFFLINE_LICENSE_SERVER', 'https://dental.azoclinic.duckdns.org'), '/'),

    // This system's name on the licensing portal.
    'product' => 'pos',
];
