<?php

use App\Frame\Scenarios\ScenarioRepository;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
