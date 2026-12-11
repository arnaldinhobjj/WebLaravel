<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | When Fort Vale runs behind a load balancer, reverse proxy or CDN, every
    | request seems to come from that proxy's address. List the proxies here
    | (comma-separated IP addresses or CIDR ranges, or * for whichever proxy
    | is calling) so that the X-Forwarded-For header is believed and each
    | person's own address is used, for example by the per-address sign-in
    | limit. Leave it empty when nothing sits in front of the app: then the
    | header is ignored, except on Laravel Cloud, Forge and Vapor, where
    | Laravel trusts their proxies by itself. Read by Laravel's TrustProxies
    | middleware on every request.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
