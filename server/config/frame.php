<?php

/*
 * The built in defaults. A valid `config.yaml` in the data folder replaces the keys that
 * App\DataDisk\Actions\ApplyConfigFileAction accepts; server/resources/config.example.yaml
 * explains each of them.
 */
return [
    'data_path' => rtrim(env('FAMILIEFRAME_DATA_PATH', storage_path('app/data')), '/'),

    'version' => env('FAMILIEFRAME_VERSION'),

    'keep_weeks' => 4,

    'schedule' => [
        'timezone' => 'Europe/Brussels',
        'first_hour' => 7,
        'last_hour' => 23,
        'interval_minutes' => 60,
    ],

    /*
     * Placeholders until the battery is chosen (milestone 10). The Batterij widget appears
     * below `widget_below_mv`, with a percentage on a straight line from `empty_mv` to
     * `full_mv`.
     */
    'battery' => [
        'widget_below_mv' => 3500,
        'empty_mv' => 3300,
        'full_mv' => 4150,
    ],

    'location' => [
        'latitude' => 50.8467,
        'longitude' => 4.3525,
    ],

    'weather' => [
        'entity' => null,
        'rain_entity' => null,
        'warning_entity' => null,
        'uv_entity' => null,
        'pollen' => [],
        'air_quality_entity' => null,
        'gust_entity' => null,
    ],

    'widgets' => [
        'wind' => [
            'from_beaufort' => 5,
        ],
        'uv_index' => [
            'from_index' => 6,
        ],
        'air_quality' => [
            'from_index' => 61,
        ],
    ],

    'groceries' => [
        'entity' => null,
        'minimum' => 1,
        'maximum' => 15,
    ],

    'garbage' => [
        'entity' => null,
        'days_before' => 1,
        'evening_from_hour' => 18,
        'ignore' => [],
        'names' => [],
        'default_names' => [
            'restafval' => 'Restafval',
            'huisvuil' => 'Restafval',
            'pmd' => 'PMD',
            'papier' => 'Papier en karton',
            'papier en karton' => 'Papier en karton',
            'papier & karton' => 'Papier en karton',
            'papier-karton' => 'Papier en karton',
            'gft' => 'GFT',
            'groente-, fruit- en tuinafval' => 'GFT',
            'glas' => 'Glas',
            'grofvuil' => 'Grofvuil',
            'snoeiafval' => 'Snoeiafval',
        ],
    ],

    'photos' => [
        'albums' => [],
    ],

    'calendars' => [],

    'event_rules' => [],

    'birthdays' => [],

    'contacts' => [
        'list' => null,
        'family_list' => null,
        'labels' => [],
    ],

    'wedding_day' => null,

    'date_cards' => [
        'off' => [],
        'weather' => [
            'frost_below_degrees' => 0,
            'light_rain_mm' => 5,
            'rain_mm' => 10,
            'heavy_rain_mm' => 20,
            'hot_above_degrees' => 25,
            'autumn_wind_beaufort' => 6,
        ],
    ],
];
