<?php

return [
    'background_enabled' => env('MANUAL_COIN_DEMO_BACKGROUND_ENABLED', false),
    'demo_enabled' => env('MANUAL_COIN_DEMO_EXECUTION_ENABLED', false),
    'operator_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('MANUAL_COIN_DEMO_OPERATOR_IDS', ''))))),
    // Separate keys created in the exchange DEMO account are mandatory.
    'account_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('MANUAL_COIN_DEMO_ACCOUNT_IDS', ''))))),
];
