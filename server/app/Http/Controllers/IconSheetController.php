<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\Icons\IconSheet;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IconSheetController extends Controller
{
    public function show(Request $request, IconSheet $sheet): View
    {
        $groups = $sheet->groups();

        return view('icon-sheet.show', [
            'settings' => RenderSettingsData::fromRequest($request),
            'groups' => $groups,
            'width' => $sheet->width,
            'height' => $sheet->height($groups),
        ]);
    }
}
