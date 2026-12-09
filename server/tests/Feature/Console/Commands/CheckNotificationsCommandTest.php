<?php

use App\Models\Alert;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5]]);

    $this->travelTo(brussels('2027-03-16 18:00'));

    DeviceRequest::factory()->create(['requested_at' => brussels('2027-03-16 10:00')->utc(), 'battery_mv' => 3950]);
});

it('says what would hold when notifications are off, and sends nothing', function () {
    config(['frame.notifications.service' => null]);

    $this->artisan('check-notifications')
        ->expectsOutputToContain('Notifications are off: notifications.service is not set in config.yaml.')
        ->expectsOutput('  Silent device: Het familieframe heeft zich al 3 uur niet gemeld. Het laatste contact was dinsdag 16 maart om 10:00.')
        ->expectsOutput('  Low battery: fine.')
        ->assertSuccessful();

    Http::assertNothingSent();

    expect(Alert::query()->count())->toBe(0);
});

it('notifies and reports per condition', function () {
    Http::fake(['*' => Http::response([])]);

    config(['frame.notifications.service' => 'notify.mobile_app_telefoon']);

    $this->artisan('check-notifications')
        ->expectsOutput('Silent device: Notified: Het familieframe heeft zich al 3 uur niet gemeld. Het laatste contact was dinsdag 16 maart om 10:00.')
        ->expectsOutput('Low battery: Fine.')
        ->expectsOutput('Checked 2 conditions.')
        ->assertSuccessful();

    Http::assertSentCount(1);
});
