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

    <h2>Weather</h2>
    <p class="muted">
        From Home Assistant, asked before every device render (at most once in five minutes). The frame uses the last answer while it is younger than {{ config('frame.weather.max_age_minutes') }} minutes.
        <code>php artisan inspect-home-assistant-weather</code> lists the entities to put under <code>weather:</code> in config.yaml. The <a href="{{ route('preview.bands.index') }}">bands page</a> shows how the band chooses its widgets.
    </p>
    <table class="status weather">
        <tr><th>Weather entity</th>
            @if(blank(config('frame.weather.entity')))
                <td><b class="bad-text">weather.entity is not set in config.yaml, so the frame has no weather.</b></td>
            @else
                <td><code>{{ config('frame.weather.entity') }}</code></td>
            @endif
        </tr>
        <tr><th>Last answer</th>
            @if($weather === null)
                <td>None yet</td>
            @else
                <td>{{ $weather->fetchedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $weather->fetchedAt->locale('en')->diffForHumans() }}): {{ \App\Frame\Widgets\Text::degrees($weather->current?->temperature) }}, {{ count($weather->hours) }} hours, {{ count($weather->days) }} days, rain radar {{ $weather->rain === null ? 'unknown' : count($weather->rain->steps).' steps of '.$weather->rain->stepMinutes.' minutes' }}, warnings {{ $weather->warnings === null ? 'unknown' : count($weather->warnings) }}, pollen {{ $weather->pollen === null ? 'unknown' : count($weather->pollen).' plants' }}, air quality {{ $weather->airQualityIndex === null ? 'unknown' : "{$weather->airQualityIndex} on the European scale" }}, gust now {{ $weather->current?->windGust === null ? 'unknown' : round($weather->current->windGust).' km/h' }}</td>
            @endif
        </tr>
        <tr><th>Problems</th><td @class(['bad' => $weather?->problems])>{{ $weather?->problems ? implode(' ', $weather->problems) : 'None' }}</td></tr>
        <tr><th>Last error</th>
            @if($weatherError === null)
                <td>None</td>
            @else
                <td class="bad">{{ \Carbon\CarbonImmutable::parse($weatherError['at'])->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $weatherError['message'] }}</td>
            @endif
        </tr>
    </table>

    <h2>Groceries</h2>
    <p class="muted">
        The open items of a to-do list in Home Assistant, asked before every device render (at most once in five minutes). The frame uses the last answer while it is younger than {{ config('frame.groceries.max_age_minutes') }} minutes.
        Boodschappen appears from {{ config('frame.groceries.minimum') }} to {{ config('frame.groceries.maximum') }} items: up to three by name, more as a count.
        <code>php artisan inspect-home-assistant-household</code> lists the to-do lists to put under <code>groceries:</code> in config.yaml.
    </p>
    <table class="status groceries">
        <tr><th>To-do entity</th>
            @if(blank(config('frame.groceries.entity')))
                <td><b class="bad-text">groceries.entity is not set in config.yaml, so Boodschappen does not appear.</b></td>
            @else
                <td><code>{{ config('frame.groceries.entity') }}</code></td>
            @endif
        </tr>
        <tr><th>Last answer</th>
            @if($groceries === null)
                <td>None yet</td>
            @else
                <td>{{ $groceries->fetchedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $groceries->fetchedAt->locale('en')->diffForHumans() }}): {{ count($groceries->items) }} open items in <code>{{ $groceries->entity }}</code></td>
            @endif
        </tr>
        <tr><th>Last error</th>
            @if($groceriesError === null)
                <td>None</td>
            @else
                <td class="bad">{{ \Carbon\CarbonImmutable::parse($groceriesError['at'])->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $groceriesError['message'] }}</td>
            @endif
        </tr>
    </table>

    <h2>Garbage</h2>
    <p class="muted">
        The collections of the next two weeks from a calendar in Home Assistant, asked before a device render at most once an hour. The frame uses the last answer while it is younger than {{ intdiv(config('frame.garbage.max_age_minutes'), 60) }} hours.
        Afval appears {{ config('frame.garbage.days_before') }} {{ config('frame.garbage.days_before') === 1 ? 'day' : 'days' }} before a collection (higher from {{ config('frame.garbage.evening_from_hour') }}:00), never on the collection day itself.
    </p>
    <table class="status garbage">
        <tr><th>Calendar entity</th>
            @if(blank(config('frame.garbage.entity')))
                <td><b class="bad-text">garbage.entity is not set in config.yaml, so Afval does not appear.</b></td>
            @else
                <td><code>{{ config('frame.garbage.entity') }}</code>@if(config('frame.garbage.ignore') !== []), leaving out {{ implode(', ', config('frame.garbage.ignore')) }}@endif</td>
            @endif
        </tr>
        <tr><th>Last answer</th>
            @if($garbage === null)
                <td>None yet</td>
            @else
                <td>{{ $garbage->fetchedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $garbage->fetchedAt->locale('en')->diffForHumans() }}):
                    @forelse(collect($garbage->collections)->groupBy('date') as $date => $collections)
                        {{ \Carbon\CarbonImmutable::parse($date)->format('D j M') }} {{ $collections->map(fn ($collection) => $collection->isIgnored() ? "({$collection->type})" : $collection->name())->implode(', ') }}@if(! $loop->last);@endif
                    @empty
                        no collections in the next two weeks
                    @endforelse
                </td>
            @endif
        </tr>
        <tr><th>Last error</th>
            @if($garbageError === null)
                <td>None</td>
            @else
                <td class="bad">{{ \Carbon\CarbonImmutable::parse($garbageError['at'])->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $garbageError['message'] }}</td>
            @endif
        </tr>
    </table>

    <h2>Notifications</h2>
    <p class="muted">
        @if(blank(config('frame.notifications.service')))
            <b>Off:</b> notifications.service is not set in config.yaml, so nothing is sent or stored.
        @else
            Sent through <code>{{ config('frame.notifications.service') }}</code>.
        @endif
        The scheduler checks every five minutes: a device that has not called in for {{ config('frame.notifications.silent_after_minutes') }} minutes of the schedule's hours, and a battery below {{ config('frame.battery.widget_below_mv') }} mV (the Batterij widget). Each notifies once, and again only after it cleared. Nothing goes out outside the schedule's hours.
        <code>php artisan send-test-notification</code> sends a test.
    </p>
    @if($alerts === null)
        <p class="note">The database is not ready, so the notifications cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @else
        <table class="status notifications">
            <tr>
                <th>Condition</th>
                <th>Now</th>
                <th>Last time</th>
            </tr>
            @foreach($alerts as $alert)
                <tr>
                    <td>{{ $alert['condition']->label() }}</td>
                    <td @class(['bad' => $alert['message'] !== null])>{{ $alert['message'] ?? 'Fine' }}</td>
                    @if($alert['latest'] === null)
                        <td>Never</td>
                    @else
                        @php($latest = $alert['latest'])
                        <td @class(['bad' => $latest->error !== null && $latest->notified_at === null])>
                            Raised {{ $latest->raised_at->setTimezone($timezone)->format('D j M Y H:i') }},
                            {{ $latest->notified_at === null ? 'not notified' : 'notified '.$latest->notified_at->setTimezone($timezone)->format('D j M H:i') }}{{ $latest->error !== null && $latest->notified_at === null ? " ({$latest->error})" : '' }},
                            {{ $latest->cleared_at === null ? 'still open' : 'cleared '.$latest->cleared_at->setTimezone($timezone)->format('D j M H:i') }}
                        </td>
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
                <th>Found at the last change</th>
                <th>Last successful sync</th>
                <th>Last error</th>
            </tr>
            @foreach($contacts as $account)
                <tr>
                    <td>Account {{ $account->number }}</td>
                    @if($account->missingVariables !== [])
                        <td class="bad" colspan="4">{{ implode(' and ', $account->missingVariables) }} {{ count($account->missingVariables) === 1 ? 'is' : 'are' }} not set.</td>
                    @else
                        <td>{{ $account->birthdays }}</td>
                        @if($account->changedAt === null)
                            <td>Nothing yet</td>
                        @else
                            <td @class(['bad' => $account->problems !== [] || $account->skippedBirthdays > 0])>{{ implode(' ', array_filter([
                                "{$account->cardsWithBirthday} contacts with a birthday.",
                                filled($list) ? "{$list}: {$account->listMembers} members, {$account->listBirthdays} with a birthday." : null,
                                filled($familyList) ? "{$familyList}: {$account->familyListMembers} members, {$account->familyListBirthdays} with a birthday." : null,
                                $account->skippedBirthdays > 0 ? "{$account->skippedBirthdays} birthdays could not be read (see the log)." : null,
                                ...$account->problems,
                            ])) }}</td>
                        @endif
                        @if($account->syncedAt === null)
                            <td class="bad">Never</td>
                        @else
                            <td>{{ $account->syncedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $account->syncedAt->locale('en')->diffForHumans() }}), last change stored {{ $account->changedAt->setTimezone($timezone)->format('j M Y H:i') }}</td>
                        @endif
                        @if($account->error === null)
                            <td>None</td>
                        @else
                            <td @class(['bad' => $account->isFailing()])>{{ $account->failedAt->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $account->error }}</td>
                        @endif
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Photos</h2>
    <p class="muted">
        The photos at the top of the frame come from the iCloud shared albums of <code>photos.albums</code> in config.yaml, mirrored to the photos folder of the data disk.
        A device frame draws a random photo, every usable photo once before any repeats; the same picture in two albums counts once. Videos are skipped.
        <a href="{{ route('preview.photos.index') }}">Photos</a> shows every photo with its faces, its crop, why it is skipped and the "never show" button.
        The scheduler syncs every night at 04:30; <code>php artisan sync-photos</code> syncs now.
    </p>
    @if($photos === null)
        <p class="note">The database is not ready, so the photos cannot be shown. Run <code>php artisan prepare-data-disk</code>.</p>
    @elseif($photos === [])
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
                    <td>{{ $album->label() }}</td>
                    <td>{{ implode(' ', array_filter([
                        "{$album->photos} photos.",
                        $album->skippedVideos > 0 ? "{$album->skippedVideos} videos skipped." : null,
                        $album->skippedUnreadable > 0 ? "{$album->skippedUnreadable} without a readable JPEG skipped." : null,
                    ])) }}</td>
                    @if($album->syncedAt === null)
                        <td class="bad">Never</td>
                    @else
                        <td>{{ $album->syncedAt->setTimezone($timezone)->format('D j M Y H:i') }} ({{ $album->syncedAt->locale('en')->diffForHumans() }})@if($album->changedAt !== null), last change {{ $album->changedAt->setTimezone($timezone)->format('j M Y H:i') }}@endif</td>
                    @endif
                    @if($album->error === null)
                        <td>None</td>
                    @else
                        <td @class(['bad' => $album->isFailing()])>{{ $album->failedAt->setTimezone($timezone)->format('D j M Y H:i') }}: {{ $album->error }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif
    @if($photosWaitingForCleanup > 0)
        <p class="note">{{ $photosWaitingForCleanup }} photos of albums no longer in config.yaml are deleted by the next sync that reads every album.</p>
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
        <li><a href="{{ route('preview.photos.index') }}">Photos</a>: every photo the frame chooses from, with its faces, its crop, the cropped result, why it is skipped and the "never show" button.</li>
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
