<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Product API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the third-party product API integration.
    |
    */

    'api' => [
        'base_url' => env('PRODUCTS_API_BASE_URL', 'https://api.vendor.example'),
        'token' => env('PRODUCTS_API_TOKEN', ''),
        'timeout' => env('PRODUCTS_API_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination Settings
    |--------------------------------------------------------------------------
    |
    | Configure pagination parameters for API requests.
    |
    */

    'pagination' => [
        'per_page' => env('PRODUCTS_API_PER_PAGE', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Configure rate limiting to prevent exceeding API quotas.
    | max_per_minute: Maximum requests allowed per minute.
    |
    */

    'rate_limit' => [
        'max_per_minute' => env('PRODUCTS_API_MAX_PER_MINUTE', 10),
        'enabled' => env('PRODUCTS_API_RATE_LIMIT_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Configure exponential backoff retry logic for failed requests.
    |
    */

    'retry' => [
        'max_attempts' => env('PRODUCTS_API_RETRY_ATTEMPTS', 3),
        'base_ms' => env('PRODUCTS_API_RETRY_BASE_MS', 1000),
        'max_ms' => env('PRODUCTS_API_RETRY_MAX_MS', 60000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    |
    | Validation rules for imported products. These can be customized
    | as needed for your business requirements.
    |
    */

    'validation' => [
        'sku' => ['required', 'string', 'max:64'],
        'name' => ['required', 'string', 'max:255'],
        'price' => ['required', 'numeric', 'min:0'],
        'currency' => ['required', 'string', 'size:3'],
        'stock' => ['required', 'integer', 'min:0'],
        'status' => ['required', 'in:active,inactive'],
        'category' => ['nullable', 'string', 'max:128'],
        'external_id' => ['nullable', 'string'],
    ],

];
