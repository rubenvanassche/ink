<?php

namespace App\Http\Controllers;

use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\View\View;

class PreviewDeviceRequestsController extends Controller
{
    public function index(): View
    {
        return view('preview.device-log', [
            'requests' => DeviceRequest::query()
                ->with('previousRequest')
                ->latest('id')
                ->paginate(100),
            'timezone' => config('frame.schedule.timezone'),
            'waitingDevices' => TesseraeDevice::query()
                ->where(fn ($query) => $query->whereNull('approved_at')->orWhereNotNull('repair_requested_at'))
                ->orderBy('device_id')
                ->get(),
        ]);
    }
}
