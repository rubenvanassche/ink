<?php

namespace App\Console\Commands;

use App\Photos\Actions\DetectFacesAction;
use Illuminate\Console\Command;
use Throwable;

class DetectFacesCommand extends Command
{
    protected $signature = 'detect-faces {--all : Search every photo again, also those with faces of the current detector}';

    protected $description = 'Find the faces in the album and sample photos with the face detector in the Chrome container.';

    public function handle(DetectFacesAction $detectFaces): int
    {
        $started = hrtime(true);

        try {
            $summary = $detectFaces->execute((bool) $this->option('all'), fn (string $line) => $this->line($line));
        } catch (Throwable $exception) {
            $this->error("The face detector could not run: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $seconds = round((hrtime(true) - $started) / 1e9, 1);

        if ($summary['searched'] === 0) {
            $this->comment('Every photo already has its faces.');

            return self::SUCCESS;
        }

        $this->comment("Searched {$summary['searched']} photos, found {$summary['faces']} faces, {$summary['failed']} failed ({$seconds} s).");

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
