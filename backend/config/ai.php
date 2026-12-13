<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Service Enabled
    |--------------------------------------------------------------------------
    |
    | Global switch to toggle AI enhancements across the application.
    |
    */

    'enabled' => env('AI_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider
    |--------------------------------------------------------------------------
    |
    | The default model provider adapter used to generate text enhancements.
    | Supported providers: "gemini", "openai", "mock"
    |
    */

    'default' => env('AI_PROVIDER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Model Provider Adapters
    |--------------------------------------------------------------------------
    |
    | Configuration options for each supported AI model provider.
    |
    */

    'providers' => [

        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL'),
            'base_url' => env('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'timeout' => (int) env('AI_REQUEST_TIMEOUT', 20),
        ],

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL'),
            'base_url' => env('OPENAI_API_URL', 'https://api.openai.com/v1'),
            'timeout' => (int) env('AI_REQUEST_TIMEOUT', 20),
        ],

        'mock' => [
            'prefix' => '[Enhanced Draft]: ',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Generation Defaults
    |--------------------------------------------------------------------------
    |
    | Default generation hyperparameters for consistent, factual output.
    |
    */

    'defaults' => [
        'temperature' => (float) env('AI_TEMPERATURE', 0.3),
        'max_tokens' => (int) env('AI_MAX_TOKENS', 1024),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Maximum number of enhancement requests per user per minute.
    |
    */

    'rate_limit' => [
        'max_attempts' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 20),
    ],

];
