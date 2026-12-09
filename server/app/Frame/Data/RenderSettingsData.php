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
    public function __construct(
        public Theme $theme,
        public Layer $layer,
        public ?string $photo = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $validated = Validator::make($request->query(), [
            'theme' => ['nullable', Rule::enum(Theme::class)],
            'layer' => ['nullable', Rule::enum(Layer::class)],
            'photo' => ['nullable', 'string', 'not_regex:/(^|\/)\.\.(\/|$)/'],
            'updated_at' => ['nullable', 'date'],
        ])->validate();

        return new self(
            theme: Theme::tryFrom($validated['theme'] ?? '') ?? Theme::Screen,
            layer: Layer::tryFrom($validated['layer'] ?? '') ?? Layer::Full,
            photo: $validated['photo'] ?? null,
            updatedAt: isset($validated['updated_at']) ? CarbonImmutable::parse($validated['updated_at']) : null,
        );
    }

    /** @return array<string, string> */
    public function htmlAttributes(): array
    {
        return [
            'data-theme' => $this->theme->value,
            'data-layer' => $this->layer->value,
        ];
    }
}
