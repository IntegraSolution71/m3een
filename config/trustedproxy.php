<?php

/*
| Proxies whose X-Forwarded-* headers are believed (phase 9, SEC-04).
|
| In production the app sits behind Cloudflare and the nginx container.
| nginx replaces X-Forwarded-For with the visitor address it takes from
| CF-Connecting-IP (only for Cloudflare's own ranges), so the app trusts
| nginx alone: the Docker network range, e.g. 172.16.0.0/12. Without this,
| every visitor shares nginx's address, so per-IP rate limits (sign-in,
| password reset) lock everyone out together, the audit log records the
| wrong address and HTTPS is not detected.
|
| Comma-separated addresses or CIDR ranges; "*" trusts the calling address
| (only safe when nothing but the proxy can reach PHP-FPM). Empty: no proxy.
*/
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
