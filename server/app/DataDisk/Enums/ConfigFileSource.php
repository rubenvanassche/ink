<?php

namespace App\DataDisk\Enums;

enum ConfigFileSource: string
{
    case File = 'file';
    case LastValidCopy = 'last_valid_copy';
    case Defaults = 'defaults';
}
