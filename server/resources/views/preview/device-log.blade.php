<x-preview.layout title="Device log">
    @php
        $duration = function (?int $seconds): string {
            if ($seconds === null) {
                return '';
            }

            return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        };
    @endphp
    <style>
        table.log { border-collapse: collapse; font-size: 13px; background: #F4F2ED; }
        table.log th, table.log td { padding: 4px 8px; border-bottom: 1px solid #D6D1C6; text-align: left; white-space: nowrap; vertical-align: top; }
        table.log th { background: #1F1D1A; color: #FFFFFF; position: sticky; top: 0; }
        table.log td.number { text-align: right; font-variant-numeric: tabular-nums; }
        table.log tr.failure td { background: #FDE2E1; }
        table.log tr.failure td:first-child { box-shadow: inset 4px 0 0 #C0392B; }
        .problems { color: #9B1C1C; font-weight: 700; white-space: normal; }
        .pages { display: flex; gap: 18px; margin: 12px 0; }
    </style>

    <h1>Device log</h1>
    <p class="muted" style="max-width: 1100px;">
        Every request to <code>GET /api/frame</code>, newest first, in {{ $timezone }} time. Rows marked red report a problem: the server could not produce a frame,
        the previous wake failed, the previous wake did not paint because the battery was below the cutoff, the chip restarted after a brownout, or wakes failed since the last good request.
        <b>Slept</b> is the time since the previous request of the same device; <b>Drift</b> compares it with the sleep the server asked for then, for timer wakes only. A request with a battery below the cutoff of the firmware gets 24 hours of sleep.
        Run <code>php artisan simulate-device</code> to add a request without the device.
    </p>

    @if($requests->isEmpty())
        <p class="note">No requests yet.</p>
    @else
        <table class="log">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Device</th>
                    <th>Firmware</th>
                    <th>Wake</th>
                    <th>Status</th>
                    <th>Frame served</th>
                    <th>ETag</th>
                    <th>Sleep asked</th>
                    <th>Slept</th>
                    <th>Drift</th>
                    <th>Battery</th>
                    <th>RSSI</th>
                    <th>Wi-Fi</th>
                    <th>Previous wake</th>
                    <th>Reset</th>
                    <th>Failed wakes</th>
                    <th>Problems</th>
                </tr>
            </thead>
            <tbody>
                @foreach($requests as $deviceRequest)
                    @php
                        $problems = $deviceRequest->problems();
                        $drift = $deviceRequest->sleepDriftSeconds();
                    @endphp
                    <tr @class(['failure' => $problems !== []])>
                        <td>{{ $deviceRequest->requested_at->setTimezone($timezone)->format('D j M H:i:s') }}</td>
                        <td>{{ $deviceRequest->device_id ?? '?' }}</td>
                        <td>{{ $deviceRequest->firmware }}</td>
                        <td>{{ $deviceRequest->wake_reason?->value ?? '?' }}</td>
                        <td class="number">{{ $deviceRequest->status }}</td>
                        <td>
                            @if($deviceRequest->frame !== null)
                                {{ $deviceRequest->slot_at?->setTimezone($timezone)->format('H:i') ?? 'Button press' }}
                                @if($deviceRequest->rendered_on_request)
                                    <span class="muted">(rendered on request)</span>
                                @endif
                                <a href="{{ (new App\Frame\Rendering\RenderedFrame($deviceRequest->frame))->url('ink-adapted.png') }}">picture</a>
                            @endif
                        </td>
                        <td><code title="{{ $deviceRequest->etag }}">{{ substr(trim((string) $deviceRequest->etag, '"'), 0, 8) }}</code></td>
                        <td class="number">{{ $duration($deviceRequest->sleep_seconds) }}@if($deviceRequest->sleepNote() !== null) <span class="muted">({{ $deviceRequest->sleepNote() }})</span>@endif</td>
                        <td class="number">{{ $duration($deviceRequest->seconds_since_previous) }}</td>
                        <td class="number">{{ $drift === null ? '' : sprintf('%+d s', $drift) }}</td>
                        <td class="number">{{ $deviceRequest->battery_mv === null ? '' : "{$deviceRequest->battery_mv} mV" }}</td>
                        <td class="number">{{ $deviceRequest->rssi === null ? '' : "{$deviceRequest->rssi} dBm" }}</td>
                        <td class="number">{{ $deviceRequest->wifi_ms === null ? '' : "{$deviceRequest->wifi_ms} ms" }}</td>
                        <td>{{ $deviceRequest->prev_result?->value }}{{ $deviceRequest->prev_awake_ms === null ? '' : ', '.number_format($deviceRequest->prev_awake_ms / 1000, 1).' s awake' }}</td>
                        <td>{{ $deviceRequest->reset_reason }}</td>
                        <td class="number">{{ $deviceRequest->failed_wakes }}</td>
                        <td class="problems">{{ implode(', ', $problems) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="pages">
            @if($requests->previousPageUrl())
                <a href="{{ $requests->previousPageUrl() }}">Newer requests</a>
            @endif
            @if($requests->nextPageUrl())
                <a href="{{ $requests->nextPageUrl() }}">Older requests</a>
            @endif
        </div>
    @endif
</x-preview.layout>
