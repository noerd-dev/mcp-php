<?php

declare(strict_types=1);

return [

    /*
     | Whether the installation offers MCP at all. Off, every route of the
     | module answers 404; the access log and the connected clients stay stored.
     */
    'enabled' => env('NOERD_MCP_ENABLED', true),

    /*
     | The access log: tool arguments of more bytes are stored cut, and
     | `noerd-mcp:prune-requests` deletes rows older than the retention.
     */
    'log' => [
        'max_argument_bytes' => 4000,
        'retention_days' => 90,
    ],

    /*
     | OAuth discovery and dynamic client registration. The registration route
     | is public by specification, so it is rate limited, and a client may only
     | register a redirect URI below one of `redirect_domains`.
     |
     | A connection renews itself, but ends once the person has not signed in to
     | the application for `max_days_since_sign_in` days (null = no limit). It is
     | how a person blocked only at the single sign-on loses their assistants.
     */
    'oauth' => [
        'throttle' => '10,1',
        'redirect_domains' => [
            'https://claude.ai',
            'https://claude.com',
            'https://chatgpt.com',
            'http://localhost',
            'http://127.0.0.1',
        ],
        'access_token_minutes' => 60,
        'refresh_token_days' => 30,
        'max_days_since_sign_in' => 30,
    ],

    /*
     | Requests per minute to `/mcp`: of one token, and of one IP address, which
     | all people of a hosted assistant share.
     */
    'endpoint' => [
        'rate_limit' => 300,
        'rate_limit_per_ip' => 3000,
    ],

];
