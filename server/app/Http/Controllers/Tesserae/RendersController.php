<?php

namespace App\Http\Controllers\Tesserae;

use App\Device\Actions\ReadDeviceFrameAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Http\Controllers\Controller;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\TranslateFrameToTesseraeAction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/*
 * The firmware downloads the frame without its token, like the frames of their own server.
 * The address holds the content digest of the frame, so only a device that was just told the
 * address finds it. The body has a fixed length and is never compressed or chunked.
 */
class RendersController extends Controller
{
    public function show(Request $request, string $deviceId, string $renderId, ReadDeviceFrameAction $readDeviceFrame, TranslateFrameToTesseraeAction $translateFrame): Response
    {
        $directory = (string) $request->query('frame');

        abort_unless(preg_match('#^device/\d{4}-\d{2}-\d{2}/\d{4}(\d{2}-button)?$#', $directory), 404);
        abort_unless(TesseraeDevice::query()->where('device_id', $deviceId)->exists(), 404);

        $frame = new RenderedFrame($directory);

        abort_unless($frame->has(RenderOutput::Frame->value), 404);

        try {
            $bytes = $translateFrame->execute($readDeviceFrame->execute($frame));
        } catch (Throwable $exception) {
            report($exception);

            abort(404);
        }

        abort_unless(substr(hash('sha256', $bytes), 0, 16) === $renderId, 404);

        return response($bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) strlen($bytes),
            'ETag' => "\"{$renderId}\"",
        ]);
    }
}
