<?php

namespace App\Http\Controllers;

use App\Device\Actions\ServeDeviceFrameAction;
use App\Device\DeviceRequestHeaders;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeviceFramesController extends Controller
{
    public function show(Request $request, ServeDeviceFrameAction $serveDeviceFrame): Response
    {
        set_time_limit(0);

        return $serveDeviceFrame
            ->execute(DeviceRequestHeaders::fromRequest($request), CarbonImmutable::now())
            ->toResponse();
    }
}
