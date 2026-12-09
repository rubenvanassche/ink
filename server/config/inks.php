<?php

return [

    /*
     * Measured colour of each ink on a Spectra 6 panel. The values are the paperlesspaper
     * measurement of a 13.3 inch DKE Spectra 6 panel (DEPG1330RTE133F5HP) from 2026-11-10,
     * docs.paperlesspaper.de/panels/dke-13-3-inch: camera based, averaged over three
     * positions, checked against a Spyder Checkr 24 card. The older "spectra6" palette of
     * epdoptimize has a red that is far too dark (#62201E), which turned red into purple.
     * They are corrected with a photographed colour chart of our own panel in milestone 9.
     */
    'palette' => [
        'white' => '#C0C0C5',
        'black' => '#212A39',
        'red' => '#A3212C',
        'yellow' => '#CFBF21',
        'blue' => '#0757AD',
        'green' => '#4E6B58',
    ],

    'snap' => [
        'chroma_weight' => 4.0,

        /*
         * A smoothed edge pixel between two inks goes to the ink of the thinner shape (the
         * stroke of small text) once that ink covers this share of the pixel. 0.5 means
         * plain nearest ink. Lower values make small text bolder.
         */
        'stroke_share' => 0.35,
    ],

    /*
     * Named mixed colours of the ink theme: two inks in a fixed 4 x 4 Bayer tile, `level` of the
     * 16 pixels in the second ink. `target` is the colour we aim for, `inks` the pair we allow.
     * `php artisan ink-mixes` recomputes the best level from the palette above (and shows the
     * best pair overall); copy its levels here when the palette is corrected.
     *
     * The linear model holds well for two chromatic inks. Mixes with white or black come out
     * darker on a real panel than it predicts (the dots spread), so check those on the panel.
     */
    'mixes' => [
        'orange' => ['label' => 'oranje', 'target' => '#E8842A', 'inks' => ['red', 'yellow'], 'level' => 4],
        'light_orange' => ['label' => 'lichtoranje', 'target' => '#F5B847', 'inks' => ['red', 'yellow'], 'level' => 8],
        'pink' => ['label' => 'roze', 'target' => '#F2A0B0', 'inks' => ['white', 'red'], 'level' => 10],
        'light_blue' => ['label' => 'lichtblauw', 'target' => '#9CC3EE', 'inks' => ['white', 'blue'], 'level' => 10],
        'light_green' => ['label' => 'lichtgroen', 'target' => '#A8D5A0', 'inks' => ['yellow', 'green'], 'level' => 10],
        'brown' => ['label' => 'bruin', 'target' => '#8B5A2B', 'inks' => ['red', 'green'], 'level' => 8],
        'grey' => ['label' => 'grijs', 'target' => '#A6A096', 'inks' => ['white', 'black'], 'level' => 10],
        'light_grey' => ['label' => 'lichtgrijs', 'target' => '#CFC9BD', 'inks' => ['white', 'black'], 'level' => 6],
        'dark_grey' => ['label' => 'donkergrijs', 'target' => '#6B665E', 'inks' => ['white', 'black'], 'level' => 14],
        'blue_checker' => ['label' => 'blauw ruitje', 'target' => '#BCCAF0', 'inks' => ['white', 'blue'], 'level' => 8],
        'sky' => ['label' => 'hemelsblauw', 'target' => '#6FA0E8', 'inks' => ['blue', 'white'], 'level' => 4],
        'violet' => ['label' => 'violet', 'target' => '#8B3FC4', 'inks' => ['red', 'blue'], 'level' => 10],
    ],

    /*
     * Photo dithering, see docs/ARCHITECTURE.md section 6.
     *
     * "contrast" is the slope of the lightness S curve in the mid tones (1 is none); it rolls
     * off softly at both ends, so highlights never clip. "saturation" scales Oklab chroma
     * before colours outside the inks' gamut lose chroma at constant hue.
     *
     * "midtone_lift" is the Oklab lightness added at lightness 2/3, less towards black and
     * white. It brings skin up to where white, red and yellow ink mix it without dark dots.
     * Colours that already use a large share of the chroma the inks reach at their hue (their
     * "cusp") are not lifted, because a lighter red or green is only a paler one: the full lift
     * below "lift_full_below_cusp_share", none above "lift_none_above_cusp_share".
     *
     * A coloured ink whose hue lies more than "opposite_hue_angle" degrees from the hue of the
     * target is left out of its mix when the other inks can mix it (no green dots in skin, no
     * red dots in a meadow). Targets with less chroma than "opposed_ink_minimum_chroma" have no
     * reliable hue and may use every ink.
     *
     * "chroma_weight" above 1 makes the ink choice per pixel care more about colour than
     * lightness.
     */
    'dither' => [
        'contrast' => 1.15,
        'saturation' => 1.15,
        'midtone_lift' => 0.2,
        'lift_full_below_cusp_share' => 0.6,
        'lift_none_above_cusp_share' => 1.2,
        'opposite_hue_angle' => 90,
        'opposed_ink_minimum_chroma' => 0.02,
        'chroma_weight' => 2.0,

        /*
         * Options of the photo tunings below, all off here. See docs/ARCHITECTURE.md section 6,
         * "Photo tunings".
         *
         * "white_balance" moves the average of the light, nearly grey parts outside the faces
         * this share of the way towards grey (0 is off), by at most "white_balance_max_shift"
         * of Oklab chroma. With "white_balance_keeps_skin" colours of skin hue keep their colour.
         * "shadow_chroma" fades colour out between two Oklab lightness values of the photo
         * (null is off). "opposed_hue_from_grey" measures a colour's hue for the opposed ink
         * rule from the panel grey instead of from Oklab neutral. "sharpen" is the share of an
         * unsharp mask over a blur of "sharpen_blur_passes" 3 x 3 Gaussian passes (0 is off).
         * "error_kept" is the share of the error passed on to the neighbours (1 is all of it),
         * except for wanted colours whose Oklab lightness lies between the "full_error_between"
         * values, which pass on all of it (the black ink has lightness 0.35, the white ink 1).
         */
        'white_balance' => 0.0,
        'white_balance_max_shift' => 0.02,
        'white_balance_keeps_skin' => false,
        'shadow_chroma' => null,
        'opposed_hue_from_grey' => false,
        'sharpen' => 0.0,
        'sharpen_blur_passes' => 2,
        'error_kept' => 1.0,
        'full_error_between' => [0.0, 1.0],
    ],

    /*
     * Photo tunings: dither settings that differ from "dither" above, chosen with the ink
     * theme option "photo_tuning" (config/frame.php). "careful" is the default since December
     * 2026; "plain" is "dither" alone, "stronger" an option to compare. Measured on 12 album
     * photos and 11 sample photos, see docs/ARCHITECTURE.md section 6.
     *
     * "careful" calms dark areas (colour fades out below lightness 0.4, the ink choice there
     * follows the colour's own hue, dark areas pass on 70 percent of the error) and takes 40
     * percent of a warm or cold cast out of grey walls, at most 0.02 of chroma, without
     * touching skin.
     *
     * "stronger" does the same a step further (colour fades out below 0.5, 60 percent of the
     * error, 70 percent of a cast, at most 0.03) and sharpens before the dots.
     */
    'dither_tunings' => [
        'careful' => [
            'shadow_chroma' => [0.15, 0.40],
            'opposed_hue_from_grey' => true,
            'error_kept' => 0.7,
            'full_error_between' => [0.55, 1.0],
            'white_balance' => 0.4,
            'white_balance_max_shift' => 0.02,
            'white_balance_keeps_skin' => true,
        ],
        'stronger' => [
            'shadow_chroma' => [0.2, 0.5],
            'opposed_hue_from_grey' => true,
            'error_kept' => 0.6,
            'full_error_between' => [0.55, 1.0],
            'white_balance' => 0.7,
            'white_balance_max_shift' => 0.03,
            'white_balance_keeps_skin' => true,
            'sharpen' => 0.6,
            'sharpen_blur_passes' => 3,
        ],
    ],

];
