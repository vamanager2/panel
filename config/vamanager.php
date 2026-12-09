<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Edition
    |--------------------------------------------------------------------------
    |
    | "selfhosted": only administrators pair nodes with this Panel.
    | "cloud": any user can pair their own nodes, up to nodes.max_per_user.
    */

    'edition' => env('VAMANAGER_EDITION', 'selfhosted'),

    /*
    |--------------------------------------------------------------------------
    | Gateway
    |--------------------------------------------------------------------------
    |
    | vamanager2-gateway runs next to the Panel and holds the outbound tunnels
    | of paired nodes. The Panel reaches nodes through internal_url; the web
    | server routes /api/node/connect and /api/node-proxy/ to the gateway.
    */

    'gateway' => [
        'internal_url' => env('GATEWAY_INTERNAL_URL', 'http://127.0.0.1:8081'),
        'secret' => env('GATEWAY_SECRET'),
        // Leave empty to let nodes derive wss://<panel>/api/node/connect.
        'public_url' => env('GATEWAY_PUBLIC_URL', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare
    |--------------------------------------------------------------------------
    |
    | Turn trust_header on only when the Panel is reached through Cloudflare
    | (Tunnel or proxied DNS): the visitor IP is then read from CF-Connecting-IP
    | on requests that arrive from TRUSTED_PROXIES.
    */

    'cloudflare' => [
        'trust_header' => (bool) env('TRUST_CLOUDFLARE_HEADER', false),
    ],

    'pairing' => [
        'enabled' => (bool) env('VAMANAGER_PAIRING_ENABLED', true),
        'code_ttl' => (int) env('VAMANAGER_PAIRING_CODE_TTL', 15), // minutes
        'max_wait' => 20, // seconds a node's poll is held open
        'signature_window' => 300, // seconds of allowed clock skew
    ],

    'nodes' => [
        // Cloud edition: nodes a regular user may pair. Administrators are not limited.
        'max_per_user' => (int) env('VAMANAGER_MAX_NODES_PER_USER', 3),
    ],
];
