<?php

return [
    /*
     * The device wakes at every slot from the first hour to the last hour, in local time.
     * Milestone 3 fills these values from `config.yaml` on the data disk.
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
     * placeholders until milestone 10; milestone 3 fills them from `config.yaml`.
     */
    'battery' => [
        'cutoff_mv' => 3300,
        'plausible_min_mv' => 2500,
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
