<?php

use App\Models\DateCard;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows a card for every day of the year, with the special days marked', function () {
    $html = $this->get(route('dateCardYear', ['year' => 2027, 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('data-theme="ink"', false)
        ->assertSee('januari 2027')
        ->assertSee('december 2027')
        ->assertSee('46 special days')
        ->getContent();

    expect(substr_count($html, 'class="w wd'))->toBe(365)
        ->and(substr_count($html, 'class="w wd dc"'))->toBe(46)
        ->and(substr_count($html, 'class="day plain"'))->toBe(365 - 46)
        ->and(DateCard::query()->count())->toBe(0);
});

it('shows 366 cards in a leap year', function () {
    $html = $this->get(route('dateCardYear', ['year' => 2028]))->assertOk()->getContent();

    expect(substr_count($html, 'class="w wd'))->toBe(366);
});

it('applies one weather to every day', function () {
    $html = $this->get(route('dateCardYear', ['year' => 2027, 'weather' => 'heavy-rain', 'show' => 'special']))
        ->assertOk()
        ->assertSee('Zware regen')
        ->getContent();

    expect(substr_count($html, 'class="w wd'))->toBe(365);
});

it('lists only the special days with their rule, priority and the cards they beat', function () {
    $this->get(route('dateCardYear', ['year' => 2027, 'show' => 'special']))
        ->assertOk()
        ->assertSee('zo 28 maa · Pasen')
        ->assertSee('pasen · priority 78')
        ->assertSee('beats uur-verzetten (69)')
        ->assertDontSee('Gewone dag');
});

it('shows one day with every weather', function () {
    $html = $this->get(route('dateCardYear', ['year' => 2027, 'day' => '2027-10-08']))
        ->assertOk()
        ->assertSee('Without weather')
        ->assertSee('Herfstwind · herfstwind · 22')
        ->assertSee('Zware regen · regendag-zwaar · 25')
        ->getContent();

    expect(substr_count($html, 'class="w wd'))->toBe(7);
});

it('refuses a weather it does not know', function () {
    $this->get(route('dateCardYear', ['weather' => 'hail']))->assertRedirect();
});
