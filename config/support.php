<?php

return [

    'company' => env('COMPANY_NAME', 'Fernwood Goods'),

    'api_token' => env('API_TOKEN'),

    // When on, replies that only state facts from an order are sent without a person. Refunds never are.
    'auto_reply' => (bool) env('AUTO_REPLY', false),

    // Keep in step with resources/policies/returns.md. A test compares them.
    'policy' => [
        'return_days' => 30,
        'damage_days' => 60,
        'lost_after_days' => 14,
    ],

    'low_stock' => (int) env('LOW_STOCK', 5),

    'store' => env('STORE_DRIVER', 'sandbox'),

    'shopify' => [
        'domain' => env('SHOPIFY_DOMAIN'),
        'client_id' => env('SHOPIFY_CLIENT_ID'),
        'client_secret' => env('SHOPIFY_CLIENT_SECRET'),
        'version' => env('SHOPIFY_API_VERSION', '2026-10'),
        'final_sale_tag' => 'final-sale',
    ],

    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', false),
        'provider' => env('AI_PROVIDER', 'openai-compatible'),
        'model' => env('AI_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 45),

        // USD per million tokens, used for cost reporting only.
        'input_price' => (float) env('AI_INPUT_PRICE', 0),
        'output_price' => (float) env('AI_OUTPUT_PRICE', 0),
    ],

];
