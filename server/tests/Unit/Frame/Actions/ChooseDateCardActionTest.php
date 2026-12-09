<?php

use App\Frame\Actions\ChooseDateCardAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\DateCardRule;
use App\Frame\DateCards\DateCardRuleKind;
use App\Frame\Scenarios\ScenarioRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cardOn(string $day, ?DayWeatherData $weather = null): string
{
    return app(ChooseDateCardAction::class)->execute(brussels($day), $weather)->ruleName();
}

function rain(float $mm): DayWeatherData
{
    return new DayWeatherData(maxTemperature: 12, precipitationMm: $mm, snowfallCm: 0, windBeaufort: 3);
}

it('lets Easter win from the clock change on 28 March 2027', function () {
    $choice = app(ChooseDateCardAction::class)->execute(brussels('2027-03-28 15:00'));

    expect($choice->ruleName())->toBe('pasen')
        ->and(collect($choice->candidates)->map->name()->all())->toBe(['pasen', 'uur-verzetten'])
        ->and($choice->card())->toEqual(new DateCardData('Zondag', '28', 'maart', 'pasen'));
});

it('lets Halloween win from the clock change on 31 October', function () {
    $choice = app(ChooseDateCardAction::class)->execute(brussels('2027-10-31'));

    expect($choice->ruleName())->toBe('halloween')
        ->and(collect($choice->candidates)->map->name()->all())->toBe(['halloween', 'uur-verzetten'])
        ->and(cardOn('2027-10-30'))->toBe('gewone-dag')
        ->and(cardOn('2026-10-25'))->toBe('uur-verzetten');
});

it('shows Halloween, Easter and carnival on one day, and New Year on 31 December and 1 January', function () {
    expect(cardOn('2027-10-25'))->toBe('gewone-dag')
        ->and(cardOn('2027-10-31'))->toBe('halloween')
        ->and(cardOn('2027-03-26'))->toBe('gewone-dag')
        ->and(cardOn('2027-03-29'))->toBe('gewone-dag')
        ->and(cardOn('2027-12-30'))->toBe('kerst-stap-7')
        ->and(cardOn('2027-12-31'))->toBe('nieuwjaar')
        ->and(cardOn('2028-01-01'))->toBe('nieuwjaar')
        ->and(cardOn('2028-01-02'))->toBe('gewone-dag')
        ->and(cardOn('2027-02-07'))->toBe('carnaval')
        ->and(cardOn('2027-02-08'))->toBe('gewone-dag')
        ->and(cardOn('2027-02-09'))->toBe('gewone-dag');
});

it('obeys the documented order on every day where several cards apply, 2026 to 2035', function () {
    $rank = fn (DateCardRule $rule) => match ($rule->kind) {
        DateCardRuleKind::Forced => 5,
        DateCardRuleKind::Personal => 4,
        DateCardRuleKind::Day => 3,
        DateCardRuleKind::Period => 2,
        DateCardRuleKind::Weather => 1,
    };

    config([
        'frame.birthdays' => [['name' => 'Ouder', 'date' => '1985-04-01', 'family' => true], ['name' => 'Kind', 'date' => '2016-12-24', 'family' => true]],
        'frame.wedding_day' => '2012-09-01',
    ]);

    $weathers = [null, new DayWeatherData(-3, 25, 2, 7), new DayWeatherData(12, 25, 0, 7), new DayWeatherData(30, 0, 0, 7)];
    $pairs = [];

    for ($day = brussels('2026-01-01'); $day->year <= 2035; $day = $day->addDay()) {
        foreach ($weathers as $weather) {
            $candidates = app(ChooseDateCardAction::class)->execute($day, $weather)->candidates;

            foreach (array_slice($candidates, 1) as $beaten) {
                $winner = $candidates[0];
                $pairs["{$winner->name()} > {$beaten->name()}"] = true;

                expect($winner->priority)->toBeGreaterThan($beaten->priority)
                    ->and($rank($winner))->toBeGreaterThanOrEqual($rank($beaten), "{$winner->name()} beats {$beaten->name()} on {$day->format('Y-m-d')}");
            }
        }
    }

    expect(array_keys($pairs))->toContain(
        'pasen > uur-verzetten',
        'halloween > uur-verzetten',
        'ronde-van-vlaanderen > pasen',
        'parijs-roubaix > pasen',
        'kortste-dag > kerst-stap-5',
        'kortste-dag > kerst-stap-6',
        'vrijdag-de-13e > kerst-stap-3',
        'verjaardag-in-huis > ronde-van-vlaanderen',
        'verjaardag-in-huis > kerstavond',
        'trouwdag > eerste-schooldag',
        'kerst-stap-1 > sneeuw-of-vorst',
        'halloween > herfstwind',
        'sneeuw-of-vorst > regendag-zwaar',
    );
});

it('lets a family birthday and the wedding day beat every card but a forced one', function () {
    config([
        'frame.birthdays' => [['name' => 'Kind', 'date' => '2016-03-28', 'family' => true]],
        'frame.wedding_day' => '2012-10-31',
        'frame.date_cards.forced' => [['card' => 'trouwdag', 'date' => '2032-03-28']],
    ]);

    expect(cardOn('2027-03-28'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2027-10-31'))->toBe('trouwdag')
        ->and(cardOn('2032-03-28'))->toBe('trouwdag (forced)');
});

it('gives the members of the family list of the contacts the family birthday card', function () {
    iCloudAccounts(1);

    storeContactBirthday(1, 'Lotte Janssens', '2016-03-29', family: true);
    storeContactBirthday(1, 'Jan Peeters', '03-30');

    expect(cardOn('2027-03-29'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2027-03-30'))->not->toBe('verjaardag-in-huis');
});

it('lets one day cards win from Easter on the race days', function () {
    expect(cardOn('2026-04-05'))->toBe('ronde-van-vlaanderen')
        ->and(cardOn('2029-04-01'))->toBe('ronde-van-vlaanderen')
        ->and(cardOn('2031-04-13'))->toBe('parijs-roubaix')
        ->and(cardOn('2030-04-21'))->toBe('pasen');
});

it('grows the christmas tree step by step after Sinterklaas', function (string $day, string $card) {
    expect(cardOn($day))->toBe($card);
})->with([
    ['2026-12-05', 'gewone-dag'],
    ['2026-12-06', 'sinterklaas'],
    ['2026-12-07', 'kerst-stap-1'],
    ['2026-12-09', 'kerst-stap-1'],
    ['2026-12-10', 'kerst-stap-2'],
    ['2026-12-12', 'kerst-stap-2'],
    ['2026-12-13', 'kerst-stap-3'],
    ['2026-12-15', 'kerst-stap-3'],
    ['2026-12-16', 'kerst-stap-4'],
    ['2026-12-18', 'kerst-stap-4'],
    ['2026-12-19', 'kerst-stap-5'],
    ['2026-12-20', 'kerst-stap-5'],
    ['2026-12-21', 'kortste-dag'],
    ['2026-12-22', 'kerst-stap-6'],
    ['2026-12-23', 'kerst-stap-6'],
    ['2026-12-24', 'kerstavond'],
    ['2026-12-25', 'kerst-stap-7'],
    ['2026-12-30', 'kerst-stap-7'],
    ['2026-12-31', 'nieuwjaar'],
    ['2027-01-01', 'nieuwjaar'],
    ['2027-01-02', 'gewone-dag'],
    ['2027-01-03', 'gewone-dag'],
    ['2030-12-13', 'vrijdag-de-13e'],
]);

it('places Easter Sunday and carnival Sunday', function (string $easter, string $carnival) {
    $sunday = brussels($easter);

    expect(cardOn($easter))->toBeIn(['pasen', 'ronde-van-vlaanderen', 'parijs-roubaix'])
        ->and(cardOn($sunday->subDays(2)->format('Y-m-d')))->not->toBe('pasen')
        ->and(cardOn($sunday->addDay()->format('Y-m-d')))->not->toBe('pasen')
        ->and(cardOn($carnival))->toBe('carnaval')
        ->and(brussels($carnival)->isSunday())->toBeTrue()
        ->and(cardOn(brussels($carnival)->addDays(2)->format('Y-m-d')))->not->toBe('carnaval');
})->with([
    ['2026-04-05', '2026-02-15'],
    ['2027-03-28', '2027-02-07'],
    ['2028-04-16', '2028-02-27'],
    ['2030-04-21', '2030-03-03'],
    ['2035-03-25', '2035-02-04'],
]);

it('places the races, Mother\'s Day, Father\'s Day and the first school day', function () {
    expect(cardOn('2027-04-04'))->toBe('ronde-van-vlaanderen')
        ->and(cardOn('2027-04-11'))->toBe('parijs-roubaix')
        ->and(cardOn('2027-05-09'))->toBe('moederdag')
        ->and(cardOn('2027-08-15'))->toBe('moederdag')
        ->and(cardOn('2027-06-13'))->toBe('vaderdag')
        ->and(cardOn('2027-09-01'))->toBe('eerste-schooldag')
        ->and(cardOn('2029-09-01'))->toBe('gewone-dag')
        ->and(cardOn('2029-09-03'))->toBe('eerste-schooldag')
        ->and(cardOn('2030-09-02'))->toBe('eerste-schooldag');
});

it('shows a family birthday on 29 February on 28 February in other years', function () {
    config(['frame.birthdays' => [
        ['name' => 'Kind', 'date' => '2016-02-29', 'family' => true],
        ['name' => 'Oma', 'date' => '1950-03-03'],
    ]]);

    expect(cardOn('2032-02-29'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2032-02-28'))->toBe('gewone-dag')
        ->and(cardOn('2027-02-28'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2027-03-03'))->toBe('gewone-dag');
});

it('shows the wedding day', function () {
    config(['frame.wedding_day' => '09-11']);

    expect(cardOn('2027-09-11'))->toBe('trouwdag');
});

it('moves the races and carnival in a year, and Parijs-Roubaix follows a moved Ronde', function () {
    config(['frame.date_cards.moved' => [
        ['card' => 'ronde-van-vlaanderen', 'date' => '2028-04-03'],
        ['card' => 'carnaval', 'date' => '2028-02-29'],
        ['card' => 'parijs-roubaix', 'date' => '2029-04-14'],
    ]]);

    expect(cardOn('2028-04-02'))->toBe('gewone-dag')
        ->and(cardOn('2028-04-03'))->toBe('ronde-van-vlaanderen')
        ->and(cardOn('2028-04-09'))->toBe('gewone-dag')
        ->and(cardOn('2028-04-10'))->toBe('parijs-roubaix')
        ->and(cardOn('2028-02-29'))->toBe('carnaval')
        ->and(cardOn('2028-02-27'))->toBe('gewone-dag')
        ->and(cardOn('2029-04-08'))->toBe('gewone-dag')
        ->and(cardOn('2029-04-14'))->toBe('parijs-roubaix')
        ->and(cardOn('2027-04-04'))->toBe('ronde-van-vlaanderen');
});

it('switches cards off and forces a card on a date', function () {
    config([
        'frame.date_cards.off' => ['halloween', 'pasen'],
        'frame.date_cards.forced' => [['card' => 'verjaardag-in-huis', 'date' => '2027-06-10']],
    ]);

    expect(cardOn('2027-10-31'))->toBe('uur-verzetten')
        ->and(cardOn('2027-03-28'))->toBe('uur-verzetten')
        ->and(cardOn('2027-06-10'))->toBe('verjaardag-in-huis (forced)')
        ->and(app(ChooseDateCardAction::class)->execute(brussels('2027-06-10'))->card()->decoration)->toBe('verjaardag-in-huis')
        ->and(cardOn('2028-06-10'))->toBe('gewone-dag');
});

it('chooses a weather card only with a forecast, by the thresholds', function () {
    expect(cardOn('2027-03-09'))->toBe('gewone-dag')
        ->and(cardOn('2027-03-09', rain(4.9)))->toBe('gewone-dag')
        ->and(cardOn('2027-03-09', rain(5)))->toBe('regendag-licht')
        ->and(cardOn('2027-03-09', rain(10)))->toBe('regendag')
        ->and(cardOn('2027-03-09', rain(19.9)))->toBe('regendag')
        ->and(cardOn('2027-03-09', rain(20)))->toBe('regendag-zwaar')
        ->and(cardOn('2027-01-14', new DayWeatherData(1, 1, 0.5, 2)))->toBe('sneeuw-of-vorst')
        ->and(cardOn('2027-01-14', new DayWeatherData(-1, 0, 0, 2)))->toBe('sneeuw-of-vorst')
        ->and(cardOn('2027-04-20', new DayWeatherData(1, 0, 2, 2)))->toBe('gewone-dag')
        ->and(cardOn('2027-07-10', new DayWeatherData(25, 0, 0, 2)))->toBe('gewone-dag')
        ->and(cardOn('2027-07-10', new DayWeatherData(25.5, 0, 0, 2)))->toBe('warme-dag')
        ->and(cardOn('2027-10-08', new DayWeatherData(14, 0, 0, 6)))->toBe('herfstwind')
        ->and(cardOn('2027-03-08', new DayWeatherData(14, 0, 0, 8)))->toBe('gewone-dag')
        ->and(cardOn('2027-12-24', rain(30)))->toBe('kerstavond');
});

/*
 * The scenarios are the design reference and stay as they were drawn. Where a later decision
 * moved a card, the rules no longer give the design's card on that date, and this says why.
 */
it('gives the six design scenarios the card they show, except where a decision moved the card', function (string $slug, ?string $ruleGives) {
    $scenarios = app(ScenarioRepository::class);
    $frame = $scenarios->find($slug);

    $choice = app(ChooseDateCardAction::class)->execute($frame->updatedAt, $scenarios->weather($slug));

    if ($ruleGives === null) {
        expect($choice->card())->toEqual($frame->dateCard);

        return;
    }

    expect($choice->card()->decoration)->not->toBe($frame->dateCard->decoration)
        ->and($choice->ruleName())->toBe($ruleGives);
})->with([
    'kerstavond' => ['2026-12-24_1600_kerstavond', null],
    'sneeuw' => ['2027-01-14_0700_sneeuw', null],
    'gewone dag' => ['2027-02-07_1000_gewone-dag', 'carnaval'],
    '1 mei' => ['2027-05-01_0900_1-mei', null],
    'nationale feestdag' => ['2027-07-21_1800_nationale-feestdag', null],
    'halloween' => ['2027-10-25_1700_halloween-afval', 'gewone-dag'],
]);

it('shows New Year over the turn of the year, in local days', function () {
    expect(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2027-12-30 22:59 UTC'))->ruleName())->toBe('kerst-stap-7')
        ->and(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2027-12-30 23:00 UTC'))->ruleName())->toBe('nieuwjaar')
        ->and(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2028-01-01 22:59 UTC'))->ruleName())->toBe('nieuwjaar')
        ->and(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2028-01-01 23:00 UTC'))->ruleName())->toBe('gewone-dag')
        ->and(app(ChooseDateCardAction::class)->execute(brussels('2027-12-31'))->card()->month)->toBe('december');
});

it('takes the local day of a moment in UTC', function () {
    expect(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2027-03-27 23:30 UTC'))->ruleName())->toBe('pasen')
        ->and(app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse('2027-03-27 23:30 UTC'))->day->format('Y-m-d'))->toBe('2027-03-28');
});
