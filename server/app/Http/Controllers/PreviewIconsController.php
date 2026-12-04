<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderIconSheetAction;
use App\Frame\Icons\IconSheet;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreviewIconsController extends Controller
{
    public function index(Request $request, IconSheet $sheet, RenderIconSheetAction $renderIconSheet): View
    {
        set_time_limit(0);

        $groups = $sheet->groups();

        return view('preview.icons', [
            'rendered' => $renderIconSheet->execute(fresh: $request->boolean('fresh')),
            'groups' => $groups,
            'width' => $sheet->width,
            'height' => $sheet->height($groups),
        ]);
    }
}
