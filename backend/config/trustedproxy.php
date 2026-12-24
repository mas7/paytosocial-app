<?php

return [
    /*
     * Proxies whose X-Forwarded-* headers are believed: a comma-separated list of IPs or CIDRs, or
     * "*" for whatever forwards the request (only when nothing else can reach the app directly).
     * Behind a proxy that ends HTTPS, this is what makes generated links https.
     */
    'proxies' => env('TRUSTED_PROXIES'),
];
