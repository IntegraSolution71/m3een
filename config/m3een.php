<?php

return [
    /*
    | The root domain. app.<root> serves sign-up and "my academies",
    | admin.<root> serves the Bedaya Super Admin, and every academy gets
    | <slug>.<root>. Custom domains are added per academy in P3.
    */
    'root_domain' => env('M3EEN_ROOT_DOMAIN', 'm3een.io'),

    'central_subdomain' => env('M3EEN_CENTRAL_SUBDOMAIN', 'app'),

    'admin_subdomain' => env('M3EEN_ADMIN_SUBDOMAIN', 'admin'),

    // Slugs an academy may not take.
    'reserved_slugs' => [
        'app', 'admin', 'api', 'www', 'mail', 'smtp', 'imap', 'pop', 'ftp', 'cdn',
        'static', 'assets', 'media', 'files', 'help', 'support', 'docs', 'status',
        'blog', 'billing', 'pay', 'payments', 'auth', 'login', 'register', 'account',
        'dashboard', 'm3een', 'bedaya', 'bedayaonline', 'test', 'staging', 'dev',
    ],

    'locales' => ['ar', 'en'],

    'rtl_locales' => ['ar'],

    // How long a one-time "open this academy" sign-in link stays valid.
    'handoff_ttl_seconds' => 60,
];
