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

    /*
     | Public game addresses (see docs/RELAY.md). Admins can override these under
     | Admin > Settings > Relay.
     */
    'relay' => [
        // Provider for newly paired nodes: playit, pangolin or direct.
        'default_provider' => env('RELAY_DEFAULT_PROVIDER', 'playit'),

        'pangolin' => [
            // Dashboard address; the node's connector connects here.
            'url' => env('PANGOLIN_URL'),
            // Integration API base, e.g. https://api.pangolin.example.com/v1
            'api_url' => env('PANGOLIN_API_URL'),
            'api_key' => env('PANGOLIN_API_KEY'),
            'org_id' => env('PANGOLIN_ORG_ID'),
            // Host name players connect to (the VPS); defaults to the dashboard host.
            'public_host' => env('PANGOLIN_PUBLIC_HOST'),
            // Optional public port range, e.g. 30000-30999, for several nodes sharing one
            // Pangolin server. Empty: the public port is the game port.
            'port_range' => env('PANGOLIN_PORT_RANGE'),
        ],

        // Optional <server>.<domain> names: an SRV record for Java and a CNAME/A record.
        'dns' => [
            'cloudflare_token' => env('RELAY_DNS_CLOUDFLARE_TOKEN'),
            'zone_id' => env('RELAY_DNS_ZONE_ID'),
            'domain' => env('RELAY_DNS_DOMAIN'),
        ],
    ],

    // Releases the Panel sends to Windows nodes that update themselves: one folder per
    // version with release.json and its installers (see NodeReleaseRepository).
    'node_releases' => [
        'path' => env('NODE_RELEASES_PATH', base_path('var/node-releases')),
    ],

    'installer' => [
        // Where install-node.sh downloads node releases (vamanager2-node binaries,
        // vamanager2-fetch-agents.sh, the systemd unit and SHA256SUMS).
        'download_base' => env('NODE_DOWNLOAD_BASE', 'https://github.com/vamanager2/wings/releases/latest/download'),
    ],
];
