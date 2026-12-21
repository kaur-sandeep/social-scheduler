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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-0'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'openai/gpt-4o-mini'),
    ],

    'shopify' => [
        'enabled' => (bool) env('SHOPIFY_ENABLED', false),
        'store_domain' => env('SHOPIFY_STORE_DOMAIN'),
        'client_id' => env('SHOPIFY_CLIENT_ID'),
        'client_secret' => env('SHOPIFY_CLIENT_SECRET'),
        'api_version' => env('SHOPIFY_API_VERSION', '2026-10'),
        'timezone' => env('SHOPIFY_TIMEZONE', 'America/Belize'),
    ],

    'kotina' => [
        'enabled' => (bool) env('KOTINA_ENABLED', false),
        'sales_report_url' => env('KOTINA_SALES_REPORT_URL', 'https://api.kotina.com/apigateway/OwnerezProperty/GetTodaySalesReport'),
        'user_id' => env('KOTINA_USER_ID'),
        'company_id' => env('KOTINA_COMPANY_ID'),
    ],

    'app_downloads' => [
        'google_play' => [
            'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'com.kotinarewards.app'),
            'service_account_json' => env('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON'),
            'bucket' => env('GOOGLE_PLAY_REPORT_BUCKET', 'pubsite_prod_6447689077323323029'),
        ],
        'app_store' => [
            'issuer_id' => env('APP_STORE_CONNECT_ISSUER_ID'),
            'key_id' => env('APP_STORE_CONNECT_KEY_ID'),
            'private_key_path' => env('APP_STORE_CONNECT_PRIVATE_KEY_PATH'),
            'app_id' => env('APP_STORE_CONNECT_APP_ID'),
        ],
    ],

    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION'),
        'test_recipient' => env('WHATSAPP_TEST_RECIPIENT'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'app_secret' => env('META_APP_SECRET'),
        'test_template_name' => env('WHATSAPP_TEST_TEMPLATE_NAME'),
        'test_template_language' => env('WHATSAPP_TEST_TEMPLATE_LANGUAGE', 'en_US'),
    ],

    'textbee' => [
        'enabled' => (bool) env('TEXTBEE_ENABLED', false),
        'api_key' => env('TEXTBEE_API_KEY'),
        'recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('TEXTBEE_RECIPIENTS', ''))))),
        'timeout' => (int) env('TEXTBEE_TIMEOUT', 30),
    ],

];
