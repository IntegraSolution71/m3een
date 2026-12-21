<?php

use App\Modules\Payments\Gateways\FawryGateway;
use App\Modules\Payments\Gateways\ManualTransferGateway;
use App\Modules\Payments\Gateways\PaymobGateway;
use App\Modules\Payments\Gateways\PayPalGateway;
use App\Modules\Payments\Gateways\StripeGateway;
use App\Modules\Payments\Services\NoCommission;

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
    /*
    | Platform configuration defaults (phase 7). Staff change these on
    | admin.m3een.io/settings; a saved value replaces the default here.
    */
    'platform_settings' => [
        // New academies may be created on app.m3een.io.
        'signups_open' => true,
        // Which kinds of academy people may create themselves.
        'signup_types' => ['individual', 'institution'],
        // Shown to academies on their support page.
        'support_email' => env('M3EEN_SUPPORT_EMAIL', 'support@m3een.io'),
        // A notice shown at the top of every M3een page (null = none).
        'banner' => null,
        // The longest support access an academy can give in one go.
        'support_access_max_hours' => 72,
        // Plan prices on the M3een website (app.m3een.io). Off until the
        // draft prices are confirmed; plans and limits show either way.
        'public_pricing' => false,
    ],

    /*
    | Ready-made website templates for academy sites. Each one changes the
    | design of every public page; content stays the same. "style" is what
    | the owner may apply with the template (colours and fonts), and "order"
    | is the homepage section order it suggests (types not listed keep their
    | place at the end). Keys must match the academy_settings CHECK.
    */
    'site_templates' => [
        'classic' => [
            'for' => ['individual', 'institution'],
            'style' => ['primary_color' => '#0F766E', 'secondary_color' => '#2563EB', 'accent_color' => '#F59E0B', 'heading_font' => 'ibm-plex-sans-arabic', 'body_font' => 'ibm-plex-sans-arabic'],
            'order' => ['promo', 'hero', 'categories', 'courses', 'teachers', 'features', 'steps', 'stats', 'testimonials', 'faq', 'cta'],
        ],
        'bold' => [
            'for' => ['individual', 'institution'],
            'style' => ['primary_color' => '#7C3AED', 'secondary_color' => '#DB2777', 'accent_color' => '#FACC15', 'heading_font' => 'cairo', 'body_font' => 'tajawal'],
            'order' => ['promo', 'hero', 'stats', 'courses', 'categories', 'features', 'testimonials', 'teachers', 'steps', 'faq', 'cta'],
        ],
        'minimal' => [
            'for' => ['individual', 'institution'],
            'style' => ['primary_color' => '#111827', 'secondary_color' => '#2563EB', 'accent_color' => '#2563EB', 'heading_font' => 'ibm-plex-sans-arabic', 'body_font' => 'ibm-plex-sans-arabic'],
            'order' => ['promo', 'hero', 'courses', 'features', 'teachers', 'testimonials', 'categories', 'steps', 'stats', 'faq', 'cta'],
        ],
        'school' => [
            'for' => ['institution'],
            'style' => ['primary_color' => '#1E3A8A', 'secondary_color' => '#B45309', 'accent_color' => '#F59E0B', 'heading_font' => 'noto-kufi-arabic', 'body_font' => 'ibm-plex-sans-arabic'],
            'order' => ['promo', 'hero', 'stats', 'categories', 'courses', 'features', 'teachers', 'steps', 'testimonials', 'faq', 'cta'],
        ],
        'creator' => [
            'for' => ['individual'],
            'style' => ['primary_color' => '#BE185D', 'secondary_color' => '#7C3AED', 'accent_color' => '#F97316', 'heading_font' => 'cairo', 'body_font' => 'ibm-plex-sans-arabic'],
            'order' => ['promo', 'hero', 'courses', 'testimonials', 'features', 'steps', 'stats', 'categories', 'teachers', 'faq', 'cta'],
        ],
    ],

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
        'hero_max_kb' => 2048,
        'favicon_max_kb' => 512,
    ],

    // Two-factor authentication. Academy owners and Bedaya staff are sent to
    // the security page until it is on, unless switched off here. Students
    // and teachers may always turn it on themselves; it is never forced.
    'mfa' => [
        'owners' => (bool) env('M3EEN_REQUIRE_OWNER_MFA', true),
        'staff' => (bool) env('M3EEN_REQUIRE_STAFF_MFA', true),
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

    /*
    | Video. Lessons stream from Bunny Stream: the browser uploads straight to
    | Bunny over TUS with a short-lived signature from M3een, and playback
    | uses embed links signed per view (token authentication must be on in
    | the library's security settings). "fake" is for local work and tests.
    | Docs: https://bunny.net/docs/stream/token-authentication
    |       https://bunny.net/docs/stream/tus-resumable-uploads
    |       https://bunny.net/docs/stream/webhooks
    */
    'video' => [
        'provider' => env('M3EEN_VIDEO_PROVIDER', 'fake'),
        'upload_ttl_seconds' => 6 * 3600,
        'playback_ttl_seconds' => 4 * 3600,
        'bunny' => [
            'library_id' => env('BUNNY_STREAM_LIBRARY_ID'),
            'api_key' => env('BUNNY_STREAM_API_KEY'),
            // "Token authentication key" from the library's security page.
            'token_key' => env('BUNNY_STREAM_TOKEN_KEY'),
            // The library's read-only API key signs webhooks.
            'webhook_key' => env('BUNNY_STREAM_READ_ONLY_KEY'),
            'api_url' => env('BUNNY_STREAM_API_URL', 'https://video.bunnycdn.com'),
            'embed_url' => env('BUNNY_STREAM_EMBED_URL', 'https://player.mediadelivery.net/embed'),
            // The library's pull zone host (vz-xxxx.b-cdn.net), for caption files.
            'cdn_host' => env('BUNNY_STREAM_CDN_HOST'),
        ],
    ],

    // Course material uploads.
    'courses' => [
        'cover_max_kb' => 2048,
        'file_max_kb' => 50 * 1024,
        'file_mimes' => ['pdf', 'docx', 'pptx', 'xlsx', 'zip', 'png', 'jpg', 'jpeg', 'webp', 'mp3', 'txt'],
    ],

    // Files students hand in for "file" questions and assignments.
    'assessments' => [
        'answer_max_kb' => 20 * 1024,
        'answer_mimes' => ['pdf', 'docx', 'pptx', 'xlsx', 'zip', 'png', 'jpg', 'jpeg', 'webp', 'mp3', 'm4a', 'txt'],
    ],

    /*
    | Payments (phase 5). Students pay the academy through the academy's own
    | merchant account; M3een never holds the money and takes no commission
    | unless an agreement says so (commission_policy). Card data never
    | touches M3een: checkout is always on the gateway's hosted page.
    */
    'payments' => [
        'gateways' => [
            'paymob' => PaymobGateway::class,
            'fawry' => FawryGateway::class,
            'stripe' => StripeGateway::class,
            'paypal' => PayPalGateway::class,
            // InstaPay, mobile wallet or bank transfer, with a receipt that
            // academy staff approve (Phase 1).
            'manual' => ManualTransferGateway::class,
        ],
        // How long an order with a receipt waiting for review stays open.
        'manual_review_days' => (int) env('M3EEN_MANUAL_REVIEW_DAYS', 14),
        'receipt_max_kb' => 8192,
        // How long a student has to pay before an order expires (Fawry
        // outlet payments can take a while).
        'order_ttl_hours' => (int) env('M3EEN_ORDER_TTL_HOURS', 48),
        // Pending orders older than this are checked with the gateway.
        'recheck_after_minutes' => 10,
        // Webhook events that failed processing are retried this many times.
        'webhook_max_attempts' => 8,
        // Resolves the optional platform commission per order (0 by default).
        'commission_policy' => NoCommission::class,
        'paymob' => [
            'api_url' => env('M3EEN_PAYMOB_API_URL', 'https://accept.paymob.com'),
            'checkout_url' => env('M3EEN_PAYMOB_CHECKOUT_URL', 'https://eg.checkout.paymob.com'),
        ],
        'fawry' => [
            'test_url' => env('M3EEN_FAWRY_TEST_URL', 'https://atfawry.fawrystaging.com'),
            'live_url' => env('M3EEN_FAWRY_LIVE_URL', 'https://www.atfawry.com'),
        ],
        'stripe' => [
            'api_url' => env('M3EEN_STRIPE_API_URL', 'https://api.stripe.com'),
        ],
        'paypal' => [
            'test_url' => env('M3EEN_PAYPAL_TEST_URL', 'https://api-m.sandbox.paypal.com'),
            'live_url' => env('M3EEN_PAYPAL_LIVE_URL', 'https://api-m.paypal.com'),
        ],
    ],

    /*
    | Bedaya's own billing (phase 6): M3een subscriptions, add-ons and
    | enterprise invoices, paid to Bedaya's merchant account. Plans, prices,
    | limits, trial length and grace periods are rows in the database,
    | edited in the admin console; only the gateway connection is here.
    */
    'billing' => [
        // Bedaya's account with one of the providers in payments.gateways.
        // Credentials are a JSON object with the same keys an academy enters
        // for that provider (for Paymob: secret_key, public_key, api_key,
        // integration_ids). Empty: academies can only pay by bank transfer.
        'gateway' => [
            'provider' => env('M3EEN_BILLING_PROVIDER', 'paymob'),
            'mode' => env('M3EEN_BILLING_MODE', 'test'),
            'credentials' => json_decode((string) env('M3EEN_BILLING_CREDENTIALS', '{}'), true) ?: [],
            'webhook_secret' => env('M3EEN_BILLING_WEBHOOK_SECRET'),
        ],
        // Shown on unpaid invoices for academies that pay by transfer.
        'bank_transfer_instructions' => env('M3EEN_BILLING_BANK_INSTRUCTIONS'),
        // Open invoices sent to the gateway are re-checked after this long.
        'recheck_after_minutes' => 10,
    ],
    /*
    | SMS and WhatsApp (phase 8). Each academy connects its own Twilio and
    | WhatsApp Cloud API accounts; M3een-provided accounts sold as credits
    | are a later phase (message_deliveries.via = platform).
    */
    'messaging' => [
        'twilio_url' => env('M3EEN_TWILIO_URL', 'https://api.twilio.com'),
        // Egyptian SMS providers (phase 2); both unverified against real accounts.
        'cequens_url' => env('M3EEN_CEQUENS_URL', 'https://apis.cequens.com'),
        'smsmisr_url' => env('M3EEN_SMSMISR_URL', 'https://smsmisr.com/api'),
        'whatsapp_url' => env('M3EEN_WHATSAPP_URL', 'https://graph.facebook.com'),
        // Unverified default; set to the Graph API version the academy's Meta app uses.
        'whatsapp_graph_version' => env('M3EEN_WHATSAPP_GRAPH_VERSION', 'v23.0'),
        // Kinds sent by SMS or WhatsApp to members who opted in. Announcements
        // go only when the sender ticks "also send by SMS / WhatsApp".
        'types' => [
            'live_scheduled', 'live_changed', 'live_cancelled', 'live_reminder',
            'attempt_graded', 'results_released', 'payment_received', 'refund_completed',
            'receipt_rejected',
        ],
        // Egypt: no marketing SMS 21:00-09:00 Cairo time, nor on Friday and
        // Saturday. Applied to announcements sent to +20 numbers by SMS.
        'quiet_hours' => [
            'countries' => ['20'],
            'timezone' => 'Africa/Cairo',
            'start' => 9,
            'end' => 21,
            'days_off' => [5, 6],
        ],
        'default_country_code' => '20',
    ],

    /*
    | Outgoing webhooks (phase 8): signed POSTs to an academy's own HTTPS
    | endpoints. Retries back off, and an endpoint is switched off after
    | too many failures in a row.
    */
    'webhooks' => [
        'events' => ['order.paid', 'order.refunded', 'enrollment.created', 'student.joined', 'results.released'],
        'timeout_seconds' => 10,
        'backoff_minutes' => [1, 5, 30, 120, 720],
        'disable_after_failures' => 20,
        'max_endpoints' => 5,
    ],
    /*
    | AI features (phase 3). One M3een-wide Anthropic API key; academies pay
    | in credits from their plan (1 credit = US$0.01 of model cost). The
    | provider is "anthropic", "fake" (local work and tests) or "none".
    |
    | Prices are US$ per million tokens, from Anthropic's price list as of
    | 2026-11 (unverified since; check before launch). cache_write is the
    | 5-minute cache: 1.25 x input. Haiku 5.5 prices are for prompts up to
    | 100K tokens. A model missing here is priced as the default model.
    */
    'ai' => [
        'provider' => env('M3EEN_AI_PROVIDER', 'none'),
        'anthropic' => [
            'api_key' => env('M3EEN_ANTHROPIC_API_KEY'),
            'timeout_seconds' => (int) env('M3EEN_AI_TIMEOUT', 90),
        ],
        'models' => [
            'default' => env('M3EEN_AI_MODEL', 'claude-sonnet-5-5'),
            'fast' => env('M3EEN_AI_FAST_MODEL', 'claude-haiku-5-5'),
        ],
        'prices' => [
            'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
            'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01, 'cache_write' => 0.125],
            'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write' => 5.00],
        ],
        'credit_usd' => 0.01,
        // Video transcription (Bunny Transcribe AI), charged per started
        // minute of video. Draft: Bunny's price is not verified yet.
        'transcribe_credits_per_minute' => (float) env('M3EEN_AI_TRANSCRIBE_CREDITS_PER_MINUTE', 10),
    ],
];
