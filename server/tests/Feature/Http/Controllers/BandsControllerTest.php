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

it('shows the grocery and garbage situations, the examples and the garbage scores per moment', function () {
    config(['frame.garbage.ignore' => ['GFT']]);

    $this->get(route('bands', ['theme' => 'ink']))
        ->assertOk()
        ->assertSeeInOrder(['A long shopping list on a quiet day', 'Two things the shop did not have', 'Collection tomorrow, in the evening', 'Two collections on one day, the morning before', 'A short list, a collection tomorrow and rain', 'Boodschappen: short and long lists', 'Afval: one, two and three types'])
        ->assertSee('op de lijst')
        ->assertSee('Glutenvrije havermout van de biowinkel')
        ->assertSee('PMD, Papier en karton')
        ->assertSee('GFT, Restafval, PMD')
        ->assertSee('Twelve items: score 45')
        ->assertSeeInOrder(['One long word', 'One word too long for a line', 'One long phrase', 'Two items, the first long', 'Three items, one too long', 'Four items'])
        ->assertSee('data-fit-names', escape: false)
        ->assertSeeInOrder(['Sat 6 Mar 20:00', 'not shown', 'Sun 7 Mar 20:00', 'not shown', 'Mon 8 Mar 07:00', '80', 'Mon 8 Mar 17:00', '80', 'Mon 8 Mar 18:00', '90', 'Mon 8 Mar 23:00', '90', 'Tue 9 Mar 06:00', 'not shown']);

    expect(config('frame.garbage.ignore'))->toBe(['GFT']);
});
