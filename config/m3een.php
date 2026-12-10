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

    /*
    | White-label branding. Fonts are self-hosted (no request leaves for a
    | font service); each key maps to the CSS family bundled in app.css.
    */
    'branding' => [
        'fonts' => [
            'ibm-plex-sans-arabic' => ['label' => 'IBM Plex Sans Arabic', 'family' => "'IBM Plex Sans Arabic', 'Instrument Sans', ui-sans-serif, system-ui, sans-serif"],
            'cairo' => ['label' => 'Cairo', 'family' => "'Cairo', ui-sans-serif, system-ui, sans-serif"],
            'tajawal' => ['label' => 'Tajawal', 'family' => "'Tajawal', ui-sans-serif, system-ui, sans-serif"],
            'noto-kufi-arabic' => ['label' => 'Noto Kufi Arabic', 'family' => "'Noto Kufi Arabic', ui-sans-serif, system-ui, sans-serif"],
        ],
        'logo_max_kb' => 2048,
        'favicon_max_kb' => 512,
    ],

    // Where academy files (logos, page images) are stored. Keys always start
    // with tenants/<tenant_id>/.
    'files_disk' => env('M3EEN_FILES_DISK', 'local'),

    /*
    | Custom domains. The academy owner adds two DNS records:
    |   CNAME <their host>                -> custom_domain_target
    |   TXT   _m3een-verify.<their host>  -> the token shown in the dashboard
    | An apex domain that cannot hold a CNAME may point A records at
    | custom_domain_ips instead (or use its DNS host's CNAME flattening).
    */
    'domains' => [
        'custom_domain_target' => env('M3EEN_CUSTOM_DOMAIN_TARGET', 'customers.m3een.io'),
        'custom_domain_ips' => array_values(array_filter(explode(',', (string) env('M3EEN_CUSTOM_DOMAIN_IPS', '')))),
        'txt_prefix' => '_m3een-verify',
        'max_custom_per_academy' => 3,
        // null: certificates are handled outside the app (local, staging).
        // cloudflare: Cloudflare for SaaS custom hostnames.
        'ssl_provider' => env('M3EEN_SSL_PROVIDER'),
        'cloudflare' => [
            'api_token' => env('CLOUDFLARE_API_TOKEN'),
            'zone_id' => env('CLOUDFLARE_ZONE_ID'),
            'base_url' => env('CLOUDFLARE_API_URL', 'https://api.cloudflare.com/client/v4'),
        ],
    ],

    /*
    | Email identity. Academy mail is sent from M3een's own verified address
    | with the academy's name as the sender name and the academy's reply-to
    | address, so it reads as the academy's without spoofing its domain.
    */
    'mail' => [
        'from_address' => env('M3EEN_MAIL_FROM_ADDRESS', 'no-reply@m3een.io'),
    ],
];
