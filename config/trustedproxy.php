<?php

/*
| Proxies whose X-Forwarded-* headers are believed (phase 9, SEC-04).
|
| The standard deployment (docs/deployment.md) needs none: nginx takes the
| visitor address from CF-Connecting-IP (Cloudflare's ranges only), hands
| it to PHP-FPM as REMOTE_ADDR, sets HTTPS and drops X-Forwarded-* headers.
| Set this only if an HTTP proxy is ever put between nginx and the app
| (e.g. a load balancer); otherwise every visitor would share the proxy's
| address, so per-IP rate limits would lock everyone out together and the
| audit log would record the wrong address.
|
| Comma-separated addresses or CIDR ranges; "*" trusts the calling address
| (only safe when nothing but the proxy can reach PHP-FPM). Empty: no proxy.
*/
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
