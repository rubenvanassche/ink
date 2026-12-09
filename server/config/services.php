<?php

return [

    'chrome' => [
        'host' => env('CHROME_HOST', '127.0.0.1'),
        'port' => (int) env('CHROME_PORT', 9222),
        'app_url' => env('CHROME_APP_URL', 'http://host.docker.internal:8000'),
        'timeout' => (int) env('CHROME_TIMEOUT', 60),
    ],

    /*
     * The calendars, the weather, the groceries and the garbage come from Home Assistant's
     * REST API with a long lived access token, made on the profile page of a Home Assistant user.
     */
    'home_assistant' => [
        'url' => env('HOME_ASSISTANT_URL'),
        'token' => env('HOME_ASSISTANT_TOKEN'),
        'timeout' => (int) env('HOME_ASSISTANT_TIMEOUT', 30),
    ],

    /*
     * The birthdays of the iCloud contacts, read over CardDAV with an Apple ID and an
     * app-specific password: ICLOUD_1_USERNAME and ICLOUD_1_APP_PASSWORD, and optionally a
     * second account in ICLOUD_2_USERNAME and ICLOUD_2_APP_PASSWORD.
     */
    'icloud' => [
        'accounts' => array_values(array_filter(
            array_map(fn (int $number) => [
                'number' => $number,
                'username' => env("ICLOUD_{$number}_USERNAME"),
                'app_password' => env("ICLOUD_{$number}_APP_PASSWORD"),
            ], [1, 2]),
            fn (array $account) => filled($account['username']) || filled($account['app_password']),
        )),
    ],

];
