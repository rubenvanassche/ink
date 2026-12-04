<?php

namespace App\DataDisk;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ConfigFileSchema
{
    /**
     * Every key `config.yaml` accepts, the configuration value it fills and its rules. Every
     * key is optional: a key that is left out keeps its built in default from config/frame.php.
     * A new key needs a line here, a default in config/frame.php and a line in
     * resources/config.example.yaml.
     *
     * @return array<string, array{config: string, rules: array<int, string>}>
     */
    public function keys(): array
    {
        return [
            'timezone' => ['config' => 'frame.schedule.timezone', 'rules' => ['string', 'timezone:all']],
            'schedule.first_hour' => ['config' => 'frame.schedule.first_hour', 'rules' => ['integer:strict', 'between:0,23']],
            'schedule.last_hour' => ['config' => 'frame.schedule.last_hour', 'rules' => ['integer:strict', 'between:0,23', 'gt:schedule.first_hour']],
            'schedule.interval_minutes' => ['config' => 'frame.schedule.interval_minutes', 'rules' => ['integer:strict', 'between:5,1440']],
            'battery.cutoff_mv' => ['config' => 'frame.battery.cutoff_mv', 'rules' => ['integer:strict', 'between:2500,4500']],
            'battery.plausible_min_mv' => ['config' => 'frame.battery.plausible_min_mv', 'rules' => ['integer:strict', 'between:1000,4500', 'lt:battery.cutoff_mv']],
            'storage.keep_weeks' => ['config' => 'frame.storage.keep_weeks', 'rules' => ['integer:strict', 'between:1,52']],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute needs a value.',
            'string' => ':attribute must be text.',
            'integer' => ':attribute must be a whole number, not ":input".',
            'between' => ':attribute must be between :min and :max, not :input.',
            'timezone' => ':attribute must be a timezone such as Europe/Brussels, not ":input".',
            'schedule.last_hour.gt' => 'schedule.last_hour must be later than schedule.first_hour.',
            'battery.plausible_min_mv.lt' => 'battery.plausible_min_mv must be lower than battery.cutoff_mv.',
        ];
    }

    /**
     * A typo must not be ignored silently, so every key the schema does not know is an error.
     *
     * @param  array<mixed>  $data
     * @return array<int, string>
     */
    public function unknownKeyErrors(array $data, string $group = ''): array
    {
        $errors = [];

        foreach ($data as $key => $value) {
            $path = $group === '' ? (string) $key : "{$group}.{$key}";

            if (array_key_exists($path, $this->keys())) {
                continue;
            }

            if (! in_array($path, $this->groups(), true)) {
                $errors[] = $this->unknownKeyError($path, $group);

                continue;
            }

            if (! is_array($value) || ($value !== [] && array_is_list($value))) {
                $errors[] = "{$path} must hold keys: ".$this->knownKeys($path)->implode(', ').'.';

                continue;
            }

            $errors = [...$errors, ...$this->unknownKeyErrors($value, $path)];
        }

        return $errors;
    }

    protected function unknownKeyError(string $path, string $group): string
    {
        $known = $this->knownKeys($group);

        $key = Str::afterLast($path, '.');

        $suggestion = $known
            ->sortBy(fn (string $candidate) => levenshtein($key, $candidate))
            ->first(fn (string $candidate) => levenshtein($key, $candidate) <= 3);

        $where = $group === '' ? 'at the top level' : "in {$group}";

        $message = "Unknown key {$path}. Known keys {$where}: {$known->implode(', ')}.";

        return $suggestion === null ? $message : "{$message} Did you mean {$suggestion}?";
    }

    /** @return array<int, string> */
    protected function groups(): array
    {
        return collect($this->keys())
            ->keys()
            ->filter(fn (string $key) => str_contains($key, '.'))
            ->map(fn (string $key) => Str::beforeLast($key, '.'))
            ->unique()
            ->values()
            ->all();
    }

    /** @return Collection<int, string> */
    protected function knownKeys(string $group): Collection
    {
        $prefix = $group === '' ? '' : "{$group}.";

        return collect($this->keys())
            ->keys()
            ->filter(fn (string $key) => str_starts_with($key, $prefix))
            ->map(fn (string $key) => Str::before(Str::after($key, $prefix), '.'))
            ->unique()
            ->values();
    }
}
