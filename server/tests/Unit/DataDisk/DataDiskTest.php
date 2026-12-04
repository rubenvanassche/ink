<?php

use App\DataDisk\DataDisk;

/*
 * Reads the configuration files as the application does at boot, with FAMILIEFRAME_DATA_PATH
 * set to a value or not set, and without the in memory database of the tests.
 */
function configWithDataPath(?string $dataPath): array
{
    $variables = ['DB_DATABASE', 'FAMILIEFRAME_DATA_PATH'];

    $saved = [$_SERVER, $_ENV, collect($variables)->mapWithKeys(fn (string $name) => [$name => getenv($name)])];

    foreach ($variables as $name) {
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
    }

    if ($dataPath !== null) {
        $_SERVER['FAMILIEFRAME_DATA_PATH'] = $_ENV['FAMILIEFRAME_DATA_PATH'] = $dataPath;
    }

    try {
        return [
            'frame' => require config_path('frame.php'),
            'database' => require config_path('database.php'),
            'filesystems' => require config_path('filesystems.php'),
        ];
    } finally {
        [$_SERVER, $_ENV] = $saved;

        $saved[2]->filter()->each(fn (string $value, string $name) => putenv("{$name}={$value}"));
    }
}

it('derives the database, the frames disk and the config file from FAMILIEFRAME_DATA_PATH', function (string $dataPath) {
    $config = configWithDataPath($dataPath);

    expect($config['frame']['data_path'])->toBe('/data')
        ->and($config['database']['connections']['sqlite']['database'])->toBe('/data/database.sqlite')
        ->and($config['filesystems']['disks']['frames']['root'])->toBe('/data/frames');

    $dataDisk = new DataDisk($config['frame']['data_path']);

    expect($dataDisk->configFile())->toBe('/data/config.yaml')
        ->and($dataDisk->lastValidConfigFile())->toBe('/data/config.last-valid.yaml')
        ->and($dataDisk->photosPath())->toBe('/data/photos');
})->with(['/data', '/data/']);

it('uses a folder inside storage when FAMILIEFRAME_DATA_PATH is not set', function () {
    $config = configWithDataPath(null);

    expect($config['frame']['data_path'])->toBe(storage_path('app/data'))
        ->and($config['database']['connections']['sqlite']['database'])->toBe(storage_path('app/data/database.sqlite'))
        ->and($config['filesystems']['disks']['frames']['root'])->toBe(storage_path('app/data/frames'));
});

it('reads the version from FAMILIEFRAME_VERSION', function () {
    expect(configWithDataPath(null)['frame']['version'])->toBeNull();

    $_SERVER['FAMILIEFRAME_VERSION'] = '90d3c2b';

    try {
        expect(configWithDataPath(null)['frame']['version'])->toBe('90d3c2b');
    } finally {
        unset($_SERVER['FAMILIEFRAME_VERSION']);
    }
});

it('knows the database file only for a SQLite file', function () {
    config(['database.connections.sqlite.database' => '/data/database.sqlite']);

    expect(DataDisk::fromConfig()->databaseFile())->toBe('/data/database.sqlite');

    config(['database.connections.sqlite.database' => ':memory:']);

    expect(DataDisk::fromConfig()->databaseFile())->toBeNull();
});
