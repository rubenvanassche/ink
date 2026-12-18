<?php

namespace App\Frame\Data\Enums;

enum CalendarColor: string
{
    case Black = 'black';
    case Blue = 'blue';
    case Red = 'red';
    case Green = 'green';
    case Purple = 'purple';

    /*
     * `config.yaml` names a calendar colour after what the frame draws. The design's purple has
     * no ink: the ink theme draws it as yellow with a black edge, so there it is `yellow`.
     */
    public static function fromInkName(string $name): self
    {
        return $name === 'yellow' ? self::Purple : self::from($name);
    }

    public function inkName(): string
    {
        return $this === self::Purple ? 'yellow' : $this->value;
    }

    /** @return array<int, string> */
    public static function inkNames(): array
    {
        return ['black', 'blue', 'red', 'green', 'yellow'];
    }
}
