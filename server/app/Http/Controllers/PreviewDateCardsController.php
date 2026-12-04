<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderDateCardSheetAction;
use App\Frame\DateCards\DateCardSheet;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreviewDateCardsController extends Controller
{
    public function index(Request $request, DateCardSheet $sheet, RenderDateCardSheetAction $renderSheet): View
    {
        set_time_limit(0);

        return view('preview.date-cards', [
            'rendered' => $renderSheet->execute(fresh: $request->boolean('fresh')),
            'sheet' => $sheet,
        ]);
    }
}
