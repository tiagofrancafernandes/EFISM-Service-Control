<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'http://localhost:3000',
        'http://localhost:8000',
        'http://127.0.0.1:3000',
        'http://127.0.0.1:8000',
        // Production
        'https://efism.com.br',
        'https://admin.efism.com.br',
        'https://api.efism.com.br',
        'https://site.efism.com.br',
        'https://web.efism.com.br',
        'https://mobile.efism.com.br',
        'https://faq.efism.com.br',
        // Homologation
        'https://hml.efism.com.br',
        'https://admin-hml.efism.com.br',
        'https://api-hml.efism.com.br',
        'https://site-hml.efism.com.br',
        'https://web-hml.efism.com.br',
        'https://mobile-hml.efism.com.br',
        'https://faq-hml.efism.com.br',
        // Local
        'http://local.efism.com.br',
        'https://local.efism.com.br',
        'http://admin-local.efism.com.br',
        'https://admin-local.efism.com.br',
        'http://api-local.efism.com.br',
        'https://api-local.efism.com.br',
        'http://site-local.efism.com.br',
        'https://site-local.efism.com.br',
        'http://web-local.efism.com.br',
        'https://web-local.efism.com.br',
        'http://mobile-local.efism.com.br',
        'https://mobile-local.efism.com.br',
        'http://faq-local.efism.com.br',
        'https://faq-local.efism.com.br',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
