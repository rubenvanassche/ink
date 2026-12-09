<?php

return [
    /*
     * The data disk holds everything that must survive a new image: `config.yaml`,
     * `database.sqlite`, `photos/` and `frames/`. The database and the frames disk derive
     * their paths from the same variable in config/database.php and config/filesystems.php.
     */
    'data_path' => rtrim(env('FAMILIEFRAME_DATA_PATH', storage_path('app/data')), '/'),

    /*
     * The image sets this to the git commit it was built from.
     */
    'version' => env('FAMILIEFRAME_VERSION'),

    /*
     * The schedule, battery and storage values below are the built in defaults. A valid
     * `config.yaml` replaces them at the start of every request and every command, see
     * App\DataDisk\ConfigFileSchema for the keys it accepts.
     *
     * The device wakes at every slot from the first hour to the last hour, in local time.
     */
    'schedule' => [
        'timezone' => 'Europe/Brussels',
        'first_hour' => 7,
        'last_hour' => 23,
        'interval_minutes' => 60,
    ],

    /*
     * Below `cutoff_mv` the device does not paint, and the server asks it to sleep 24 hours.
     * A reading under `plausible_min_mv` is broken and ignored. Both must equal
     * BATTERY_CUTOFF_MV and BATTERY_PLAUSIBLE_MIN_MV in firmware/include/hardware.h. Both are
     * placeholders until milestone 10.
     */
    'battery' => [
        'cutoff_mv' => 3300,
        'plausible_min_mv' => 2500,
        'widget_below_mv' => 3500,
        'full_mv' => 4150,
    ],

    /*
     * The place of the house, for sunrise, sunset and daylight. The default is the centre of
     * Brussels.
     */
    'location' => [
        'latitude' => 50.8467,
        'longitude' => 4.3525,
    ],

    /*
     * The weather comes from Home Assistant (App\HomeAssistant\HomeAssistantWeather).
     *
     * - `entity`: the weather entity with the current weather and the hourly and daily forecast.
     * - `rain_entity`: a weather entity of the irm_kmi integration, for the rain radar of the
     *   next hours (its `irm_kmi.get_forecasts_radar` service).
     * - `warning_entity`: the warning binary sensor of the irm_kmi integration.
     * - `uv_entity`: a weather entity whose hourly forecast has a UV index, or a sensor with the
     *   UV index now.
     * - `pollen`: a pollen sensor of the irm_kmi integration per plant: `plant` and `entity`.
     * - `air_quality_entity`: a sensor with an air quality index, such as the one of the
     *   OpenWeatherMap integration in mode `air_pollution`, on the scale `air_quality_scale`
     *   (`openweathermap`, 1 to 5, or `european`, the European Air Quality Index).
     * - `gust_entity`: a sensor with the wind gust now, such as the one of the OpenWeatherMap
     *   integration in mode `current`, or a weather entity with `wind_gust_speed`.
     * - `max_age_minutes`: older weather counts as no weather.
     */
    'weather' => [
        'entity' => null,
        'rain_entity' => null,
        'warning_entity' => null,
        'uv_entity' => null,
        'pollen' => [],
        'air_quality_entity' => null,
        'air_quality_scale' => 'openweathermap',
        'gust_entity' => null,
        'max_age_minutes' => 180,
    ],

    /*
     * When a widget appears in the band (docs/ARCHITECTURE.md section 10).
     */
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
        'pollen' => [
            'from_level' => 'hoog',
        ],
        'tomorrow' => [
            'from_hour' => 17,
        ],
        'rain' => [
            'minimum_mm_per_hour' => 0.1,
            'bar_minutes' => 10,
        ],
    ],

    /*
     * The shopping list (App\HomeAssistant\HomeAssistantGroceries), a to-do entity of Home
     * Assistant such as the Bring! list. Boodschappen appears from `minimum` up to `maximum`
     * open items: a short list scores higher than a long one, because a long list means the
     * trip is planned and a short one holds what the shop did not have. Older than
     * `max_age_minutes` counts as no list.
     */
    'groceries' => [
        'entity' => null,
        'minimum' => 1,
        'maximum' => 15,
        'max_age_minutes' => 90,
    ],

    /*
     * The garbage collections (App\HomeAssistant\HomeAssistantGarbage), from a calendar entity
     * of Home Assistant with one all day event per waste type and collection day.
     *
     * - `days_before`: Afval appears this many days before a collection (1: the day before).
     * - `evening_from_hour`: from this hour the day before, its score rises.
     * - `ignore`: waste types (as Home Assistant names them) that never show.
     * - `names`: the name the frame shows per waste type of Home Assistant, on top of
     *   `default_names`. Both are compared without regard to case; a type without a name
     *   shows as Home Assistant names it.
     * - `max_age_minutes`: older collections count as none.
     */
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
        'max_age_minutes' => 2880,
    ],

    /*
     * Notifications through Home Assistant (App\Alerts). `service` is a notify service such as
     * notify.mobile_app_telefoon; without it nothing is ever sent, so a development machine
     * never notifies anyone. A device that has not called in for `silent_after_minutes` of the
     * schedule's hours, and a battery below `battery.widget_below_mv`, each notify once.
     */
    'notifications' => [
        'service' => null,
        'silent_after_minutes' => 180,
    ],

    /*
     * The photos at the top of the frame (App\Photos). `albums` lists the public links of iCloud
     * shared albums; `sync-photos` mirrors them to `photos/` on the data disk every night. An
     * empty list means no sync, and the frame shows the sample photos.
     */
    'photos' => [
        'albums' => [],
    ],

    /*
     * `prune-data-disk` deletes device frames, device log rows and unused dithered photos
     * older than this.
     */
    'storage' => [
        'keep_weeks' => 4,
    ],

    /*
     * The calendars on the frame, in the order of the footer legend. Each is a Home Assistant
     * calendar entity with a label and an ink: `entity`, `label`, `colour`.
     */
    'calendars' => [],

    /*
     * Rules on event titles, the first match wins: `match` plus one of `hide`, `name` or `icon`.
     */
    'event_rules' => [],

    /*
     * Birthdays shown with the small cake: `name` and `date` (`1950-01-20`, or `01-20`).
     * `family: true` marks someone who lives in the house: that day also gets the
     * "Verjaardag in huis" date card.
     */
    'birthdays' => [],

    /*
     * The birthdays of the iCloud contacts (App\Contacts\ICloudContacts), next to `birthdays`.
     *
     * - `list`: the name of the list (a group in Contacts) whose members show with the cake.
     * - `family_list`: the name of the list of the people who live in the house: they show
     *   with the cake and get the "Verjaardag in huis" date card.
     * - `labels`: another name for a contact than its first name: `contact` (the full name as
     *   Contacts shows it) and `label`.
     */
    'contacts' => [
        'list' => null,
        'family_list' => null,
        'labels' => [],
    ],

    /*
     * The wedding day of the house for the "Trouwdag" date card (`2012-09-11`, or `09-11`).
     */
    'wedding_day' => null,

    /*
     * Changes to the date card rules of App\Frame\DateCards\DateCardRules.
     *
     * - `off`: cards that never show, by name (`halloween`).
     * - `moved`: the races and carnival Sunday in a year where the real date differs from
     *   the calculation: `card` and `date`.
     * - `forced`: a card on a date whatever else applies: `card` and `date`.
     * - `weather`: when a weather card applies. The rain amounts are a proposal.
     */
    'date_cards' => [
        'off' => [],
        'moved' => [],
        'forced' => [],
        'weather' => [
            'frost_below_degrees' => 0,
            'light_rain_mm' => 5,
            'rain_mm' => 10,
            'heavy_rain_mm' => 20,
            'hot_above_degrees' => 25,
            'autumn_wind_beaufort' => 6,
        ],
    ],

    'ink_theme' => [
        'options' => [
            'grid' => [
                'label' => 'Calendar grid lines',
                'default' => 'solid',
                'choices' => [
                    'solid' => 'Thin black line',
                    'dotted' => 'Dotted black line',
                    'none' => 'No line',
                ],
                'preview' => ['scenario' => '2027-02-07_1000_gewone-dag', 'crop' => [44, 830, 480, 260]],
            ],
            'weekend' => [
                'label' => 'Weekend tint',
                'default' => 'dots_dense',
                'choices' => [
                    'none' => 'No tint',
                    'dots' => 'Sparse dot pattern, text on a white backing',
                    'dots_dense' => 'Denser dot pattern, text on a white backing',
                    'header' => 'Marked weekday header only',
                ],
                'preview' => ['scenario' => '2027-02-07_1000_gewone-dag', 'crop' => [680, 805, 476, 560]],
            ],
            'past' => [
                'label' => 'Past day numbers',
                'default' => 'pattern',
                'choices' => [
                    'outline' => 'Outlined numbers',
                    'pattern' => 'Fine black and white pattern',
                    'small' => 'Smaller black numbers',
                ],
                'preview' => ['scenario' => '2027-02-07_1000_gewone-dag', 'crop' => [44, 836, 794, 60]],
            ],
            'birthday' => [
                'label' => 'Birthday name and cake icon',
                'default' => 'black',
                'choices' => [
                    'black' => 'Black',
                    'icon_pattern' => 'Black name, pattern for the icon only',
                ],
                'preview' => ['scenario' => '2027-02-07_1000_gewone-dag', 'crop' => [500, 1079, 220, 50]],
            ],
            'broom' => [
                'label' => 'Cleaning icon position',
                'default' => 'right',
                'choices' => [
                    'right' => 'Far right of the cell, as designed',
                    'number' => 'Next to the day number',
                ],
                'preview' => ['scenario' => '2027-02-07_1000_gewone-dag', 'crop' => [362, 841, 318, 60]],
            ],
            'photo_tuning' => [
                'label' => 'Photo tuning (compare all photos on /preview/photos)',
                'default' => 'careful',
                'choices' => [
                    'plain' => 'Plain: the dithering before the tunings',
                    'careful' => 'Careful: calm shadows, 40 percent white balance',
                    'stronger' => 'Stronger: calmer shadows, 70 percent white balance, sharpened',
                ],
                'preview' => [
                    'scenario' => '2027-02-07_1000_gewone-dag',
                    'crop' => [0, 0, 1200, 580],
                    'zoom' => 1,
                    'frames' => ['2026-12-24_1600_kerstavond', '2027-01-14_0700_sneeuw'],
                ],
            ],
        ],
    ],
];
