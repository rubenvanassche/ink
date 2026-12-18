<?php

namespace App\Http\Controllers;

use App\DataDisk\Actions\ListConfigValuesAction;
use App\DataDisk\ConfigFile;
use App\Photos\AlbumLink;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class PreviewConfigFilesController extends Controller
{
    public function show(ConfigFile $configFile, ListConfigValuesAction $listConfigValues): View
    {
        return view('preview.config', [
            'configFile' => $configFile,
            'contents' => is_file($configFile->path) ? AlbumLink::mask(File::get($configFile->path)) : null,
            'settings' => $listConfigValues->execute($configFile),
        ]);
    }
}
