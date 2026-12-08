<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/*
 * The setup of the Tesserae firmware over Bluetooth checks that the server URL answers this
 * with product `tesserae` and api `companion`. Nothing else of their app API exists here.
 */
class CapabilitiesController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'product' => 'tesserae',
            'server_version' => 'familieframe '.(config('frame.version') ?? 'dev'),
            'api' => ['name' => 'companion', 'version' => 1],
            'pairing' => ['supported' => false],
        ]);
    }
}
