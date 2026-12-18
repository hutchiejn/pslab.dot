<?php

return [
    'legacy_hash_webhook_enabled' => filter_var(
        env('TRADING_BOTS_LEGACY_HASH_WEBHOOK_ENABLED', false),
        FILTER_VALIDATE_BOOLEAN
    ),
    'trusted_proxies' => env('TRUSTED_PROXIES'),
    'tradingview' => [
        'allowed_cidrs' => array_values(array_filter(array_map(
            'trim',
            explode(
                ',',
                env(
                    'TRADINGVIEW_ALLOWED_CIDRS',
                    '52.89.214.238/32,34.212.75.30/32,54.218.53.128/32,52.32.178.7/32,127.0.0.1/32'
                )
            )
        ))),
    ],
];
