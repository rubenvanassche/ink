<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Tesserae\Actions\ServeTesseraeFrameAction;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FramesController extends Controller
{
    public function show(Request $request, ServeTesseraeFrameAction $serveFrame): Response
    {
        return $serveFrame->execute($request->attributes->get('tesseraeDevice'), $request, CarbonImmutable::now());
    }
}
