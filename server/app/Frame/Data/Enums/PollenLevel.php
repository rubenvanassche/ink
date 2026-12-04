<?php

namespace App\Frame\Data\Enums;

/*
 * The pollen level as the widget words it. The thresholds per plant (grains per cubic metre)
 * come with the real pollen data.
 */
enum PollenLevel: string
{
    case Low = 'laag';
    case Moderate = 'matig';
    case High = 'hoog';
    case VeryHigh = 'zeer hoog';
}
