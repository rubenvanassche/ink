<x-preview.layout title="Status">
    <style>
        table.status { border-collapse: collapse; background: #F4F2ED; max-width: 1200px; }
        table.status th, table.status td { padding: 5px 12px; border-bottom: 1px solid #D6D1C6; text-align: left; vertical-align: top; }
        table.status th { white-space: nowrap; }
        table.status td.bad, .bad-text { color: #9B1C1C; font-weight: 700; }
    </style>
    <h1>Familieframe preview</h1>
    <p class="muted">The state of this server and of every source the frame reads.</p>

    <h2>Status</h2>
    @php($timezone = $schedule->timezone)
    <table class="status">
        <tr>
            <th>Version</th>
            <td>{{ config('frame.version') ?: 'development' }}</td>
        </tr>
        <tr>
            <th>Data folder</th>
            <td><code>{{ config('frame.data_path') }}</code></td>
        </tr>
        <tr>
            <th>config.yaml</th>
            @if($configFile->isValid())
                <td>Valid</td>
            @else
                <td class="bad">Not valid, {{ $configFile->lastValidAt === null ? 'the built in defaults apply' : 'the last valid version applies' }}. The errors are at the top of the page.</td>
            @endif
        </tr>
        @if($configFile->warnings !== [])
            <tr>
                <th>Ignored keys</th>
                <td>{{ implode(' ', $configFile->warnings) }}</td>
            </tr>
        @endif
        <tr>
            <th>Schedule</th>
            <td>Every {{ $schedule->intervalMinutes }} minutes from {{ sprintf('%02d:00', $schedule->firstHour) }} to {{ sprintf('%02d:00', $schedule->lastHour) }}, {{ $timezone }} ({{ $schedule->slotsOn(now($timezone))->count() }} slots today). Device frames are kept {{ config('frame.keep_weeks') }} weeks.</td>
        </tr>
        <tr>
            <th>Last device request</th>
            @if($lastDeviceRequestAt === false)
                <td class="bad">The database is not ready. Run <code>php artisan prepare-data-disk</code>.</td>
            @elseif($lastDeviceRequestAt === null)
                <td>None yet</td>
            @else
                <td>{{ $lastDeviceRequestAt->setTimezone($timezone)->format('D j M Y H:i:s') }} ({{ $lastDeviceRequestAt->locale('en')->diffForHumans() }}), see the <a href="{{ route('preview.deviceRequests.index') }}">device log</a></td>
            @endif
        </tr>
        @if($renderFailure)
            <tr>
                <th>Last render</th>
                <td class="bad">Failed {{ \Carbon\CarbonImmutable::parse($renderFailure['at'])->setTimezone($timezone)->format('D j M Y H:i') }} for <code>{{ $renderFailure['frame'] }}</code>: {{ $renderFailure['message'] }} The panel keeps the frame it shows until a render succeeds.</td>
            </tr>
        @endif
    </table>

    <h2>Calendars</h2>
    <p class="muted">
        Home Assistant: @if(blank($homeAssistantUrl))<b class="bad-text">HOME_ASSISTANT_URL is not set.</b>@else<code>{{ $homeAssistantUrl }}</code>,@endif
        @if($homeAssistantToken)token set.@else<b class="bad-text">HOME_ASSISTANT_TOKEN is not set.</b>@endif
        The scheduler refreshes every 15 minutes. See any week on the <a href="{{ route('preview.timeTravel.show') }}">time travel page</a>.
    </p>
    @if($calendars === null)
        <p class="note">The database is not ready, so the calendars cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @elseif($calendars->isEmpty())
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
                    <td>{{ $calendar->source()->label }} <span class="muted">({{ $calendar->source()->color->inkName() }})</span></td>
                    <td><code>{{ $calendar->entity_id }}</code></td>
                    <td>{{ $calendar->events_count }}</td>
                    @if($calendar->refreshed_at === null)
                        <td class="bad">Never</td>
                    @else
                        <td>{{ $calendar->refreshed_at->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $calendar->refreshed_at->locale('en')->diffForHumans() }}), {{ $calendar->refreshed_from->setTimezone($timezone)->format('j M Y') }} to {{ $calendar->refreshed_until->setTimezone($timezone)->format('j M Y') }}</td>
                    @endif
                    @if($calendar->error === null)
                        <td>None</td>
                    @else
                        <td @class(['bad' => $calendar->isFailing()])>{{ $calendar->failed_at->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $calendar->error }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Weather, groceries and garbage</h2>
    <p class="muted">
        From Home Assistant, asked before every device render: the weather and the shopping list at most once in five minutes, the garbage collections at most once an hour.
        When Home Assistant fails, the frame keeps the last answer for 3 hours (weather), 90 minutes (groceries) or two days (garbage). The log has the details of every failure.
        Boodschappen appears from {{ config('frame.groceries.minimum') }} to {{ config('frame.groceries.maximum') }} items. Afval appears {{ config('frame.garbage.days_before') }} {{ config('frame.garbage.days_before') === 1 ? 'day' : 'days' }} before a collection (higher from {{ config('frame.garbage.evening_from_hour') }}:00).
    </p>
    @if($sources === [])
        <p class="note">The database is not ready, so the answers of Home Assistant cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @else
        <table class="status sources">
            <tr>
                <th>Source</th>
                <th>Entity</th>
                <th>Last answer</th>
                <th>Last error</th>
            </tr>
            @foreach($sources as $name => $source)
                @php($entity = config('frame.'.strtolower($name).'.entity'))
                @php($answer = $source['answer'])
                <tr>
                    <td>{{ $name }}</td>
                    @if(blank($entity))
                        <td><b class="bad-text">{{ strtolower($name) }}.entity is not set in config.yaml.</b></td>
                    @else
                        <td><code>{{ $entity }}</code></td>
                    @endif
                    @if($answer === null)
                        <td>None</td>
                    @else
                        <td>{{ $answer->fetchedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $answer->fetchedAt->locale('en')->diffForHumans() }}):
                            @switch($name)
                                @case('Weather')
                                    {{ \App\Frame\Widgets\Text::degrees($answer->current?->temperature) }}, {{ count($answer->hours) }} hours, {{ count($answer->days) }} days, rain radar {{ $answer->rain === null ? 'unknown' : count($answer->rain->steps).' steps' }}, warnings {{ $answer->warnings === null ? 'unknown' : count($answer->warnings) }}, pollen {{ $answer->pollen === null ? 'unknown' : count($answer->pollen).' plants' }}, air quality {{ $answer->airQualityIndex ?? 'unknown' }}, gust now {{ $answer->current?->windGust === null ? 'unknown' : round($answer->current->windGust).' km/h' }}
                                    @break
                                @case('Groceries')
                                    {{ count($answer->items) }} open items
                                    @break
                                @default
                                    @forelse(collect($answer->collections)->groupBy('date') as $date => $collections)
                                        {{ \Carbon\CarbonImmutable::parse($date)->format('D j M') }} {{ $collections->map(fn ($collection) => $collection->isIgnored() ? "({$collection->type})" : $collection->name())->implode(', ') }}@if(! $loop->last);@endif
                                    @empty
                                        no collections in the next two weeks
                                    @endforelse
                            @endswitch
                        </td>
                    @endif
                    @if($source['error'] === null)
                        <td>None</td>
                    @else
                        <td class="bad">{{ \Carbon\CarbonImmutable::parse($source['error']['at'])->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $source['error']['message'] }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Contacts</h2>
    @php($list = config('frame.contacts.list'))
    @php($familyList = config('frame.contacts.family_list'))
    <p class="muted">
        Birthdays of the iCloud contacts, read over CardDAV:
        @if(blank($list))<b class="bad-text">contacts.list is not set in config.yaml.</b>@else the members of the list <b>{{ $list }}</b> show with the cake,@endif
        @if(blank($familyList))<b class="bad-text">contacts.family_list is not set in config.yaml.</b>@else the members of <b>{{ $familyList }}</b> also get the "Verjaardag in huis" card.@endif
        The {{ count(config('frame.birthdays')) }} birthdays under <code>birthdays:</code> in config.yaml show as well; the same name on the same day shows once.
        The scheduler syncs every night at 04:00; <code>php artisan sync-contacts</code> syncs now.
    </p>
    @if($contacts === null)
        <p class="note">The database is not ready, so the contacts cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @elseif($contacts === [])
        <p class="note">No iCloud account is set, so the birthdays come from config.yaml only. Add <code>ICLOUD_1_USERNAME</code> and <code>ICLOUD_1_APP_PASSWORD</code> to the environment.</p>
    @else
        <table class="status contacts">
            <tr>
                <th>Account</th>
                <th>Stored birthdays</th>
                <th>Last successful sync</th>
                <th>Last error</th>
            </tr>
            @foreach($contacts as $account)
                <tr>
                    <td>Account {{ $account['number'] }}</td>
                    <td>{{ $account['birthdays'] }}</td>
                    @if($account['synced_at'] === null)
                        <td class="bad">Never</td>
                    @else
                        <td>{{ \Carbon\CarbonImmutable::parse($account['synced_at'])->setTimezone($timezone)->format('D j M Y H:i') }}</td>
                    @endif
                    @if($account['error'] === null)
                        <td>None</td>
                    @else
                        <td class="bad">{{ \Carbon\CarbonImmutable::parse($account['failed_at'])->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $account['error'] }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Photos</h2>
    <p class="muted">
        The photos at the top of the frame come from the iCloud shared albums of <code>photos.albums</code> in config.yaml, mirrored to the photos folder of the data disk.
        Every usable photo shows once in a random order before any repeats; the same picture in two albums counts once. Videos are skipped.
        <a href="{{ route('preview.photos.index') }}">Photos</a> shows every photo with its faces, its crop and the "never show" button.
        The scheduler syncs every night at 04:30; <code>php artisan sync-photos</code> syncs now.
    </p>
    @if($photos === null)
        <p class="note">The database is not ready, so the photos cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @elseif($photos->isEmpty())
        <p class="note">No album is set in <code>photos.albums</code>, so the frame shows the sample photos.</p>
    @else
        <table class="status photos">
            <tr>
                <th>Album</th>
                <th>Photos</th>
                <th>Last successful sync</th>
                <th>Last error</th>
            </tr>
            @foreach($photos as $album)
                <tr>
                    <td>{{ $album->name ?? "Album {$loop->iteration}" }}</td>
                    <td>{{ $album->photos_count ?? 0 }}</td>
                    @if($album->synced_at === null)
                        <td class="bad">Never</td>
                    @else
                        <td>{{ $album->synced_at->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $album->synced_at->locale('en')->diffForHumans() }})</td>
                    @endif
                    @if($album->error === null)
                        <td>None</td>
                    @else
                        <td @class(['bad' => $album->isFailing()])>{{ $album->failed_at->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $album->error }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>How to read the ink pictures</h2>
    <ul>
        <li><b>Ink (measured)</b> paints each ink in its measured colour. It is honest, but looks dark on a monitor.</li>
        <li><b>Ink (adapted)</b> scales those colours so the white ink becomes screen white. This is closer to what your eye sees on the panel, because the eye adapts to the paper white.</li>
        <li>Dithered pictures are only correct at 1:1 pixel scale (or an exact multiple). Keep the browser zoom at 100%.</li>
    </ul>
</x-preview.layout>
