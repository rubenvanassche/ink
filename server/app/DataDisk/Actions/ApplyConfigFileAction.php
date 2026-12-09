<?php

namespace App\DataDisk\Actions;

use App\DataDisk\ConfigFileSchema;
use App\DataDisk\ConfigFileStatus;
use App\DataDisk\DataDisk;
use App\DataDisk\Enums\ConfigFileSource;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/*
 * Reads `config.yaml` from the data disk and makes its values the active configuration.
 * PHP starts fresh for every request and every command, and this runs at the start of
 * each, so an edit on the NAS applies to the next request without a restart. A valid file
 * is copied next to it; when the file breaks, that copy stays active until it is fixed.
 */
class ApplyConfigFileAction
{
    /** @var array<string, mixed> */
    protected array $defaults;

    public function __construct(protected ConfigFileSchema $schema)
    {
        $this->defaults = collect($schema->keys())
            ->map(fn (array $key) => config($key['config']))
            ->all();
    }

    public function execute(): ConfigFileStatus
    {
        $dataDisk = DataDisk::fromConfig();

        $path = $dataDisk->configFile();

        if (! is_file($path)) {
            return $this->fallBack($dataDisk, ["There is no config.yaml in {$dataDisk->root}. Run `php artisan prepare-data-disk` to write the example."]);
        }

        $contents = File::get($path);

        ['values' => $values, 'errors' => $errors] = $this->read($contents);

        if ($errors !== []) {
            return $this->fallBack($dataDisk, $errors);
        }

        $this->keepAsLastValid($dataDisk, $contents);

        $this->apply($values);

        return new ConfigFileStatus($path, ConfigFileSource::File);
    }

    /** @param array<int, string> $errors */
    protected function fallBack(DataDisk $dataDisk, array $errors): ConfigFileStatus
    {
        $copy = $dataDisk->lastValidConfigFile();

        $lastValid = is_file($copy) ? $this->read(File::get($copy)) : null;

        if ($lastValid === null || $lastValid['errors'] !== []) {
            $this->apply($this->defaults);

            return new ConfigFileStatus($dataDisk->configFile(), ConfigFileSource::Defaults, $errors);
        }

        $this->apply($lastValid['values']);

        return new ConfigFileStatus(
            $dataDisk->configFile(),
            ConfigFileSource::LastValidCopy,
            $errors,
            CarbonImmutable::createFromTimestamp(filemtime($copy)),
        );
    }

    /** @return array{values: array<string, mixed>, errors: array<int, string>} */
    protected function read(string $contents): array
    {
        try {
            $data = Yaml::parse($contents, Yaml::PARSE_DATETIME) ?? [];
        } catch (ParseException $exception) {
            return ['values' => [], 'errors' => ["config.yaml is not valid YAML: {$exception->getMessage()}"]];
        }

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return ['values' => [], 'errors' => ['config.yaml must hold keys such as `timezone:` and `schedule:`, as in the example.']];
        }

        $data = $this->datesAsText($data);

        $values = collect($this->defaults)
            ->map(fn (mixed $default, string $key) => Arr::has($data, $key) ? Arr::get($data, $key) : $default)
            ->all();

        $errors = [...$this->schema->unknownKeyErrors($data), ...$this->validate($values, comparisons: false)];

        if ($errors !== []) {
            return ['values' => $values, 'errors' => $errors];
        }

        return ['values' => $values, 'errors' => $this->validate($values, comparisons: true)];
    }

    /**
     * A rule that compares two keys (`gt:`, `lt:`) only says something useful once both keys
     * are valid on their own, so those rules run in a second round.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, string>
     */
    protected function validate(array $values, bool $comparisons): array
    {
        $rules = collect($this->schema->keys())->map(fn (array $key) => collect($key['rules'])
            ->filter(fn (mixed $rule) => (is_string($rule) && preg_match('/^(gt|gte|lt|lte):/', $rule) === 1) === $comparisons)
            ->prepend(in_array('list', $key['rules'], true) || in_array('nullable', $key['rules'], true) ? 'present' : 'required')
            ->prepend('bail')
            ->all());

        $itemRules = $comparisons ? [] : collect($this->schema->keys())
            ->filter(fn (array $key) => isset($key['items']))
            ->flatMap(fn (array $key, string $path) => collect($key['items'])
                ->mapWithKeys(fn (array $fieldRules, string $field) => ["{$path}.*.{$field}" => $fieldRules]))
            ->all();

        return Validator::make(
            Arr::undot($values),
            [...$rules->all(), ...$itemRules],
            $this->schema->messages(),
            [...$rules->keys()->mapWithKeys(fn (string $key) => [$key => $key])->all(), ...$this->schema->itemAttributes()],
        )->errors()->all();
    }

    /**
     * YAML reads an unquoted date such as a birth date as a date, not as the text in the file.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function datesAsText(array $data): array
    {
        return array_map(fn (mixed $value) => match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_array($value) => $this->datesAsText($value),
            default => $value,
        }, $data);
    }

    protected function keepAsLastValid(DataDisk $dataDisk, string $contents): void
    {
        $copy = $dataDisk->lastValidConfigFile();

        if (is_file($copy) && File::get($copy) === $contents) {
            return;
        }

        $temporary = $copy.'.'.getmypid().'.tmp';

        File::put($temporary, $contents);
        File::move($temporary, $copy);
    }

    /** @param array<string, mixed> $values */
    protected function apply(array $values): void
    {
        config(collect($values)
            ->mapWithKeys(fn (mixed $value, string $key) => [$this->schema->keys()[$key]['config'] => $value])
            ->all());
    }
}
