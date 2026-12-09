<?php

use App\Alerts\Actions\CheckAlertsAction;
use App\Alerts\Enums\AlertCondition;
use App\Models\Alert;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * The notify services of the Home Assistant companion app answer a call with an empty list of
 * changed states; the service name is invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    $this->failingSends = 0;

    Http::fake(fn () => $this->failingSends-- > 0 ? Http::response('', 500) : Http::response([]));

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.notifications.service' => 'notify.mobile_app_telefoon',
    ]);
});

function checkAlertsAt(string $moment): array
{
    test()->travelTo(brussels($moment));

    return app(CheckAlertsAction::class)->execute(brussels($moment));
}

function deviceCalledIn(string $moment, int $batteryMv = 3950, int $sleepSeconds = 3600): void
{
    DeviceRequest::factory()->create(['requested_at' => brussels($moment)->utc(), 'battery_mv' => $batteryMv, 'sleep_seconds' => $sleepSeconds]);
}

/** @return array<int, string> */
function sentMessages(): array
{
    return Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/notify/mobile_app_telefoon')
        ->map(fn (Request $request) => $request['message'])
        ->values()
        ->all();
}

it('notifies once when the device stays silent for three hours of the schedule, and again after it returned', function () {
    deviceCalledIn('2027-03-16 10:00');

    checkAlertsAt('2027-03-16 13:55');

    expect(sentMessages())->toBe([]);

    expect(checkAlertsAt('2027-03-16 14:00')['Silent device'])->toStartWith('Notified');

    checkAlertsAt('2027-03-16 14:05');
    checkAlertsAt('2027-03-16 18:00');

    expect(sentMessages())->toBe(['Het familieframe heeft zich al 3 uur niet gemeld. Het laatste contact was dinsdag 16 maart om 10:00.']);

    Http::assertSent(fn (Request $request) => $request->data() === ['title' => 'Familieframe', 'message' => sentMessages()[0]]);

    deviceCalledIn('2027-03-16 18:10');

    expect(checkAlertsAt('2027-03-16 18:15')['Silent device'])->toBe('Cleared, it notifies again the next time.');

    checkAlertsAt('2027-03-16 22:15');

    expect(sentMessages())->toHaveCount(2)
        ->and(Alert::query()->where('condition', AlertCondition::SilentDevice)->count())->toBe(2);
});

it('does not count the night, and waits for the schedule\'s hours to notify', function () {
    deviceCalledIn('2027-03-16 23:00', sleepSeconds: 8 * 3600);

    checkAlertsAt('2027-03-17 09:55');

    expect(sentMessages())->toBe([]);

    checkAlertsAt('2027-03-17 10:00');

    expect(sentMessages())->toHaveCount(1);

    deviceCalledIn('2027-03-17 21:00');

    expect(checkAlertsAt('2027-03-18 00:00')['Silent device'])->toBe('Cleared, it notifies again the next time.');

    deviceCalledIn('2027-03-18 19:00');

    expect(checkAlertsAt('2027-03-18 23:30')['Silent device'])->toBe("Holds, the notification waits for the schedule's hours.")
        ->and(checkAlertsAt('2027-03-19 06:55')['Silent device'])->toBe("Holds, the notification waits for the schedule's hours.")
        ->and(checkAlertsAt('2027-03-19 07:00')['Silent device'])->toStartWith('Notified');
});

it('counts the silence from the end of the sleep the server asked for', function () {
    deviceCalledIn('2027-03-16 10:00', batteryMv: 3250, sleepSeconds: 86_400);

    expect(checkAlertsAt('2027-03-17 12:55')['Silent device'])->toBe('Fine.')
        ->and(checkAlertsAt('2027-03-17 13:00')['Silent device'])->toStartWith('Notified');
});

it('never notifies for a device that never called in', function () {
    expect(checkAlertsAt('2027-03-16 20:00'))->toBe(['Silent device' => 'Fine.', 'Low battery' => 'Fine.']);

    Http::assertNothingSent();
});

it('notifies once for a low battery, with the days left, until it is charged', function () {
    foreach (range(0, 6) as $day) {
        deviceCalledIn(brussels('2027-03-10 12:00')->addDays($day)->format('Y-m-d H:i'), batteryMv: 3560 - 10 * $day);
    }

    checkAlertsAt('2027-03-16 12:05');

    expect(sentMessages())->toBe([]);

    deviceCalledIn('2027-03-16 13:00', batteryMv: 3495);
    checkAlertsAt('2027-03-16 13:05');

    expect(sentMessages())->toBe(['De batterij van het familieframe is bijna leeg (3495 mV, nog ongeveer 18 dagen). Laad hem binnenkort op.']);

    deviceCalledIn('2027-03-16 14:00', batteryMv: 3540);
    checkAlertsAt('2027-03-16 14:05');
    deviceCalledIn('2027-03-16 15:00', batteryMv: 3490);
    checkAlertsAt('2027-03-16 15:05');

    expect(sentMessages())->toHaveCount(1);

    deviceCalledIn('2027-03-16 16:00', batteryMv: 4120);

    expect(checkAlertsAt('2027-03-16 16:05')['Low battery'])->toBe('Cleared, it notifies again the next time.');
});

it('leaves the days out without enough history', function () {
    deviceCalledIn('2027-03-16 13:00', batteryMv: 3420);

    checkAlertsAt('2027-03-16 13:05');

    expect(sentMessages())->toBe(['De batterij van het familieframe is bijna leeg (3420 mV). Laad hem binnenkort op.']);
});

it('tries a failed send again at the next check', function () {
    $this->failingSends = 1;

    deviceCalledIn('2027-03-16 13:00', batteryMv: 3420);

    expect(checkAlertsAt('2027-03-16 13:05')['Low battery'])->toBe('Holds, sending failed (tried again at the next check): Home Assistant answered HTTP 500 for /api/services/notify/mobile_app_telefoon.')
        ->and(Alert::query()->first()->error)->toBe('Home Assistant answered HTTP 500 for /api/services/notify/mobile_app_telefoon.')
        ->and(checkAlertsAt('2027-03-16 13:10')['Low battery'])->toStartWith('Notified')
        ->and(Alert::query()->first()->error)->toBeNull();
});

it('checks, stores and sends nothing without a notify service', function () {
    config(['frame.notifications.service' => null]);

    deviceCalledIn('2027-03-16 10:00', batteryMv: 3420);

    expect(checkAlertsAt('2027-03-16 18:00'))->toBe([])
        ->and(Alert::query()->count())->toBe(0);

    Http::assertNothingSent();
});
