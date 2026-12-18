<?php

namespace App\DataDisk\Actions;

use App\DataDisk\ConfigFile;
use App\Photos\AlbumLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/*
 * Every key of config.yaml with the value the server uses and its built in default, as YAML
 * text with the album links masked.
 */
class ListConfigValuesAction
{
    public function __construct(protected ApplyConfigFileAction $applyConfigFile) {}

    /** @return Collection<string, array{
        value: string,
        default: string,
        fromFile: bool
    }> */
    public function execute(ConfigFile $configFile): Collection
    {
        return collect($this->applyConfigFile->defaults())->map(fn (mixed $default, string $key) => [
            'value' => $this->format($key, config($this->applyConfigFile->configKey($key))),
            'default' => $this->format($key, $default),
            'fromFile' => array_key_exists($key, $configFile->values),
        ]);
    }

    protected function format(string $key, mixed $value): string
    {
        if ($value === []) {
            return '[]';
        }

        $text = AlbumLink::mask(Yaml::dump($value, 0));

        if ($key !== 'photos.albums' || ! is_array($value)) {
            return $text;
        }

        $albums = Str::plural('album', count($value));

        return "{$text}  # ".count($value)." {$albums}";
    }
}
