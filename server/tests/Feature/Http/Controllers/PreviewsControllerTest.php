<?php

use App\Alerts\Enums\AlertCondition;
use App\Frame\Scenarios\ScenarioRepository;
use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Models\Alert;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\ContactAccount;
use App\Models\DeviceRequest;
use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use App\Weather\CurrentWeather;
use App\Weather\WeatherReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('links every scenario and the other preview pages', function () {
    $response = $this->get(route('preview.index'))->assertOk();

    foreach (app(ScenarioRepository::class)->slugs() as $slug) {
        $response->assertSee(route('preview.frames.show', $slug), false);
    }

    $response->assertSee(route('preview.options.index'), false)
        ->assertSee(route('preview.catalogue.show'), false)
        ->assertSee(route('preview.faces.index'), false)
        ->assertSee(route('preview.icons.index'), false);
});

it('redirects the root to the preview index', function () {
    $this->get('/')->assertRedirect('/preview');
});

it('shows the state of the deployment', function () {
    fakeFramesDisk();

    $this->travelTo(brussels('2026-12-04 15:20:00'));

    writeConfigFile("timezone: Europe/Brussels\nschedule:\n  first_hour: 8\n  last_hour: 20\n  interval_minutes: 120\n");

    Storage::disk('frames')->put('device/2026-12-04/1400/frame.bin', str_repeat("\x00", 1000));
    Storage::disk('frames')->put('device/2026-12-04/1400/ink-adapted.png', str_repeat("\x00", 500));
    Storage::disk('frames')->put('device/2026-12-04/1600/frame.bin', str_repeat("\x00", 1000));
    Storage::disk('frames')->put('2027-02-07_1000_gewone-dag/default/frame.bin', str_repeat("\x00", 2048));

    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 14:00:07')->utc()]);
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 15:00:12')->utc()]);

    config(['frame.version' => '90d3c2b']);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Version', '90d3c2b'])
        ->assertSeeInOrder(['Data folder', config('frame.data_path')])
        ->assertSeeInOrder(['config.yaml', 'Valid'])
        ->assertSee('Every 120 minutes from 08:00 to 20:00, Europe/Brussels (7 slots today)')
        ->assertSeeInOrder(['Stored device frames', '2, kept 4 weeks'])
        ->assertSeeInOrder(['Frames folder', '4.4 KB'])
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
        ->assertSee('schedule.last_hour must be later than schedule.first_hour.');

    expect(config('frame.schedule.first_hour'))->toBe(6);
})->with(['preview.index', 'preview.deviceRequests.index']);

it('says when the built in defaults apply because there never was a valid version', function () {
    writeConfigFile('timzone: Europe/Brussels');

    $this->get(route('preview.index'))
        ->assertSee('There is no earlier valid version, so the built in defaults apply until you fix the file.')
        ->assertSee('Unknown key timzone.')
        ->assertSee('Not valid, the built in defaults apply. The errors are at the top of the page.');
});

it('says how to create a missing config.yaml', function () {
    File::deleteDirectory(config('frame.data_path'));

    $this->get(route('preview.index'))
        ->assertSee('There is no config.yaml in '.config('frame.data_path').'. Run `php artisan prepare-data-disk` to write the example.');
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

it('shows the last weather answer, its problems and the last error', function () {
    config(['frame.weather.entity' => 'weather.thuis']);

    Cache::forever('weather:report', (new WeatherReport(
        now()->toImmutable(),
        new CurrentWeather(7.4),
        problems: ['Rain radar: Home Assistant answered HTTP 500.'],
    ))->toJson());
    Cache::forever('weather:error', ['message' => 'Home Assistant at http://ha.test cannot be reached: timeout', 'at' => now()->toIso8601String()]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('weather.thuis')
        ->assertSee('7°, 0 hours, 0 days, rain radar unknown, warnings unknown, pollen unknown, air quality unknown, gust now unknown')
        ->assertSee('Rain radar: Home Assistant answered HTTP 500.')
        ->assertSee('Home Assistant at http://ha.test cannot be reached: timeout');
});

it('says when no weather entity is set', function () {
    $this->get(route('preview.index'))
        ->assertSee('weather.entity is not set in config.yaml, so the frame has no weather.')
        ->assertSee('None yet');
});

it('shows every iCloud account with its birthdays, the last successful sync and the last error', function () {
    $this->travelTo(brussels('2026-12-10 09:00'));

    writeConfigFile("contacts:\n  list: Ink\n  family_list: Ink Gezin\nbirthdays:\n  - name: Oma\n    date: 01-20\n");

    config(['services.icloud.accounts' => [
        ['number' => 1, 'username' => 'person1@example.com', 'app_password' => 'abcd-efgh-ijkl-mno1'],
        ['number' => 2, 'username' => 'person2@example.com', 'app_password' => 'abcd-efgh-ijkl-mno2'],
        ['number' => 3, 'username' => 'person3@example.com', 'app_password' => null],
    ]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Lotte Janssens', '2016-06-12', family: true);

    ContactAccount::query()->where('number', 1)->update([
        'cards_with_birthday' => 81,
        'list_members' => 48,
        'list_birthdays' => 37,
        'family_list_members' => 2,
        'family_list_birthdays' => 2,
        'synced_at' => brussels('2026-12-10 04:00')->utc(),
        'changed_at' => brussels('2026-12-09 04:00')->utc(),
        'failed_at' => brussels('2026-12-08 04:00')->utc(),
        'error' => 'iCloud answered HTTP 503 when asked for the cards with a birthday.',
    ]);

    ContactAccount::query()->create([
        'number' => 2,
        'username_hash' => 'x',
        'failed_at' => brussels('2026-12-10 04:00')->utc(),
        'error' => 'iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com and set ICLOUD_2_APP_PASSWORD.',
    ]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Weather', 'Contacts', 'Frames'])
        ->assertSee('the members of the list <b>Ink</b> show with the cake', false)
        ->assertSee('The 1 birthdays under <code>birthdays:</code> in config.yaml show as well', false)
        ->assertSeeInOrder(['Account 1', '<td>2</td>', '81 contacts with a birthday. Ink: 48 members, 37 with a birthday. Ink Gezin: 2 members, 2 with a birthday.', 'Thu 10 Dec 2026 04:00 (5 hours ago), last change stored 9 Dec 2026 04:00', '>Tue 8 Dec 2026 04:00: iCloud answered HTTP 503 when asked for the cards with a birthday.</td>'], false)
        ->assertDontSee('<td class="bad">Tue 8 Dec 2026', false)
        ->assertSeeInOrder(['Account 2', '<td>0</td>', 'Nothing yet', '<td class="bad">Never</td>', '<td class="bad">Thu 10 Dec 2026 04:00: iCloud refused the app-specific password (HTTP 401). It may have been revoked'], false)
        ->assertSeeInOrder(['Account 3', '<td class="bad" colspan="4">ICLOUD_3_APP_PASSWORD is not set.</td>'], false)
        ->assertDontSee('person1@example.com')
        ->assertDontSee('abcd-efgh')
        ->assertDontSee('Jan Peeters')
        ->assertDontSee('Lotte');
});

it('shows every album with its photos, the last successful sync and the last error, never the link', function () {
    $this->travelTo(brussels('2026-12-10 09:00'));

    writeConfigFile("photos:\n  albums:\n    - https://photos.icloud.com/shared/album/0AbCdEfGhIjKlMnOpQrStUvWx\n    - https://photos.icloud.com/shared/album/0ZyXwVuTsRqPoNmLkJiHgFeDc\n");

    $album = PhotoAlbum::query()->create([
        'key' => AlbumLink::key('https://photos.icloud.com/shared/album/0AbCdEfGhIjKlMnOpQrStUvWx'),
        'name' => 'Vakantie',
        'skipped_videos' => 2,
        'synced_at' => brussels('2026-12-10 04:30')->utc(),
        'changed_at' => brussels('2026-12-09 04:30')->utc(),
        'failed_at' => brussels('2026-12-08 04:30')->utc(),
        'error' => 'iCloud answered HTTP 503 (INTERNAL_ERROR) when asked for the album.',
    ]);

    $album->photos()->create([
        'asset_id' => 'asset-1', 'fingerprint' => 'fingerprint-1', 'file' => "{$album->key}/asset-1.jpg", 'rendition' => 'jpeg-medium',
        'checksum' => 'checksum-1', 'width' => 2048, 'height' => 1536, 'bytes' => 1000, 'first_seen_at' => now(),
    ]);

    PhotoAlbum::query()->create([
        'key' => AlbumLink::key('https://photos.icloud.com/shared/album/0ZyXwVuTsRqPoNmLkJiHgFeDc'),
        'failed_at' => brussels('2026-12-10 04:30')->utc(),
        'error' => 'iCloud does not know this album link.',
    ]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Contacts', 'Photos', 'Frames'])
        ->assertSeeInOrder(['Vakantie', '1 photos. 2 videos skipped.', 'Thu 10 Dec 2026 04:30 (4 hours ago), last change 9 Dec 2026 04:30', '>Tue 8 Dec 2026 04:30: iCloud answered HTTP 503 (INTERNAL_ERROR) when asked for the album.</td>'], false)
        ->assertSeeInOrder(['Album 2', '0 photos.', '<td class="bad">Never</td>', '<td class="bad">Thu 10 Dec 2026 04:30: iCloud does not know this album link.</td>'], false)
        ->assertDontSee('0AbCdEfGhIjKlMnOpQrStUvWx')
        ->assertDontSee('0ZyXwVuTsRqPoNmLkJiHgFeDc')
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

it('shows the last shopping list as a count, never the items', function () {
    config(['frame.groceries.entity' => 'todo.boodschappen']);

    Cache::forever('groceries:list', (new GroceryList('todo.boodschappen', now()->toImmutable(), ['Kokosmelk', 'Koriander']))->toJson());
    Cache::forever('groceries:error', ['message' => 'Home Assistant answered HTTP 500 for /api/services/todo/get_items?return_response.', 'at' => now()->toIso8601String()]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('2 open items in <code>todo.boodschappen</code>', false)
        ->assertSee('Home Assistant answered HTTP 500 for /api/services/todo/get_items?return_response.')
        ->assertDontSee('Kokosmelk');
});

it('shows the coming collections with their short names and the ignored types', function () {
    $this->travelTo(brussels('2027-03-08 10:00'));

    config(['frame.garbage.entity' => 'calendar.afval', 'frame.garbage.ignore' => ['GFT']]);

    Cache::forever('garbage:schedule', (new GarbageSchedule('calendar.afval', now()->toImmutable(), [
        new GarbageCollection('2027-03-09', 'GFT'),
        new GarbageCollection('2027-03-09', 'PMD'),
        new GarbageCollection('2027-03-16', 'Papier'),
    ]))->toJson());

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('calendar.afval</code>, leaving out GFT', false)
        ->assertSee('Tue 9 Mar (GFT), PMD;')
        ->assertSee('Tue 16 Mar Papier en karton')
        ->assertSee('Afval appears 1 day before a collection (higher from 18:00), never on the collection day itself.');
});

it('says when the grocery and garbage entities are not set', function () {
    $this->get(route('preview.index'))
        ->assertSee('groceries.entity is not set in config.yaml, so Boodschappen does not appear.')
        ->assertSee('garbage.entity is not set in config.yaml, so Afval does not appear.');
});

it('says notifications are off without a service, and what holds now', function () {
    $this->travelTo(brussels('2027-03-16 18:00'));

    DeviceRequest::factory()->create(['requested_at' => brussels('2027-03-16 10:00')->utc(), 'battery_mv' => 3950]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('notifications.service is not set in config.yaml, so nothing is sent or stored.')
        ->assertSee('Het familieframe heeft zich al 3 uur niet gemeld.');
});

it('shows the last alert of each condition', function () {
    $this->travelTo(brussels('2027-03-16 18:00'));

    config(['frame.notifications.service' => 'notify.mobile_app_telefoon']);

    DeviceRequest::factory()->create(['requested_at' => brussels('2027-03-16 17:30')->utc(), 'battery_mv' => 3950]);

    Alert::query()->create([
        'condition' => AlertCondition::SilentDevice,
        'message' => 'Het familieframe heeft zich al 3 uur niet gemeld.',
        'raised_at' => brussels('2027-03-16 14:00')->utc(),
        'notified_at' => brussels('2027-03-16 14:00')->utc(),
        'cleared_at' => brussels('2027-03-16 17:35')->utc(),
    ]);

    $this->get(route('preview.index'))
        ->assertOk()
        ->assertSee('notify.mobile_app_telefoon')
        ->assertSeeInOrder(['Silent device', 'Fine', 'Raised Tue 16 Mar 2027 14:00', 'notified Tue 16 Mar 14:00', 'cleared Tue 16 Mar 17:35'])
        ->assertSeeInOrder(['Low battery', 'Fine', 'Never']);
});
