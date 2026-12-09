<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the band of every invented situation with the scores of all candidates', function () {
    config(['frame.birthdays' => [['name' => 'Nonkel Jan', 'date' => '07-14']]]);

    $this->get(route('bands', ['theme' => 'ink']))
        ->assertOk()
        ->assertSeeInOrder(['Heat wave with a high UV index', 'Storm with code oranje', 'Heavy rain soon', 'A calm winter day at full moon', 'Pollen season', 'Bad air quality', 'A birthday, a low battery and wind', 'Regen: bars of 10 or 15 minutes', 'Regen: light rain, a shower, a downpour and the widest times', 'Pollen: the four levels in the colours of the KMI'])
        ->assertSee('Code oranje')
        ->assertSee('Zeer slecht')
        ->assertSee('Gras: hoog')
        ->assertSee('Oma')
        ->assertSee('14%')
        ->assertDontSee('Nonkel Jan')
        ->assertSee('<td class="number">5</td>', false);

    expect(config('frame.birthdays'))->toBe([['name' => 'Nonkel Jan', 'date' => '07-14']]);
});

it('shows the rain widget with twelve bars and the widest times, and the pollen widget at every level', function () {
    $this->get(route('bands', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee("23:50\u{00A0}–\u{2060}\u{00A0}0:40")
        ->assertSee("20:00\u{00A0}–\u{2060}\u{00A0}22:00")
        ->assertSee('class="bars twelve"', false)
        ->assertSee('class="bars"', false)
        ->assertSeeInOrder(['Gras: laag', 'Gras: matig', 'Gras: hoog', 'Gras: zeer hoog'])
        ->assertSee('data-accent="violet"', false);

    expect(config('frame.widgets.pollen.from_level'))->toBe('hoog');
});

it('leaves the contacts out of the invented situations', function () {
    iCloudAccounts(1);

    storeContactBirthday(1, 'Geert Wouters', '04-03');

    $this->get(route('bands', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('Oma')
        ->assertDontSee('Geert');

    expect(config('services.icloud.accounts'))->toHaveCount(1);
});
