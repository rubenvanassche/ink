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
     * Photo dithering. "contrast" is the slope of the lightness S curve in the mid tones
     * (1 is none); it rolls off softly at both ends, so highlights never clip. "saturation"
     * scales Oklab chroma before colours outside the inks' gamut lose chroma at constant hue.
     * "chroma_weight" above 1 makes the ink choice care more about colour than lightness.
     */
    'dither' => [
        'contrast' => 1.15,
        'saturation' => 1.15,
        'chroma_weight' => 2.0,
    ],

];
