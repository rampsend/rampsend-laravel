<?php

return [
    // Your API key (Developers → API keys). Keep it in .env, never in code.
    'api_key' => env('RAMPSEND_API_KEY'),

    // Leave null for the default. Only https is accepted (http only for localhost).
    'base_url' => env('RAMPSEND_BASE_URL'),

    'timeout' => (float) env('RAMPSEND_TIMEOUT', 30),

    'max_retries' => (int) env('RAMPSEND_MAX_RETRIES', 2),

    'webhook' => [
        // The endpoint's signing secret (whsec_…), used by the rampsend.webhook middleware.
        'secret' => env('RAMPSEND_WEBHOOK_SECRET'),

        // Seconds a delivery's timestamp may differ from now.
        'tolerance' => (int) env('RAMPSEND_WEBHOOK_TOLERANCE', 300),
    ],
];
