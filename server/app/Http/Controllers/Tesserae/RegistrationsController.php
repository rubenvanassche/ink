<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/*
 * Pairing codes are not used: a device pairs through discover and the owner's approval. A
 * 403 makes the firmware report "Pairing code rejected" and open its setup page again, where
 * the code can be left empty.
 */
class RegistrationsController extends Controller
{
    public function store(Request $request, LogTesseraeRequestAction $logRequest): JsonResponse
    {
        $error = 'This server does not use pairing codes. Leave the pairing code empty and approve the device with `php artisan approve-device`.';

        $logRequest->execute('register', null, CarbonImmutable::now(), 403, [
            'extra' => [
                'mac' => $request->json('mac'),
                'announced_id' => $request->json('device_id'),
                'problem' => 'Pairing code sent, leave it empty during setup',
            ],
        ]);

        return response()->json(['status' => 403, 'error' => $error], 403);
    }
}
