<?php

namespace App\Contacts;

/*
 * The few fields of a vCard 3.0 the frame needs, and every assumption about how iCloud writes
 * them. Checked against an iCloud account in December 2026, where every card was vCard 3.0.
 *
 * - Lines longer than 75 bytes are folded: a line break followed by a space or a tab
 *   continues the line. A property may have a group prefix (`item1.BDAY`).
 * - `FN` is the name as Contacts shows it; `N` is `family;given;additional;prefix;suffix`.
 *   In text values `\,`, `\;`, `\\` and `\n` are escaped.
 * - A company card has `X-ABSHOWAS:COMPANY`; its name is the company, so its first name is
 *   the whole name.
 * - A list in Contacts is a card with `X-ADDRESSBOOKSERVER-KIND:group`, its name in `FN` and
 *   one `X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:<UID>` line per member, where the UID is the
 *   `UID` of the member's card.
 * - `BDAY` was seen as `1980-05-17`, `BDAY;VALUE=date:1980-05-17` (also in lower case) and
 *   `BDAY;X-APPLE-OMIT-YEAR=1604:1604-05-17` for a birthday without a year. Some cards have
 *   the year 1604 without that parameter, so 1604 always means no year. The forms `19800517`,
 *   `--05-17`, `--0517` and a date with a time (whose date part counts) are read as well,
 *   though they were not seen. Anything else is skipped: `unreadableBirthday` then holds its
 *   shape, with every digit replaced by `n`, for a log line without the date.
 */
class VCard
{
    /** @param array<int, string> $members */
    public function __construct(
        public ?string $uid,
        public string $fullName,
        public string $firstName,
        public bool $isGroup = false,
        public bool $isCompany = false,
        public array $members = [],
        public ?BirthDate $birthday = null,
        public ?string $unreadableBirthday = null,
    ) {}

    public static function parse(string $text): self
    {
        $properties = self::properties($text);

        $first = fn (string $name) => $properties[$name][0] ?? null;

        $name = array_map(self::unescape(...), self::split($first('N')['value'] ?? ''));
        $isCompany = mb_strtoupper(trim($first('X-ABSHOWAS')['value'] ?? '')) === 'COMPANY';

        $fullName = self::clean(self::unescape($first('FN')['value'] ?? ''));
        $fullName = $fullName !== '' ? $fullName : self::clean(($name[1] ?? '').' '.($name[0] ?? ''));
        $fullName = $fullName !== '' ? $fullName : self::clean(self::unescape(self::split($first('ORG')['value'] ?? '')[0]));

        $givenName = self::clean($name[1] ?? '');
        $firstName = match (true) {
            $isCompany => $fullName,
            $givenName !== '' => $givenName,
            default => explode(' ', $fullName)[0],
        };

        [$birthday, $unreadable] = self::birthday($first('BDAY'));

        $uid = trim($first('UID')['value'] ?? '');

        return new self(
            uid: $uid === '' ? null : $uid,
            fullName: $fullName,
            firstName: $firstName,
            isGroup: mb_strtolower(trim($first('X-ADDRESSBOOKSERVER-KIND')['value'] ?? '')) === 'group',
            isCompany: $isCompany,
            members: array_values(array_filter(array_map(
                fn (array $member) => trim(preg_replace('/^urn:uuid:/i', '', trim($member['value']))),
                $properties['X-ADDRESSBOOKSERVER-MEMBER'] ?? [],
            ))),
            birthday: $birthday,
            unreadableBirthday: $unreadable,
        );
    }

    /**
     * @param  ?array{params: array<string, string>, value: string}  $property
     * @return array{?BirthDate, ?string}
     */
    protected static function birthday(?array $property): array
    {
        if ($property === null) {
            return [null, null];
        }

        $value = trim($property['value']);

        $date = match (true) {
            preg_match('/^(\d{4})-?(\d{2})-?(\d{2})(?:T[\d:.]*(?:Z|[+-]\d{2}:?\d{2})?)?$/i', $value, $parts) === 1 => [(int) $parts[2], (int) $parts[3], (int) $parts[1]],
            preg_match('/^--(\d{2})-?(\d{2})$/', $value, $parts) === 1 => [(int) $parts[1], (int) $parts[2], null],
            default => null,
        };

        if ($date === null || ! checkdate($date[0], $date[1], $date[2] ?? 2000)) {
            $params = collect($property['params'])->map(fn (string $value, string $key) => "{$key}={$value}")->implode(';');

            return [null, preg_replace('/\d/', 'n', 'BDAY'.($params === '' ? '' : ";{$params}").":{$value}")];
        }

        [$month, $day, $year] = $date;

        $omitted = $property['params']['X-APPLE-OMIT-YEAR'] ?? null;

        if ($year === 1604 || ($omitted !== null && (int) $omitted === $year)) {
            $year = null;
        }

        return [new BirthDate($month, $day, $year), null];
    }

    /** @return array<string, array<int, array{params: array<string, string>, value: string}>> by upper case property name */
    protected static function properties(string $text): array
    {
        $unfolded = preg_replace('/\n[ \t]/', '', str_replace(["\r\n", "\r"], "\n", $text));

        $properties = [];

        foreach (explode("\n", $unfolded) as $line) {
            if (preg_match('/^(?:[\w-]+\.)?([\w-]+)((?:;(?:[^:;"]|"[^"]*")*)*):(.*)$/', $line, $parts) !== 1) {
                continue;
            }

            $properties[mb_strtoupper($parts[1])][] = ['params' => self::params($parts[2]), 'value' => $parts[3]];
        }

        return $properties;
    }

    /** @return array<string, string> by upper case name; a bare value (vCard 2.1 style) counts as TYPE */
    protected static function params(string $text): array
    {
        preg_match_all('/;((?:[^;"]|"[^"]*")*)/', $text, $matches);

        return collect($matches[1])
            ->filter(fn (string $param) => $param !== '')
            ->mapWithKeys(function (string $param) {
                [$key, $value] = str_contains($param, '=') ? explode('=', $param, 2) : ['TYPE', $param];

                return [mb_strtoupper(trim($key)) => trim($value, '"')];
            })
            ->all();
    }

    /** @return array<int, string> the parts of a structured value, split on `;` that is not escaped */
    protected static function split(string $value): array
    {
        return preg_split('/(?<!\\\\);/', $value);
    }

    protected static function unescape(string $value): string
    {
        return preg_replace_callback('/\\\\(.)/', fn (array $match) => match ($match[1]) {
            'n', 'N' => "\n",
            default => $match[1],
        }, $value);
    }

    protected static function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }
}
