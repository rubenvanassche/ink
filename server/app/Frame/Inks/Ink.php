<?php

namespace App\Frame\Inks;

use ValueError;

/* The value is the index of the ink in an InkMap and a palette, `code()` its nibble on the panel. */
enum Ink: int
{
    case White = 0;
    case Black = 1;
    case Red = 2;
    case Yellow = 3;
    case Blue = 4;
    case Green = 5;

    public static function fromConfigKey(string $key): self
    {
        foreach (self::cases() as $ink) {
            if ($ink->configKey() === $key) {
                return $ink;
            }
        }

        throw new ValueError("No ink is called `{$key}`.");
    }

    public function code(): int
    {
        return match ($this) {
            self::White => 0x0,
            self::Black => 0xF,
            self::Red => 0x6,
            self::Yellow => 0xB,
            self::Blue => 0xD,
            self::Green => 0x2,
        };
    }

    public function canonicalColour(): string
    {
        return match ($this) {
            self::White => '#FFFFFF',
            self::Black => '#000000',
            self::Red => '#FF0000',
            self::Yellow => '#FFFF00',
            self::Blue => '#0000FF',
            self::Green => '#00FF00',
        };
    }

    public function configKey(): string
    {
        return strtolower($this->name);
    }
}
