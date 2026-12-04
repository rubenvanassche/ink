<?php

namespace App\Frame\Rendering;

class RenderJob
{
    /**
     * @param  string  $kind  `frame`, `catalogue`, `colour-chart` or `photo`
     * @param  string  $name  scenario slug, or photo path for a photo
     * @param  array<string, string>  $options
     * @param  array<int, RenderOutput>  $outputs
     */
    public function __construct(
        public string $kind,
        public string $name,
        public array $options = [],
        public array $outputs = [],
        public string $label = '',
    ) {}

    public static function fromJson(string $json): self
    {
        $job = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new self(
            $job['kind'],
            $job['name'],
            $job['options'],
            array_map(RenderOutput::from(...), $job['outputs']),
            $job['label'],
        );
    }

    public function toJson(): string
    {
        return json_encode([
            'kind' => $this->kind,
            'name' => $this->name,
            'options' => $this->options,
            'outputs' => array_map(fn (RenderOutput $output) => $output->value, $this->outputs),
            'label' => $this->label,
        ]);
    }

    public function directory(): string
    {
        $rendered = match ($this->kind) {
            'photo' => RenderedFrame::forPhoto($this->name),
            'frame' => RenderedFrame::for($this->name, $this->options),
            default => RenderedFrame::for($this->kind, $this->options),
        };

        return $rendered->directory;
    }

    public function withOutputs(RenderOutput ...$outputs): self
    {
        $outputs = collect([...$this->outputs, ...$outputs])
            ->unique(fn (RenderOutput $output) => $output->value)
            ->values()
            ->all();

        return new self($this->kind, $this->name, $this->options, $outputs, $this->label);
    }
}
