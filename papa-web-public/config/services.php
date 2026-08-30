<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'rule_engine' => [
        'url' => env('RULE_ENGINE_URL', 'http://localhost:8081'),
        'internal_token' => env('RULE_ENGINE_INTERNAL_TOKEN'),
        'connect_timeout_seconds' => (int) env('RULE_ENGINE_CONNECT_TIMEOUT_SECONDS', 2),
        'timeout_seconds' => (int) env('RULE_ENGINE_TIMEOUT_SECONDS', 10),
        'replay_timeout_seconds' => (int) env('RULE_ENGINE_REPLAY_TIMEOUT_SECONDS', 45),
    ],

];
