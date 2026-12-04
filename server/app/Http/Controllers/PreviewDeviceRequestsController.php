<?php

namespace App\Http\Controllers;

use App\Models\DeviceRequest;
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
        ]);
    }
}
