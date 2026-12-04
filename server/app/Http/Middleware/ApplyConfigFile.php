<?php

namespace App\Http\Middleware;

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFileStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyConfigFile
{
    public function __construct(protected ApplyConfigFileAction $applyConfigFile) {}

    public function handle(Request $request, Closure $next): Response
    {
        app()->instance(ConfigFileStatus::class, $this->applyConfigFile->execute());

        return $next($request);
    }
}
