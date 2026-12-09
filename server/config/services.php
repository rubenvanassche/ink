<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'chrome' => [
        'host' => env('CHROME_HOST', '127.0.0.1'),
        'port' => (int) env('CHROME_PORT', 9222),
        'app_url' => env('CHROME_APP_URL', 'http://host.docker.internal:8000'),
        'timeout' => (int) env('CHROME_TIMEOUT', 60),
    ],

    /*
     * The calendars (and later groceries, garbage and notifications) come from Home Assistant's
     * REST API with a long lived access token, made on the profile page of a Home Assistant user.
     */
    'home_assistant' => [
        'url' => env('HOME_ASSISTANT_URL'),
        'token' => env('HOME_ASSISTANT_TOKEN'),
        'timeout' => (int) env('HOME_ASSISTANT_TIMEOUT', 30),
    ],

    /*
     * The birthdays of the iCloud contacts, read over CardDAV with an Apple ID and an
     * app-specific password per account. Account 1 is ICLOUD_1_USERNAME and
     * ICLOUD_1_APP_PASSWORD, account 2 is ICLOUD_2_USERNAME and ICLOUD_2_APP_PASSWORD, and so on
     * up to 9. A number without either variable is no account.
     */
    'icloud' => [
        'timeout' => (int) env('ICLOUD_TIMEOUT', 30),
        'accounts' => array_values(array_filter(
            array_map(fn (int $number) => [
                'number' => $number,
                'username' => env("ICLOUD_{$number}_USERNAME"),
                'app_password' => env("ICLOUD_{$number}_APP_PASSWORD"),
            ], range(1, 9)),
            fn (array $account) => filled($account['username']) || filled($account['app_password']),
        )),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
