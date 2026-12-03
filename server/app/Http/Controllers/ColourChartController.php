<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ColourChartController extends Controller
{
    public function show(Request $request): View
    {
        $names = [
            'white' => 'wit',
            'black' => 'zwart',
            'red' => 'rood',
            'yellow' => 'geel',
            'blue' => 'blauw',
            'green' => 'groen',
        ];

        $pairs = [];

        foreach (Ink::cases() as $base) {
            foreach (Ink::cases() as $over) {
                if ($over->index() <= $base->index()) {
                    continue;
                }

                $pairs[] = [
                    'title' => "{$names[$base->configKey()]} met {$names[$over->configKey()]}",
                    'over' => $names[$over->configKey()],
                    'mixes' => array_map(fn (int $level) => new InkMix($base, $over, $level), [4, 8, 12]),
                ];
            }
        }

        $named = collect(config('inks.mixes'))->map(fn (array $config) => [
            'label' => $config['label'],
            'mix' => InkMix::fromConfig($config),
            'description' => "{$names[$config['inks'][0]]} met {$config['level']}/16 {$names[$config['inks'][1]]}",
        ]);

        return view('colour-chart.show', [
            'settings' => RenderSettingsData::fromRequest($request),
            'inks' => collect(Ink::cases())->map(fn (Ink $ink) => ['label' => $names[$ink->configKey()], 'colour' => $ink->canonicalColour()]),
            'pairs' => $pairs,
            'named' => $named,
        ]);
    }
}
