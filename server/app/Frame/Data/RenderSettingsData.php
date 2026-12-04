<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\Layer;
use App\Frame\Data\Enums\Theme;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;

class RenderSettingsData extends Data
{
    /** @param array<string, string> $options */
    public function __construct(
        public Theme $theme,
        public Layer $layer,
        public array $options,
        public ?string $photo = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $definitions = config('frame.ink_theme.options');

        $optionRules = collect($definitions)
            ->mapWithKeys(fn (array $definition, string $key) => [
                "options.{$key}" => ['string', Rule::in(array_keys($definition['choices']))],
            ])
            ->all();

        $validated = Validator::make($request->query(), [
            'theme' => ['nullable', Rule::enum(Theme::class)],
            'layer' => ['nullable', Rule::enum(Layer::class)],
            'options' => ['nullable', 'array:'.implode(',', array_keys($definitions))],
            'photo' => ['nullable', 'string', 'not_regex:/(^|\/)\.\.(\/|$)/'],
            'updated_at' => ['nullable', 'date'],
            ...$optionRules,
        ])->validate();

        $defaults = collect($definitions)->map(fn (array $definition) => $definition['default'])->all();

        return new self(
            theme: Theme::tryFrom($validated['theme'] ?? '') ?? Theme::Screen,
            layer: Layer::tryFrom($validated['layer'] ?? '') ?? Layer::Full,
            options: [...$defaults, ...($validated['options'] ?? [])],
            photo: $validated['photo'] ?? null,
            updatedAt: isset($validated['updated_at']) ? CarbonImmutable::parse($validated['updated_at']) : null,
        );
    }

    public function is(string $option, string $choice): bool
    {
        return ($this->options[$option] ?? null) === $choice;
    }

    /** @return array<string, string> */
    public function htmlAttributes(): array
    {
        return collect($this->options)
            ->mapWithKeys(fn (string $choice, string $key) => ['data-'.str_replace('_', '-', $key) => $choice])
            ->merge([
                'data-theme' => $this->theme->value,
                'data-layer' => $this->layer->value,
            ])
            ->all();
    }
}
