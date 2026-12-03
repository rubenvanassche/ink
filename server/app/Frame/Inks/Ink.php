<?php

namespace App\Frame\Inks;

use ValueError;

enum Ink
{
    case White;
    case Black;
    case Red;
    case Yellow;
    case Blue;
    case Green;

    public static function fromIndex(int $index): self
    {
        return self::cases()[$index] ?? throw new ValueError("No ink has index {$index}.");
    }

    public static function fromConfigKey(string $key): self
    {
        foreach (self::cases() as $ink) {
            if ($ink->configKey() === $key) {
                return $ink;
            }
        }

        throw new ValueError("No ink is called `{$key}`.");
    }

    public function index(): int
    {
        return match ($this) {
            self::White => 0,
            self::Black => 1,
            self::Red => 2,
            self::Yellow => 3,
            self::Blue => 4,
            self::Green => 5,
        };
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
