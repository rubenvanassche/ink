<?php

namespace App\Http\Controllers\Tesserae;

use App\Device\Enums\WakeReason;
use App\Http\Controllers\Controller;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use App\Tesserae\Actions\ServeTesseraeFrameAction;
use App\Tesserae\StatusReport;
use App\Tesserae\TesseraeFrame;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FramesController extends Controller
{
    public function show(Request $request, string $deviceId, ServeTesseraeFrameAction $serveFrame, LogTesseraeRequestAction $logRequest): Response
    {
        set_time_limit(0);

        /** @var TesseraeDevice $device */
        $device = $request->attributes->get('tesseraeDevice');
        $moment = CarbonImmutable::now();

        $ifNoneMatch = StatusReport::text($request->header('If-None-Match'));
        $button = StatusReport::text($request->query('button'));
        $buttonEventId = $this->eventId($request->query('button_event_id') ?? $request->query('event'));

        $served = $serveFrame->execute($device, $moment, $ifNoneMatch, $button, $buttonEventId);

        $logRequest->execute('frame', $deviceId, $moment, $served->status, [
            'firmware' => $device->firmware,
            'wake_reason' => $button === null ? WakeReason::Timer : WakeReason::Button,
            'if_none_match' => $ifNoneMatch,
            'etag' => $served->etag(),
            'slot_at' => $served->slot?->utc(),
            'frame' => $served->frame->directory,
            'rendered_on_request' => $served->renderedOnRequest,
            'extra' => array_filter([
                'answer' => $served->answer->value,
                'button' => $button,
                'button_event_id' => $buttonEventId,
            ], fn (mixed $value) => $value !== null),
        ]);

        return $this->response($served, $deviceId);
    }

    protected function response(TesseraeFrame $served, string $deviceId): Response
    {
        if ($served->renderId === null) {
            return response('', $served->status);
        }

        $url = route('tesserae.renders.show', [
            'deviceId' => $deviceId,
            'renderId' => $served->renderId,
            'frame' => $served->frame->directory,
        ]);

        $headers = [
            'ETag' => $served->etag(),
            'Content-Location' => $url,
            'Cache-Control' => 'no-cache',
        ];

        if ($served->status === 304) {
            return response('', 304, $headers);
        }

        return response()->json([
            'url' => $url,
            'format' => 'bin',
            'panel_w' => 1200,
            'panel_h' => 1600,
            'render_id' => $served->renderId,
            'renderer_id' => "familieframe__{$deviceId}",
            'button_wake_s' => 0,
        ], 200, $headers);
    }

    protected function eventId(mixed $value): ?int
    {
        if (! is_string($value)) {
            return null;
        }

        if (! preg_match('/^\d{1,18}$/', $value)) {
            return null;
        }

        return (int) $value;
    }
}
