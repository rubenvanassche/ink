<?php

namespace App\Frame\Data\Enums;

/*
 * The colour of a KMI warning code. The ink theme defines what each accent becomes, for
 * example code oranje as the light orange mix (frame.css).
 */
enum WidgetAccent: string
{
    case Yellow = 'yellow';
    case Orange = 'orange';
    case Red = 'red';

    public function inkFill(): string
    {
        return "var(--accent-{$this->value})";
    }
}
