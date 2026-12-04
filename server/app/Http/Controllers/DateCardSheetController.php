<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\DateCards\DateCardSheet;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DateCardSheetController extends Controller
{
    public function show(Request $request, DateCardSheet $sheet): View
    {
        return view('date-card-sheet.show', [
            'settings' => RenderSettingsData::fromRequest($request),
            'sheet' => $sheet,
        ]);
    }
}
