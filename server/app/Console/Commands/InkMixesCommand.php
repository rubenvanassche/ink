<?php

namespace App\Console\Commands;

use App\Frame\Actions\ChooseInkMixAction;
use App\Frame\Inks\InkMix;
use App\Frame\Inks\InkPalette;
use Illuminate\Console\Command;

class InkMixesCommand extends Command
{
    protected $signature = 'ink-mixes';

    protected $description = 'Recompute the named mixed colours of the ink theme from the measured palette';

    public function handle(ChooseInkMixAction $chooseInkMix): int
    {
        $palette = InkPalette::measured();
        $adapted = $palette->adaptedToWhite();

        $rows = [];
        $changed = 0;

        foreach (config('inks.mixes') as $name => $config) {
            $configured = InkMix::fromConfig($config);

            $bestInPair = $chooseInkMix->execute($config['target'], $palette, [[$configured->base, $configured->over]]);
            $bestOverall = $chooseInkMix->execute($config['target'], $palette);

            if ($bestInPair->level !== $configured->level) {
                $changed++;
            }

            $rows[] = [
                $name,
                $config['target'],
                "{$this->describe($configured)} {$configured->hex($adapted)}",
                $bestInPair->level === $configured->level ? 'same' : "{$this->describe($bestInPair)} {$bestInPair->hex($adapted)}",
                "{$this->describe($bestOverall)} {$bestOverall->hex($adapted)}",
            ];
        }

        $this->table(['Name', 'Target', 'Configured (adapted colour)', 'Best level in pair', 'Best of all pairs'], $rows);

        $changed === 0
            ? $this->comment('Every configured level is the best level for its pair.')
            : $this->warn("{$changed} configured levels differ from the best level. Update `level` in config/inks.php.");

        return self::SUCCESS;
    }

    private function describe(InkMix $mix): string
    {
        return "{$mix->base->configKey()}/{$mix->over->configKey()} {$mix->level}/16";
    }
}
