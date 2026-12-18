<?php

namespace App\Console\Commands;

use App\Photos\Actions\DetectFacesAction;
use Illuminate\Console\Command;

class DetectFacesCommand extends Command
{
    protected $signature = 'detect-faces
        {--all : Search every photo again}
        {--samples : Search the sample photos and write their faces to resources/scenarios/photos/faces.json}';

    protected $description = 'Find the faces in the album photos with the face detector in the Chrome container.';

    public function handle(DetectFacesAction $detectFaces): int
    {
        $summary = $detectFaces->execute(fn (string $line) => $this->line($line), (bool) $this->option('all'), (bool) $this->option('samples'));

        $this->comment("Searched {$summary['searched']} photos, {$summary['failed']} failed.");

        return $summary['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
