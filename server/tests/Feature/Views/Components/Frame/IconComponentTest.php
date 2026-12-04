<?php

use App\Frame\Icons\IconSheet;
use App\Frame\Icons\IconSheetGroup;
use App\Frame\Icons\IconSheetTile;
use App\Frame\Icons\WeatherCondition;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

function usedIconNames(): array
{
    $files = [
        ...File::glob(resource_path('scenarios/*.json')),
        ...File::glob(resource_path('scenarios/samples/*.json')),
        resource_path('scenarios/catalogue/catalogue.json'),
    ];

    $names = [];

    foreach ($files as $file) {
        $json = json_decode(File::get($file), true);

        array_walk_recursive(
            $json,
            function (mixed $value, string|int $key) use (&$names) {
                if ($key === 'icon') {
                    $names[] = $value;
                }
            },
        );
    }

    return array_values(array_unique($names));
}

it('has every icon that the scenarios and the catalogue use', function () {
    $names = usedIconNames();

    expect($names)->toContain('weather-snow', 'sunrise', 'daylight', 'cake', 'cutlery');

    foreach ([...$names, 'cake-small', 'broom'] as $name) {
        expect(Blade::render('<x-frame.icon :name="$name" class="ic" />', ['name' => $name]))->toContain('<svg');
    }
});

it('has an icon for every weather condition', function () {
    foreach (WeatherCondition::cases() as $condition) {
        expect(Blade::render('<x-frame.icon :name="$name" />', ['name' => $condition->icon()]))->toContain('<svg');
    }
});

it('has every icon that the icon sheet shows', function () {
    $names = collect(app(IconSheet::class)->groups())
        ->flatMap(fn (IconSheetGroup $group) => $group->tiles)
        ->flatMap(fn (IconSheetTile $tile) => [$tile->dayIcon, ...array_map(fn ($widget) => $widget->icon, $tile->widgets)])
        ->filter()
        ->unique();

    foreach ($names as $name) {
        expect(Blade::render('<x-frame.icon :name="$name" />', ['name' => $name]))->toContain('<svg');
    }
});

it('draws every icon on the pixel grid of its rendered size', function () {
    expect(Blade::render('<x-frame.icon name="cake-small" />'))->toContain('viewBox="0 0 17 17"')
        ->and(Blade::render('<x-frame.icon name="broom" />'))->toContain('viewBox="0 0 21 21"')
        ->and(Blade::render('<x-frame.icon name="sunglasses" />'))->toContain('viewBox="0 0 34 34"');
});

it('keeps only icons that something uses', function () {
    preg_match_all("/^        '([a-z-]+)' => /m", File::get(resource_path('views/components/frame/icon.blade.php')), $matches);

    $used = collect(usedIconNames())
        ->merge(['cake-small', 'broom', 'wind'])
        ->merge(array_map(fn (WeatherCondition $condition) => $condition->icon(), WeatherCondition::cases()))
        ->filter()
        ->unique();

    expect(array_diff($matches[1], $used->all()))->toBe([]);
});
