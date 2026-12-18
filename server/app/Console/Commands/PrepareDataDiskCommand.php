<?php

namespace App\Console\Commands;

use App\DataDisk\Actions\ApplyConfigFileAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PrepareDataDiskCommand extends Command
{
    protected $signature = 'prepare-data-disk';

    protected $description = 'Create what is missing on the data disk (folders, database, example config.yaml) and run the migrations. Safe to run at every start';

    public function handle(ApplyConfigFileAction $applyConfigFile): int
    {
        $folder = config('frame.data_path');

        $this->info("Preparing the data disk in {$folder}...");

        File::ensureDirectoryExists("{$folder}/photos");
        File::ensureDirectoryExists(config('filesystems.disks.frames.root'));

        $this->call('migrate', ['--force' => true, '--no-interaction' => true]);

        if (! is_file("{$folder}/config.yaml")) {
            File::copy(resource_path('config.example.yaml'), "{$folder}/config.yaml");

            $this->line("Wrote the example configuration to {$folder}/config.yaml.");
        }

        $configFile = $applyConfigFile->execute();

        collect($configFile->warnings)->each(fn (string $warning) => $this->warn($warning));

        if (! $configFile->isValid()) {
            collect($configFile->errors)->each(fn (string $error) => $this->error($error));

            $this->warn($configFile->lastValidAt === null
                ? 'The server uses the built in defaults until config.yaml is fixed.'
                : 'The server uses the last valid version until config.yaml is fixed.');

            return self::SUCCESS;
        }

        $this->comment('config.yaml is valid. The data disk is ready.');

        return self::SUCCESS;
    }
}
