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
     * - `max_age_minutes`: older weather counts as no weather.
     */
    'weather' => [
        'entity' => null,
        'rain_entity' => null,
        'warning_entity' => null,
        'uv_entity' => null,
        'pollen' => [],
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
        ],
    ],
];
