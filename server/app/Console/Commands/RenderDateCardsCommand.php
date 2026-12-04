<?php

namespace App\Console\Commands;

use App\Frame\Actions\RenderDateCardSheetAction;
use App\Frame\Actions\WriteDateCardSheetsAction;
use Illuminate\Console\Command;

class RenderDateCardsCommand extends Command
{
    protected $signature = 'render-date-cards
        {--sheets= : Folder for the review sheets, .context/milestone-1 of the repository by default}';

    protected $description = 'Render the date card review page and write the review sheets';

    public function handle(RenderDateCardSheetAction $renderSheet, WriteDateCardSheetsAction $writeSheets): int
    {
        $this->info('Rendering the date card sheet...');

        $rendered = $renderSheet->execute(fresh: true);

        $files = $writeSheets->execute($rendered, $this->option('sheets') ?? base_path('../.context/milestone-1'));

        foreach ($files as $file) {
            $this->line("Wrote `{$file}`.");
        }

        $this->comment('Rendered the sheet, wrote '.count($files).' sheets.');

        return self::SUCCESS;
    }
}
