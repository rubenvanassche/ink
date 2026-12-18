<?php

use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\HomeAssistant\HomeAssistantGarbage;
use App\HomeAssistant\HomeAssistantGroceries;
use App\HomeAssistant\HomeAssistantWeather;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DeviceRequest;
use App\Models\PhotoAlbum;
use App\Weather\CurrentWeather;
use App\Weather\WeatherReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('links the other preview pages', function () {
    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee(route('preview.timeTravel.show'), false)
        ->assertSee(route('preview.photos.index'), false)
        ->assertSee(route('preview.deviceRequests.index'), false);
});

it('redirects the root to the preview index', function () {
    $this->get('/')->assertRedirect('/preview');
});

it('shows the state of the deployment', function () {
    fakeFramesDisk();

    $this->travelTo(brussels('2026-12-04 15:20:00'));

    writeConfigFile("timezone: Europe/Brussels\nschedule:\n  first_hour: 8\n  last_hour: 20\n  interval_minutes: 120\n");

    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 14:00:07')->utc()]);
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 15:00:12')->utc()]);

    config(['frame.version' => '90d3c2b']);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Version', '90d3c2b'])
        ->assertSeeInOrder(['Data folder', config('frame.data_path')])
        ->assertSeeInOrder(['config.yaml', 'Valid'])
        ->assertSee('Every 120 minutes from 08:00 to 20:00, Europe/Brussels (7 slots today)')
        ->assertSee('Fri 4 Dec 2026 15:00:12 (19 minutes ago)')
        ->assertDontSee('config.yaml has an error');
});

it('shows development as the version without FAMILIEFRAME_VERSION and the empty state', function () {
    writeConfigFile('');

    $this->get(route('preview.index'))
        ->assertSeeInOrder(['Version', 'development'])
        ->assertSeeInOrder(['Last device request', 'None yet']);
});

it('says when the database is not ready instead of failing', function () {
    DB::statement('drop table device_requests');

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('The database is not ready. Run <code>php artisan prepare-data-disk</code>.', false);
});

it('shows the error and the last valid version on every preview page', function (string $page) {
    writeConfigFile("schedule:\n  first_hour: 6\n");

    $this->get(route('preview.index'))->assertDontSee('config.yaml has an error');

    writeConfigFile("schedule:\n  first_hour: 9\n  last_hour: 8\n");

    $this->get(route($page))
        ->assertOk()
        ->assertSee('config.yaml has an error.')
        ->assertSee('The server keeps using the last valid version, from')
        ->assertSee('schedule.last_hour');

    expect(config('frame.schedule.first_hour'))->toBe(6);
})->with(['preview.index', 'preview.deviceRequests.index']);

it('says when the built in defaults apply because there never was a valid version', function () {
    writeConfigFile('timezone: Nowhere');

    $this->get(route('preview.index'))
        ->assertSee('There is no earlier valid version, so the built in defaults apply until you fix the file.')
        ->assertSee('Not valid, the built in defaults apply. The errors are at the top of the page.');
});

it('warns about the keys it ignores on every preview page', function (string $page) {
    writeConfigFile("battery:\n  cutoff_mv: 3300\n");

    $this->get(route($page))
        ->assertSee('config.yaml has a key the server ignores.')
        ->assertSee(route('preview.configFile.show'), false);
})->with(['preview.index', 'preview.deviceRequests.index']);

it('says how to create a missing config.yaml', function () {
    File::deleteDirectory(config('frame.data_path'));

    $this->get(route('preview.index'))
        ->assertSee('There is no config.yaml. Run `php artisan prepare-data-disk` to write the example.');
});

it('shows every calendar with its stored events, the last successful refresh and the last error', function () {
    $this->travelTo(brussels('2026-12-08 15:20:00'));

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);

    writeConfigFile(<<<'YAML'
calendars:
  - entity: calendar.thuis
    label: Thuis
    colour: black
  - entity: calendar.papa
    label: Papa
    colour: blue
  - entity: calendar.nieuw
    label: Nieuw
    colour: yellow
YAML);

    $thuis = Calendar::query()->create([
        'entity_id' => 'calendar.thuis',
        'refreshed_at' => brussels('2026-12-08 15:15')->utc(),
        'refreshed_from' => brussels('2026-11-30')->utc(),
        'refreshed_until' => brussels('2027-06-07')->utc(),
    ]);

    foreach (['een', 'twee'] as $key) {
        CalendarEvent::query()->create(['calendar_id' => $thuis->id, 'key' => $key, 'title' => $key, 'all_day' => true, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-11']);
    }

    Calendar::query()->create([
        'entity_id' => 'calendar.papa',
        'refreshed_at' => brussels('2026-12-08 14:00')->utc(),
        'refreshed_from' => brussels('2026-11-30')->utc(),
        'refreshed_until' => brussels('2027-06-07')->utc(),
        'failed_at' => brussels('2026-12-08 15:15')->utc(),
        'error' => 'Home Assistant at http://ha.test:8123 cannot be reached: timed out',
    ]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['<code>http://ha.test:8123</code>,', 'token set.'], false)
        ->assertDontSee('secret-token')
        ->assertSeeInOrder(['Thuis', 'calendar.thuis', '2', 'Tue 8 Dec 2026 15:15 (5 minutes ago), 30 Nov 2026 to 7 Jun 2027', 'None'])
        ->assertSeeInOrder(['Papa', 'calendar.papa', '0', 'Tue 8 Dec 2026 14:00', '<td class="bad">Tue 8 Dec 2026 15:15: Home Assistant at http://ha.test:8123 cannot be reached: timed out</td>'], false)
        ->assertSeeInOrder(['Nieuw', '(yellow)', 'calendar.nieuw', '0', '<td class="bad">Never</td>'], false);
});

it('shows an error that a later refresh solved without marking it', function () {
    writeConfigFile("calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    colour: black\n");

    Calendar::query()->create([
        'entity_id' => 'calendar.thuis',
        'refreshed_at' => now(),
        'refreshed_from' => now()->subWeek(),
        'refreshed_until' => now()->addWeeks(26),
        'failed_at' => now()->subHour(),
        'error' => 'Home Assistant answered HTTP 500 for /api/calendars/calendar.thuis.',
    ]);

    $this->get(route('preview.index'))
        ->assertSee('Home Assistant answered HTTP 500 for /api/calendars/calendar.thuis.')
        ->assertDontSee('<td class="bad">', false);
});

it('says when no calendars are configured or Home Assistant is not set up', function () {
    config(['services.home_assistant' => ['url' => null, 'token' => null, 'timeout' => 20]]);

    writeConfigFile('');

    $this->get(route('preview.index'))
        ->assertSee('HOME_ASSISTANT_URL is not set.')
        ->assertSee('HOME_ASSISTANT_TOKEN is not set.')
        ->assertSee('config.yaml lists no calendars.');
});

it('shows one row per entity, labelled with its legend entry', function () {
    writeConfigFile(<<<'YAML'
calendars:
  - entity:
      - calendar.kind
      - calendar.sportclub
    label: Kind
    colour: green
YAML);

    Calendar::query()->create([
        'entity_id' => 'calendar.sportclub',
        'failed_at' => now(),
        'error' => 'Home Assistant does not know the calendar calendar.sportclub (HTTP 400).',
    ]);

    $this->get(route('preview.index'))
        ->assertSeeInOrder(['Kind', '(green)', 'calendar.kind', '<td class="bad">Never</td>', 'None'], false)
        ->assertSeeInOrder(['Kind', '(green)', 'calendar.sportclub', '<td class="bad">Never</td>', '<td class="bad">'], false);
});

it('shows the last weather answer and the last error', function () {
    config(['frame.weather.entity' => 'weather.thuis']);

    app(HomeAssistantWeather::class)->stored()->fresh(fn () => new WeatherReport(now()->toImmutable(), new CurrentWeather(7.4)));
    Cache::forever('home-assistant:weather:weather.thuis:error', ['message' => 'Home Assistant at http://ha.test cannot be reached: timeout', 'at' => now()->toIso8601String()]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('weather.thuis')
        ->assertSee('7°, 0 hours, 0 days, rain radar unknown, warnings unknown, pollen unknown, air quality unknown, gust now unknown')
        ->assertSee('Home Assistant at http://ha.test cannot be reached: timeout');
});

it('shows every iCloud account with its birthdays, the last successful sync and the last error', function () {
    $this->travelTo(brussels('2026-12-10 09:00'));

    writeConfigFile("contacts:\n  list: Ink\n  family_list: Ink Gezin\nbirthdays:\n  - name: Oma\n    date: 01-20\n");

    iCloudAccounts(1, 2);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Lotte Janssens', '2016-06-12', family: true);

    Cache::forever('contacts:1', ['synced_at' => brussels('2026-12-10 04:00')->toIso8601String(), 'error' => null, 'failed_at' => null]);
    Cache::forever('contacts:2', ['synced_at' => null, 'error' => 'iCloud refused the app-specific password (HTTP 401).', 'failed_at' => brussels('2026-12-10 04:00')->toIso8601String()]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Weather', 'Contacts', 'Photos'])
        ->assertSee('the members of the list <b>Ink</b> show with the cake', false)
        ->assertSeeInOrder(['Account 1', '<td>2</td>', 'Thu 10 Dec 2026 04:00', '<td>None</td>'], false)
        ->assertSeeInOrder(['Account 2', '<td>0</td>', '<td class="bad">Never</td>', '<td class="bad">Thu 10 Dec 2026 04:00: iCloud refused the app-specific password (HTTP 401).</td>'], false)
        ->assertDontSee('person1@example.com')
        ->assertDontSee('abcd-efgh')
        ->assertDontSee('Jan Peeters');
});

it('shows every album with its photos, the last successful sync and the last error, never the link', function () {
    $this->travelTo(brussels('2026-12-10 09:00'));

    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx', '0ZyXwVuTsRqPoNmLkJiHgFeDc');

    storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 1);

    PhotoAlbum::query()->update([
        'synced_at' => brussels('2026-12-10 04:30')->utc(),
        'failed_at' => brussels('2026-12-08 04:30')->utc(),
        'error' => 'iCloud answered HTTP 503.',
    ]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Vakantie', '<td>1</td>', 'Thu 10 Dec 2026 04:30 (4 hours ago)', '>Tue 8 Dec 2026 04:30: iCloud answered HTTP 503.</td>'], false)
        ->assertDontSee('<td class="bad">Tue 8 Dec 2026', false)
        ->assertSeeInOrder(['Album 2', '<td>0</td>', '<td class="bad">Never</td>'], false)
        ->assertDontSee('0AbCdEfGhIjKlMnOpQrStUvWx')
        ->assertDontSee('photos.icloud.com/shared');
});

it('says when no album is set', function () {
    $this->get(route('preview.index'))
        ->assertSee('so the frame shows the sample photos.', false);
});

it('says when no iCloud account or no list is set', function () {
    writeConfigFile('');

    $this->get(route('preview.index'))
        ->assertSee('No iCloud account is set, so the birthdays come from config.yaml only.')
        ->assertSee('contacts.list is not set in config.yaml.')
        ->assertSee('contacts.family_list is not set in config.yaml.');
});

it('says when the contact tables are missing instead of failing', function () {
    iCloudAccounts(1);

    DB::statement('drop table contact_birthdays');

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('The database is not ready, so the contacts cannot be shown.');
});

it('shows the last shopping list as a count, never the items, and the coming collections with their short names', function () {
    $this->travelTo(brussels('2027-03-08 10:00'));

    config(['frame.groceries.entity' => 'todo.boodschappen', 'frame.garbage.entity' => 'calendar.afval', 'frame.garbage.ignore' => ['GFT']]);

    app(HomeAssistantGroceries::class)->stored()->fresh(fn () => new GroceryList(now()->toImmutable(), ['Kokosmelk', 'Koriander']));
    app(HomeAssistantGarbage::class)->stored()->fresh(fn () => new GarbageSchedule(now()->toImmutable(), [
        new GarbageCollection('2027-03-09', 'GFT'),
        new GarbageCollection('2027-03-09', 'PMD'),
        new GarbageCollection('2027-03-16', 'Papier'),
    ]));

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('2 open items')
        ->assertDontSee('Kokosmelk')
        ->assertSee('Tue 9 Mar (GFT), PMD;')
        ->assertSee('Tue 16 Mar Papier en karton')
        ->assertSee('Afval appears 1 day before a collection (higher from 18:00).');
});

it('says when an entity is not set', function () {
    $this->get(route('preview.index'))
        ->assertSee('weather.entity is not set in config.yaml.')
        ->assertSee('groceries.entity is not set in config.yaml.')
        ->assertSee('garbage.entity is not set in config.yaml.');
});
