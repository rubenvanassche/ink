<?php

return [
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
            'purple' => [
                'label' => 'Tweelingenstraat calendar colour',
                'default' => 'yellow_outline',
                'choices' => [
                    'yellow_outline' => 'Yellow with a black outline',
                    'striped' => 'Red and blue stripes',
                    'hollow' => 'Hollow, black outline',
                    'checker' => 'Red and blue checker (mixes to purple)',
                    'checker_blue' => 'Blue and white checker (light blue)',
                    'hatch' => 'Diagonal black hatch on white',
                ],
                'preview' => ['scenario' => 'sample-tweelingenstraat', 'crop' => [44, 1437, 640, 160]],
            ],
            'card_light' => [
                'label' => 'Light colours on the black date card',
                'default' => 'blue_checker',
                'choices' => [
                    'white' => 'White',
                    'yellow' => 'Yellow',
                    'blue' => 'Blue',
                    'blue_checker' => 'Blue and white checker (light blue)',
                ],
                'preview' => ['scenario' => 'catalogue', 'crops' => [[540, 212, 200, 196], [1020, 564, 200, 196], [300, 1584, 200, 196]]],
            ],
            'rain_bars' => [
                'label' => 'Rain bars without rain',
                'default' => 'pattern',
                'choices' => [
                    'outline' => 'Outlined bars',
                    'pattern' => 'Pattern',
                ],
                'preview' => ['scenario' => '2027-10-25_1700_halloween-afval', 'crop' => [488, 598, 212, 192]],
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
            'pumpkins' => [
                'label' => 'Halloween pumpkins on the date card',
                'default' => 'yellow',
                'choices' => [
                    'yellow' => 'Yellow, as designed',
                    'orange' => 'Orange mix (red and yellow)',
                    'light_orange' => 'Light orange mix (red and yellow checker)',
                ],
                'preview' => ['scenario' => '2027-10-25_1700_halloween-afval', 'crop' => [44, 598, 200, 192]],
            ],
            'accents' => [
                'label' => 'Colour accents in widgets',
                'default' => 'none',
                'choices' => [
                    'none' => 'None, black only',
                    'colour' => 'Blue rain bars, waste and warning colours',
                ],
                'preview' => ['scenario' => 'sample-accents', 'crop' => [260, 598, 896, 192]],
            ],
        ],
    ],
];
