<x-preview.layout title="Config">
    <style>
        table.status { border-collapse: collapse; background: #F4F2ED; max-width: 1200px; }
        table.status th, table.status td { padding: 5px 12px; border-bottom: 1px solid #D6D1C6; text-align: left; vertical-align: top; }
        table.status th { white-space: nowrap; }
        table.status td.bad { color: #9B1C1C; font-weight: 700; }
        table.values td:nth-child(2) { overflow-wrap: anywhere; }
        table.values tr.from-file td:nth-child(3) { font-weight: 600; }
        .prose { max-width: 900px; }
        .prose li { margin-bottom: 4px; }
        .group { display: grid; grid-template-columns: minmax(0, 1fr) 440px; gap: 8px 28px; max-width: 1200px; margin-top: 28px; }
        .group h3 { grid-column: 1 / -1; margin: 0; }
        .group dl { margin: 0; }
        .group pre.yaml { align-self: start; }
        .group dt { margin-top: 8px; }
        .group dd { margin: 2px 0 0 18px; }
    </style>

    <h1>Config</h1>
    <p class="muted">The configuration file of this server, the values the server uses, and how to change them.</p>

    <h2>Current config</h2>
    <table class="status">
        <tr>
            <th>File</th>
            <td><code>config.yaml</code> in the data folder <code>{{ config('frame.data_path') }}</code></td>
        </tr>
        <tr>
            <th>State</th>
            @if($configFile->isValid())
                <td>Valid</td>
            @else
                <td class="bad">Not valid, {{ $configFile->lastValidAt === null ? 'the built in defaults apply' : 'the last valid version applies' }}. The errors are at the top of the page.</td>
            @endif
        </tr>
        <tr>
            <th>Ignored keys</th>
            @if($configFile->warnings === [])
                <td>None</td>
            @else
                <td>
                    {{ count($configFile->warnings) }} {{ \Illuminate\Support\Str::plural('key', count($configFile->warnings)) }} the server does not know. You can delete {{ count($configFile->warnings) === 1 ? 'it' : 'them' }}.
                    <ul class="ignored">
                        @foreach($configFile->warnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </td>
            @endif
        </tr>
    </table>

    <h3 style="margin-top: 24px;">The file on disk</h3>
    <p class="muted">The links of the photo albums show without their code, because anyone with a link sees the photos.</p>
    @if($contents === null)
        <p class="note">There is no config.yaml. Run <code>php artisan prepare-data-disk</code> to write the example.</p>
    @else
        <x-preview.yaml :code="$contents" />
    @endif

    <h3 style="margin-top: 24px;">Values in effect</h3>
    <p class="muted">
        Every key with the value the server uses now. A key the file does not set has its built in default.
        @unless($configFile->isValid())
            The file has errors, so these values come from {{ $configFile->lastValidAt === null ? 'the built in defaults' : 'the last valid version' }}.
        @endunless
    </p>
    <table class="status values">
        <tr>
            <th>Key</th>
            <th>Value in effect</th>
            <th>From</th>
        </tr>
        @foreach($settings as $key => $setting)
            <tr @class(['from-file' => $setting['fromFile']])>
                <td><code>{{ $key }}</code></td>
                <td><x-preview.yaml :code="$setting['value']" inline /></td>
                <td>{{ $setting['fromFile'] ? ($configFile->isValid() ? 'config.yaml' : 'last valid version') : 'default' }}</td>
            </tr>
        @endforeach
    </table>

    <h2>How config.yaml works</h2>
    <ul class="prose">
        <li>The file is <code>config.yaml</code> in the data folder. On the NAS that is the folder mounted as <code>/data</code> (<code>FAMILIEFRAME_DATA</code> in <code>.env</code>). The server writes the example when there is no file.</li>
        <li>Every page request and every scheduled command reads the file again when it starts. A change applies at the next request, without a restart. The scheduler container starts every scheduled command as a new process, so it picks up a change within a minute.</li>
        <li>A device frame that was already rendered keeps its picture: the scheduler renders a slot up to 5 minutes ahead, and a frame keeps the date card of its first render of the day. The next slot shows the change.</li>
        <li>Every key is optional. A key you leave out keeps its built in default.</li>
        <li>When the file has a mistake, every preview page shows a red banner with the error, and the server keeps using the last valid version (<code>config.last-valid.yaml</code> next to the file). Without an earlier valid version, the built in defaults apply.</li>
        <li>A key the server does not know is ignored. This page lists it, and the other pages show a short warning.</li>
        <li>Passwords and tokens never go in this file. They are environment variables of the <code>ink-web</code> and <code>ink-scheduler</code> services in the compose file (set in <code>.env</code>). The links of the photo albums are the one exception, so keep this file private.</li>
    </ul>

    <h3>Environment variables</h3>
    <ul class="prose">
        <li><code>HOME_ASSISTANT_URL</code>, <code>HOME_ASSISTANT_TOKEN</code> and <code>HOME_ASSISTANT_TIMEOUT</code>: the address and the long lived access token of Home Assistant, for the calendars, the weather, the groceries and the garbage.</li>
        <li><code>ICLOUD_1_USERNAME</code> and <code>ICLOUD_1_APP_PASSWORD</code>, <code>ICLOUD_2_USERNAME</code> and <code>ICLOUD_2_APP_PASSWORD</code>: up to two iCloud accounts whose contacts hold birthdays.</li>
        <li><code>CHROME_HOST</code>, <code>CHROME_PORT</code>, <code>CHROME_APP_URL</code> and <code>CHROME_TIMEOUT</code>: how the server reaches Chrome, and how Chrome reaches the server.</li>
        <li><code>FAMILIEFRAME_DATA_PATH</code>: the data folder inside the container. <code>FAMILIEFRAME_VERSION</code>: the version, set when the image is built.</li>
        <li><code>APP_KEY</code>: the key of the app.</li>
    </ul>

    <h2>Keys</h2>
    <p class="muted prose">Every key config.yaml accepts, grouped as in the example file. A key with <code>*</code> is a field of each item of a list.</p>

    <section class="group">
        <h3>Timezone and schedule</h3>
        <dl>
            <x-preview.config-key :$settings name="timezone" type="Timezone name">The timezone of the schedule, the footer and the device log.</x-preview.config-key>
            <x-preview.config-key :$settings name="schedule.first_hour" type="Integer from 0 to 23">The hour of the first slot of the day, local time.</x-preview.config-key>
            <x-preview.config-key :$settings name="schedule.last_hour" type="Integer from 0 to 23, after first_hour">The hour of the last slot of the day.</x-preview.config-key>
            <x-preview.config-key :$settings name="schedule.interval_minutes" type="Integer from 5 to 1440">The minutes between two slots. The device wakes at every slot.</x-preview.config-key>
        </dl>
        <x-preview.yaml>timezone: Europe/Brussels
schedule:
  first_hour: 6
  last_hour: 22
  interval_minutes: 30</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Calendars</h3>
        <dl>
            <x-preview.config-key :$settings name="calendars" type="List">The calendars on the frame, from Home Assistant, in the order of the legend. When an event is in two calendars, the one higher up gives its colour.</x-preview.config-key>
            <x-preview.config-key :$settings name="calendars.*.entity" type="Required, a calendar entity id or a list of them">A list puts several calendars under one legend entry.</x-preview.config-key>
            <x-preview.config-key :$settings name="calendars.*.label" type="Required, text up to 40 characters, unique">The name in the legend.</x-preview.config-key>
            <x-preview.config-key :$settings name="calendars.*.colour" type="Required, {{ implode(', ', \App\Frame\Data\Enums\CalendarColor::inkNames()) }}">The ink. Two calendars may share one.</x-preview.config-key>
        </dl>
        <x-preview.yaml>calendars:
  - entity: calendar.home
    label: Home
    colour: black
  - entity:
      - calendar.school
      - calendar.football
    label: Kids
    colour: green</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Event rules</h3>
        <dl>
            <x-preview.config-key :$settings name="event_rules" type="List">Rules on event titles. The first rule that matches wins. Each rule does one thing: hide, name or icon.</x-preview.config-key>
            <x-preview.config-key :$settings name="event_rules.*.match" type="Required, a regular expression">Matches the title. It ignores case unless the pattern starts with <code>(?-i)</code>.</x-preview.config-key>
            <x-preview.config-key :$settings name="event_rules.*.hide" type="true">Hides the event.</x-preview.config-key>
            <x-preview.config-key :$settings name="event_rules.*.name" type="Text up to 40 characters">Shows this short name instead of the title.</x-preview.config-key>
            <x-preview.config-key :$settings name="event_rules.*.icon" type="broom">Shows the broom in the day cell instead of the event.</x-preview.config-key>
            <x-preview.config-key :$settings name="event_rules.*.calendar" type="A calendar entity id or a label">Limits the rule to one calendar.</x-preview.config-key>
        </dl>
        <x-preview.yaml>event_rules:
  - match: '^(PMD|Paper)'
    hide: true
  - match: 'cleaning'
    icon: broom
  - match: '^Practice'
    calendar: Kids
    name: Football</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Birthdays and wedding day</h3>
        <dl>
            <x-preview.config-key :$settings name="birthdays" type="List">Birthdays, shown with the small cake on the day, next to the birthdays of the contacts.</x-preview.config-key>
            <x-preview.config-key :$settings name="birthdays.*.name" type="Required, text up to 40 characters">The name on the frame.</x-preview.config-key>
            <x-preview.config-key :$settings name="birthdays.*.date" type="Required, YYYY-MM-DD or MM-DD">The birth date, or only the month and day.</x-preview.config-key>
            <x-preview.config-key :$settings name="birthdays.*.family" type="true or false">Someone who lives in the house. The day also gets the "Verjaardag in huis" date card.</x-preview.config-key>
            <x-preview.config-key :$settings name="wedding_day" type="YYYY-MM-DD or MM-DD">The wedding day of the house, for the "Trouwdag" date card. Leave it out for no card.</x-preview.config-key>
        </dl>
        <x-preview.yaml>birthdays:
  - name: Grandma
    date: 1950-01-20
  - name: Lotte
    date: 2016-06-12
    family: true
wedding_day: 09-11</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Contacts</h3>
        <dl>
            <x-preview.config-key :$settings name="contacts.list" type="Text up to 100 characters">A list (group) in iCloud Contacts. Its members show with the cake.</x-preview.config-key>
            <x-preview.config-key :$settings name="contacts.family_list" type="Text up to 100 characters, not the same as list">A list whose members live in the house. They also get the "Verjaardag in huis" date card.</x-preview.config-key>
            <x-preview.config-key :$settings name="contacts.labels" type="List">Another name for a contact. A contact shows with its first name otherwise.</x-preview.config-key>
            <x-preview.config-key :$settings name="contacts.labels.*.contact" type="Required, the full name as Contacts shows it">The contact.</x-preview.config-key>
            <x-preview.config-key :$settings name="contacts.labels.*.label" type="Required, text up to 40 characters">The name on the frame.</x-preview.config-key>
        </dl>
        <x-preview.yaml>contacts:
  list: Frame
  family_list: Frame family
  labels:
    - contact: John Smith
      label: Uncle John</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Location</h3>
        <dl>
            <x-preview.config-key :$settings name="location.latitude" type="Number from -90 to 90">The place of the house, for sunrise, sunset and daylight.</x-preview.config-key>
            <x-preview.config-key :$settings name="location.longitude" type="Number from -180 to 180">See latitude.</x-preview.config-key>
        </dl>
        <x-preview.yaml>location:
  latitude: 51.05
  longitude: 3.72</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Weather</h3>
        <dl>
            <x-preview.config-key :$settings name="weather.entity" type="A weather entity id">The current weather and the forecast, best from the KMI integration. Leave a weather key out and its widget does not appear.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.rain_entity" type="A weather entity id">The KMI entity for the rain radar of the next two hours.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.warning_entity" type="A binary_sensor entity id">The warning sensor of KMI.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.uv_entity" type="A weather entity id">A weather entity with a UV index in its hourly forecast, such as Met.no.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.pollen" type="List">The pollen sensors of KMI, one per plant.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.pollen.*.plant" type="Required, els, es, berk, gras, hazelaar, bijvoet or eik, each once">The plant.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.pollen.*.entity" type="Required, a sensor entity id">Its sensor.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.air_quality_entity" type="A sensor entity id">The air quality index of OpenWeatherMap (mode air_pollution), for the Lucht widget.</x-preview.config-key>
            <x-preview.config-key :$settings name="weather.gust_entity" type="A sensor entity id">The wind gusts of OpenWeatherMap (mode current), for the Wind widget.</x-preview.config-key>
        </dl>
        <x-preview.yaml>weather:
  entity: weather.home
  rain_entity: weather.home
  warning_entity: binary_sensor.home_warning
  uv_entity: weather.forecast_home
  pollen:
    - plant: gras
      entity: sensor.home_grass_pollen
  air_quality_entity: sensor.home_air_quality_index
  gust_entity: sensor.home_wind_gust</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Groceries</h3>
        <dl>
            <x-preview.config-key :$settings name="groceries.entity" type="A todo entity id">The shopping list for the Boodschappen widget, such as the list of Bring!.</x-preview.config-key>
            <x-preview.config-key :$settings name="groceries.minimum" type="Integer from 1 to 100">Boodschappen appears from this many open items.</x-preview.config-key>
            <x-preview.config-key :$settings name="groceries.maximum" type="Integer from 1 to 100, at least minimum">Boodschappen appears up to this many open items.</x-preview.config-key>
        </dl>
        <x-preview.yaml>groceries:
  entity: todo.shopping
  minimum: 2
  maximum: 10</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Garbage</h3>
        <dl>
            <x-preview.config-key :$settings name="garbage.entity" type="A calendar entity id">The garbage calendar for the Afval widget, with an all day event per waste type and collection day.</x-preview.config-key>
            <x-preview.config-key :$settings name="garbage.days_before" type="Integer from 0 to 7">Afval shows this many days before a collection (1 is the day before).</x-preview.config-key>
            <x-preview.config-key :$settings name="garbage.evening_from_hour" type="Integer from 0 to 23">From this hour Afval scores higher, when the bins go out.</x-preview.config-key>
            <x-preview.config-key :$settings name="garbage.ignore" type="List of waste types">Waste types that never show, as Home Assistant names them.</x-preview.config-key>
            <x-preview.config-key :$settings name="garbage.names" type="Waste type: name, up to 40 characters">The name on the frame for a waste type of Home Assistant. Restafval, PMD, papier, GFT and glas already have one.</x-preview.config-key>
        </dl>
        <x-preview.yaml>garbage:
  entity: calendar.waste
  days_before: 1
  evening_from_hour: 19
  ignore:
    - Restafval
  names:
    Kerstbomen: Kerstboom</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Photos</h3>
        <dl>
            <x-preview.config-key :$settings name="photos.albums" type="List of iCloud shared album links">The albums for the photos at the top of the frame, synced every night at 04:30. Turn on "Public Website" for the album and copy its link. Anyone with the link sees every photo, so never share it. Without albums the frame shows the sample photos.</x-preview.config-key>
        </dl>
        <x-preview.yaml>photos:
  albums:
    - https://photos.icloud.com/shared/album/<code></x-preview.yaml>
    </section>

    <section class="group">
        <h3>Date cards</h3>
        <dl>
            <x-preview.config-key :$settings name="date_cards.off" type="List of card names">Cards that never show: {{ collect(\App\Frame\DateCards\Decoration::cases())->pluck('value')->implode(', ') }}.</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.frost_below_degrees" type="Number from -30 to 10">The frost card applies with a maximum below this (November to March), or with snow.</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.light_rain_mm" type="Number from 0.1 to 200">The rain card applies from this much rain in the day.</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.rain_mm" type="Number from 0.1 to 200, above light_rain_mm">The next step of the rain card.</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.heavy_rain_mm" type="Number from 0.1 to 200, above rain_mm">The heaviest step of the rain card.</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.hot_above_degrees" type="Number from 15 to 45">The hot day card applies with a maximum above this (May to September).</x-preview.config-key>
            <x-preview.config-key :$settings name="date_cards.weather.autumn_wind_beaufort" type="Integer from 1 to 12">The autumn wind card applies from this wind force (September to November).</x-preview.config-key>
        </dl>
        <x-preview.yaml>date_cards:
  off:
    - halloween
  weather:
    hot_above_degrees: 28</x-preview.yaml>
    </section>

    <section class="group">
        <h3>Widgets</h3>
        <dl>
            <x-preview.config-key :$settings name="widgets.uv_index.from_index" type="Integer from 1 to 15">Zonkracht appears from this UV index.</x-preview.config-key>
            <x-preview.config-key :$settings name="widgets.air_quality.from_index" type="Integer from 1 to 500">Lucht appears from this air quality index (61 is "slecht" on the European scale).</x-preview.config-key>
        </dl>
        <x-preview.yaml>widgets:
  uv_index:
    from_index: 5
  air_quality:
    from_index: 61</x-preview.yaml>
    </section>
</x-preview.layout>
