<?php

use App\Frame\Data\EventData;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Scenarios\ScenarioRepository;

beforeEach(function () {
    fakeFramesDisk();
});

it('renders the snapshot stored in a render folder', function () {
    $snapshot = app(ScenarioRepository::class)->find('2027-02-07_1000_gewone-dag');
    $snapshot->days[3]->events = [new EventData('Uitgevonden afspraak', null, false)];

    (new RenderedFrame('device/2027-02-07/1000'))->writeSnapshot($snapshot);

    $this->get(route('snapshots.show', ['path' => 'device/2027-02-07/1000', 'theme' => 'ink', 'layer' => 'interface', 'updated_at' => '2027-02-07T11:00:00+01:00']))
        ->assertOk()
        ->assertSee('Uitgevonden afspraak')
        ->assertSee('Bijgewerkt zo 7 feb · 11u')
        ->assertDontSee('<img', false);
});

it('returns not found without a snapshot', function () {
    $this->get(route('snapshots.show', ['path' => 'device/2027-02-07/1000']))->assertNotFound();
});

it('refuses a path outside the frames disk', function () {
    $this->get('/snapshots/../../.env')->assertNotFound();
});
