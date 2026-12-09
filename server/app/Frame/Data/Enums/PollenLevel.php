<?php

namespace App\Frame\Data\Enums;

/*
 * The pollen level as the widget words it. The KMI gives a level per plant as a colour of its
 * own scale (App\HomeAssistant\HomeAssistantWeather), so there are no thresholds per plant.
 */
enum PollenLevel: string
{
    case Low = 'laag';
    case Moderate = 'matig';
    case High = 'hoog';
    case VeryHigh = 'zeer hoog';
}
