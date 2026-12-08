<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use App\Tesserae\StatusReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/*
 * Our server never asks for a log upload, but the firmware also sends one after an update
 * attempt. A single line (JSON) or a batch (plain text) becomes one row in the device log;
 * a batch keeps its first 2,000 characters.
 */
class LogsController extends Controller
{
    public function store(Request $request, string $deviceId, LogTesseraeRequestAction $logRequest): JsonResponse
    {
        $content = $request->getContent();
        $isBatch = str_starts_with(strtolower((string) $request->header('Content-Type')), 'text/plain');

        $level = $isBatch ? null : StatusReport::text($request->json('level'));
        $message = $isBatch ? null : Str::limit((string) $request->json('msg'), 500);

        $logRequest->execute('log', $deviceId, CarbonImmutable::now(), 200, [
            'extra' => array_filter([
                'bytes' => strlen($content),
                'level' => $level,
                'message' => $message,
                'text' => $isBatch ? mb_scrub(Str::limit($content, 2_000)) : null,
                'problem' => $level === 'error' ? "Device log: {$message}" : null,
            ], fn (mixed $value) => $value !== null && $value !== ''),
        ]);

        return response()->json(['status' => 200, 'bytes' => strlen($content), 'stored' => true]);
    }
}
