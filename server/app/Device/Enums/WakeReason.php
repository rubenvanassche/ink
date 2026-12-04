<?php

namespace App\Device\Enums;

enum WakeReason: string
{
    case Timer = 'timer';
    case Button = 'button';
    case Power = 'power';
}
