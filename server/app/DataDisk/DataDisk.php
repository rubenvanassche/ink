<?php

namespace App\DataDisk;

class DataDisk
{
    public function __construct(public string $root) {}

    public static function fromConfig(): self
    {
        return new self(config('frame.data_path'));
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->root : "{$this->root}/{$relative}";
    }

    public function configFile(): string
    {
        return $this->path('config.yaml');
    }

    public function lastValidConfigFile(): string
    {
        return $this->path('config.last-valid.yaml');
    }

    public function photosPath(): string
    {
        return $this->path('photos');
    }

    public function framesPath(): string
    {
        return config('filesystems.disks.frames.root');
    }

    public function databaseFile(): ?string
    {
        $connection = config('database.default');

        if (config("database.connections.{$connection}.driver") !== 'sqlite') {
            return null;
        }

        $database = config("database.connections.{$connection}.database");

        return $database === ':memory:' ? null : $database;
    }
}
