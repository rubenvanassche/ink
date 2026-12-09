<x-preview.layout title="Device log">
    <style>
        table.log { border-collapse: collapse; font-size: 13px; background: #F4F2ED; }
        table.log th, table.log td { padding: 4px 8px; border-bottom: 1px solid #D6D1C6; text-align: left; white-space: nowrap; }
        table.log th { background: #1F1D1A; color: #FFFFFF; position: sticky; top: 0; }
        table.log td.number { text-align: right; font-variant-numeric: tabular-nums; }
        .pages { display: flex; gap: 18px; margin: 12px 0; }
    </style>

    <h1>Device log</h1>
    <p class="muted" style="max-width: 1100px;">
        Every request of the Tesserae firmware, newest first, in {{ $timezone }} time (<code>discover</code>, <code>frame</code> and <code>status</code>, see <code>docs/TESSERAE.md</code>).
        A wake makes two or three requests. The status post carries the battery, the signal and the sleep the server gave.
    </p>

    @if($requests->isEmpty())
        <p class="note">No requests yet.</p>
    @else
        <table class="log">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Device</th>
                    <th>Request</th>
                    <th>Firmware</th>
                    <th>Status</th>
                    <th>Frame</th>
                    <th>Sleep given</th>
                    <th>Battery</th>
                    <th>Signal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($requests as $deviceRequest)
                    <tr>
                        <td>{{ $deviceRequest->requested_at->setTimezone($timezone)->format('D j M H:i:s') }}</td>
                        <td>{{ $deviceRequest->device_id }}</td>
                        <td>{{ $deviceRequest->endpoint }}</td>
                        <td>{{ $deviceRequest->firmware }}</td>
                        <td class="number">{{ $deviceRequest->status }}</td>
                        <td>
                            @if($deviceRequest->frame !== null)
                                <a href="{{ (new App\Frame\Rendering\RenderedFrame($deviceRequest->frame))->url('ink-adapted.png') }}">{{ $deviceRequest->frame }}</a>
                            @endif
                        </td>
                        <td class="number">{{ $deviceRequest->sleep_seconds === null ? '' : sprintf('%d:%02d:%02d', intdiv($deviceRequest->sleep_seconds, 3600), intdiv($deviceRequest->sleep_seconds % 3600, 60), $deviceRequest->sleep_seconds % 60) }}</td>
                        <td class="number">{{ $deviceRequest->battery_mv === null ? '' : "{$deviceRequest->battery_mv} mV" }}</td>
                        <td class="number">{{ $deviceRequest->rssi === null ? '' : "{$deviceRequest->rssi} dBm" }}</td>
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
