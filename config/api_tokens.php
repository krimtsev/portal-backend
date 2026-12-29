<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Токены внешних порталов (Bearer)
    |--------------------------------------------------------------------------
    */
    'tokens' => array_filter(
        [
            env('PUBLIC_PARTNER_TOKEN') => [
                'portal'    => 'partner',
                'abilities' => ['partner.read'],
            ],
            env('EXTERNAL_SERVICE_TOKEN') => [
                'portal'    => 'external',
                'abilities' => ['external.access'],
            ],
        ],
        static fn ($key) => is_string($key) && $key !== '',
        ARRAY_FILTER_USE_KEY,
    ),

    /*
    |--------------------------------------------------------------------------
    | Срок жизни токена пользователя внешнего сервиса (в минутах)
    |--------------------------------------------------------------------------
    */
    'user_token_ttl' => (int) env('EXTERNAL_TOKEN_TTL', 1440),
];
