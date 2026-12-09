<?php

namespace App\Frame\Widgets;

/* Why a provider has no candidate, as a short English sentence for the time travel page. */
class NoWidget
{
    public function __construct(
        public WidgetOutcome $outcome,
        public string $reason,
    ) {}

    /* The frame had no input for this widget: `$source` names it ("weather"). */
    public static function missing(string $source): self
    {
        return new self(WidgetOutcome::SourceMissing, $source);
    }
}
