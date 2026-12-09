<x-preview.layout title="Index">
    <style>
        table.status { border-collapse: collapse; background: #F4F2ED; max-width: 1200px; }
        table.status th, table.status td { padding: 5px 12px; border-bottom: 1px solid #D6D1C6; text-align: left; vertical-align: top; }
        table.status th { white-space: nowrap; }
        table.status td.bad, .bad-text { color: #9B1C1C; font-weight: 700; }
    </style>
    <h1>Familieframe preview</h1>
    <p class="muted">The frames with fake data, the design pages and the state of this server.</p>

    <h2>Status</h2>
    @php($timezone = $status->schedule->timezone)
    <table class="status">
        <tr>
            <th>Version</th>
            <td>{{ $status->version }}</td>
        </tr>
        <tr>
            <th>Data folder</th>
            <td><code>{{ $status->dataPath }}</code></td>
        </tr>
        <tr>
            <th>config.yaml</th>
            @if($status->configFile->isValid())
                <td>Valid</td>
            @else
                <td class="bad">Not valid, {{ $status->configFile->source === \App\DataDisk\Enums\ConfigFileSource::LastValidCopy ? 'the last valid version applies' : 'the built in defaults apply' }}. The errors are at the top of the page.</td>
            @endif
        </tr>
        <tr>
            <th>Schedule</th>
            <td>Every {{ $status->schedule->intervalMinutes }} minutes from {{ sprintf('%02d:00', $status->schedule->firstHour) }} to {{ sprintf('%02d:00', $status->schedule->lastHour) }}, {{ $timezone }} ({{ $status->schedule->slotsOn(now($timezone))->count() }} slots today)</td>
        </tr>
        <tr>
            <th>Battery cutoff</th>
            <td>{{ config('frame.battery.cutoff_mv') }} mV (readings under {{ config('frame.battery.plausible_min_mv') }} mV are ignored)</td>
        </tr>
        <tr>
            <th>Stored device frames</th>
            <td>{{ $status->deviceFrames }}, kept {{ config('frame.storage.keep_weeks') }} weeks</td>
        </tr>
        <tr>
            <th>Frames folder</th>
            <td>{{ \Illuminate\Support\Number::fileSize($status->framesBytes, precision: 1) }}</td>
        </tr>
        <tr>
            <th>Last device request</th>
            @if($status->databaseError !== null)
                <td class="bad">The database is not ready. Run <code>php artisan prepare-data-disk</code>. {{ $status->databaseError }}</td>
            @elseif($status->lastDeviceRequestAt === null)
                <td>None yet</td>
            @else
                <td>{{ $status->lastDeviceRequestAt->setTimezone($timezone)->format('D j M Y H:i:s') }} ({{ $status->lastDeviceRequestAt->locale('en')->diffForHumans() }}), see the <a href="{{ route('preview.deviceRequests.index') }}">device log</a></td>
            @endif
        </tr>
    </table>

    <h2>Calendars</h2>
    <p class="muted">
        Home Assistant: @if(blank($homeAssistantUrl))<b class="bad-text">HOME_ASSISTANT_URL is not set.</b>@else<code>{{ $homeAssistantUrl }}</code>,@endif
        @if($homeAssistantToken)token set.@else<b class="bad-text">HOME_ASSISTANT_TOKEN is not set.</b>@endif
        The scheduler refreshes every 15 minutes. See any week on the <a href="{{ route('preview.timeTravel.show') }}">time travel page</a>.
    </p>
    @if($calendars === null)
        <p class="note">The database is not ready, so the calendars cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @elseif($calendars === [])
        <p class="note">config.yaml lists no calendars. Add them under <code>calendars:</code>, as in the example.</p>
    @else
        <table class="status calendars">
            <tr>
                <th>Calendar</th>
                <th>Entity</th>
                <th>Stored events</th>
                <th>Last successful refresh</th>
                <th>Last error</th>
            </tr>
            @foreach($calendars as $calendar)
                <tr>
                    <td>{{ $calendar->label }} <span class="muted">({{ $calendar->colour }})</span></td>
                    <td><code>{{ $calendar->entity }}</code></td>
                    <td>{{ $calendar->events }}</td>
                    @if($calendar->refreshedAt === null)
                        <td class="bad">Never</td>
                    @else
                        <td>{{ $calendar->refreshedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $calendar->refreshedAt->locale('en')->diffForHumans() }}), {{ $calendar->refreshedFrom->setTimezone($timezone)->format('j M Y') }} to {{ $calendar->refreshedUntil->setTimezone($timezone)->format('j M Y') }}</td>
                    @endif
                    @if($calendar->error === null)
                        <td>None</td>
                    @else
                        <td @class(['bad' => $calendar->isFailing()])>{{ $calendar->failedAt->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $calendar->error }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Frames</h2>
    <ul>
        @foreach($slugs as $slug)
            <li><a href="{{ route('preview.frames.show', $slug) }}">{{ $slug }}</a></li>
        @endforeach
    </ul>

    <h2>Other pages</h2>
    <ul>
        <li><a href="{{ route('preview.timeTravel.show') }}">Time travel</a>: the frame for any date and hour, with the real calendar.</li>
        <li><a href="{{ route('preview.options.index') }}">Ink options</a>: every choice of the ink theme, rendered through the real pipeline.</li>
        <li><a href="{{ route('preview.catalogue.show') }}">Catalogue</a>: every date card and widget, in screen colours and in inks.</li>
        <li><a href="{{ route('preview.colourChart.show') }}">Colour chart</a>: the six inks, mixes of two inks and the named mixed colours, as a full frame.</li>
        <li><a href="{{ route('preview.faces.index') }}">Faces</a>: the sample photos dithered at the photo size of a frame.</li>
        <li><a href="{{ route('preview.icons.index') }}">Icons</a>: every icon in use, the redesign proposals and the weather set, in context and in inks.</li>
    </ul>

    <h2>How to read the ink pictures</h2>
    <ul>
        <li><b>Ink (measured)</b> paints each ink in its measured colour. It is honest, but looks dark on a monitor.</li>
        <li><b>Ink (adapted)</b> scales those colours so the white ink becomes screen white. This is closer to what your eye sees on the panel, because the eye adapts to the paper white.</li>
        <li>Dithered pictures are only correct at 1:1 pixel scale (or an exact multiple). Keep the browser zoom at 100%.</li>
    </ul>
</x-preview.layout>
