<?php

namespace App\Calendar;

use Illuminate\Support\Str;

/*
 * One rule from `event_rules` in config.yaml: a regular expression on the event title and one
 * thing to do with a match. Matching ignores case; `(?-i)` at the start of the pattern turns
 * that off. A rule with `calendar` only applies to the events of those entities.
 */
class EventRule
{
    /** @param ?array<int, string> $entities null for every calendar */
    public function __construct(
        public string $pattern,
        public bool $hide = false,
        public ?string $name = null,
        public ?string $icon = null,
        public ?array $entities = null,
    ) {}

    /** @param array{match: string, hide?: bool, name?: string, icon?: string, calendar?: string} $rule */
    public static function fromConfig(array $rule): self
    {
        return new self(
            self::compile($rule['match']),
            (bool) ($rule['hide'] ?? false),
            $rule['name'] ?? null,
            $rule['icon'] ?? null,
            isset($rule['calendar']) ? (CalendarSource::entitiesNamed($rule['calendar']) ?? []) : null,
        );
    }

    public static function compile(string $match): string
    {
        return '~'.preg_replace('/(?<!\\\\)~/', '\~', $match).'~iu';
    }

    /*
     * The reason PCRE gives for a pattern it cannot compile, or null for a valid pattern.
     */
    public static function compileError(string $match): ?string
    {
        $warning = null;

        set_error_handler(function (int $level, string $message) use (&$warning) {
            $warning = $message;

            return true;
        });

        try {
            $result = preg_match(self::compile($match), '');
        } finally {
            restore_error_handler();
        }

        if ($result !== false) {
            return null;
        }

        return $warning === null
            ? preg_last_error_msg()
            : Str::after($warning, 'Compilation failed: ');
    }

    public function matches(CalendarEntry $entry): bool
    {
        if ($this->entities !== null && ! in_array($entry->calendar, $this->entities, true)) {
            return false;
        }

        return preg_match($this->pattern, $entry->title) === 1;
    }
}
