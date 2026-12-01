<?php

return [
    'gtm_id' => env('STOREFRONT_GTM_ID'),
    'gtm_secondary_id' => env('STOREFRONT_GTM_SECONDARY_ID'),
    'ga4_measurement_id' => env('STOREFRONT_GA4_MEASUREMENT_ID'),
    'meta_pixel_id' => env('STOREFRONT_META_PIXEL_ID'),
    'meta_capi_access_token' => env('STOREFRONT_META_CAPI_ACCESS_TOKEN'),
    'meta_capi_test_event_code' => env('STOREFRONT_META_CAPI_TEST_EVENT_CODE'),
    'meta_capi_api_version' => env('STOREFRONT_META_CAPI_API_VERSION', 'v21.0'),
    'clarity_project_id' => env('STOREFRONT_CLARITY_PROJECT_ID'),

    'attribution_enabled' => env('STOREFRONT_ATTRIBUTION_ENABLED', false),
    'session_minutes' => 30,
    'touch_days' => 30,
    'ai_sources' => [
        'chatgpt' => ['hosts' => ['chatgpt.com', 'chat.openai.com'], 'aliases' => ['chatgpt', 'chatgpt.com', 'openai']],
        'perplexity' => ['hosts' => ['perplexity.ai'], 'aliases' => ['perplexity', 'perplexity.ai']],
        'claude' => ['hosts' => ['claude.ai'], 'aliases' => ['claude', 'claude.ai']],
        'gemini' => ['hosts' => ['gemini.google.com'], 'aliases' => ['gemini', 'gemini.google.com']],
        'copilot' => ['hosts' => ['copilot.microsoft.com'], 'aliases' => ['copilot', 'copilot.microsoft.com']],
    ],
];
