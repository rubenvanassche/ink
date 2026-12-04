<?php

namespace App\Console\Commands;

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\DataDisk;
use App\DataDisk\Enums\ConfigFileSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PrepareDataDiskCommand extends Command
{
    protected $signature = 'prepare-data-disk';

    protected $description = 'Create what is missing on the data disk (folders, database, example config.yaml) and run the migrations. Safe to run at every start';

    public function handle(ApplyConfigFileAction $applyConfigFile): int
    {
        $dataDisk = DataDisk::fromConfig();

        $this->info("Preparing the data disk in {$dataDisk->root}...");

        collect([$dataDisk->root, $dataDisk->photosPath(), $dataDisk->framesPath()])
            ->each(fn (string $folder) => $this->ensureFolder($folder));

        $this->ensureDatabase($dataDisk);

        $this->info('Running the migrations...');

        $this->call('migrate', ['--force' => true]);

        $this->ensureConfigFile($dataDisk);

        return $this->checkConfigFile($applyConfigFile);
    }

    protected function ensureFolder(string $folder): void
    {
        if (is_dir($folder)) {
            $this->line("Folder {$folder} exists.");

            return;
        }

        File::ensureDirectoryExists($folder);

        $this->line("Created folder {$folder}.");
    }

    protected function ensureDatabase(DataDisk $dataDisk): void
    {
        $database = $dataDisk->databaseFile();

        if ($database === null) {
            $this->line('The database is not a SQLite file, nothing to create.');

            return;
        }

        if (is_file($database)) {
            $this->line("Database {$database} exists.");

            return;
        }

        File::ensureDirectoryExists(dirname($database));
        File::put($database, '');

        $this->line("Created database {$database}.");
    }

    protected function ensureConfigFile(DataDisk $dataDisk): void
    {
        if (is_file($dataDisk->configFile())) {
            $this->line("{$dataDisk->configFile()} exists, left as it is.");

            return;
        }

        File::copy(resource_path('config.example.yaml'), $dataDisk->configFile());

        $this->line("Wrote the example configuration to {$dataDisk->configFile()}.");
    }

    /*
     * A broken config.yaml does not stop the server: it keeps the last valid version and
     * shows the error on the preview pages. The command reports it, but succeeds.
     */
    protected function checkConfigFile(ApplyConfigFileAction $applyConfigFile): int
    {
        $status = $applyConfigFile->execute();

        if ($status->isValid()) {
            $this->comment('config.yaml is valid. The data disk is ready.');

            return self::SUCCESS;
        }

        $this->warn('config.yaml has errors:');

        collect($status->errors)->each(fn (string $error) => $this->warn("  {$error}"));

        $this->warn($status->source === ConfigFileSource::LastValidCopy
            ? 'The server uses the last valid version until the file is fixed.'
            : 'The server uses the built in defaults until the file is fixed.');

        return self::SUCCESS;
    }
}
