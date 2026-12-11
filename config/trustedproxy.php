<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Read by Illuminate\Http\Middleware\TrustProxies. Comma separated IPs/CIDRs,
    | or "*" to trust any proxy that connects directly to the application. The
    | app sits behind nginx and Nginx Proxy Manager, which terminate HTTPS.
    |
    */
    'proxies' => env('TRUSTED_PROXIES') === '*'
        ? '*'
        : array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))),
];
