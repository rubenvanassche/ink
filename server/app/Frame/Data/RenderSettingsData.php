<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\Layer;
use App\Frame\Data\Enums\Theme;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;

/* How a frame page draws: in screen or in ink colours, with the photo or only the interface Chrome snaps to inks. */
class RenderSettingsData extends Data
{
    public function __construct(
        public Theme $theme,
        public Layer $layer,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $validated = $request->validate([
            'theme' => ['nullable', Rule::enum(Theme::class)],
            'layer' => ['nullable', Rule::enum(Layer::class)],
        ]);

        return new self(
            theme: Theme::tryFrom($validated['theme'] ?? '') ?? Theme::Screen,
            layer: Layer::tryFrom($validated['layer'] ?? '') ?? Layer::Full,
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
