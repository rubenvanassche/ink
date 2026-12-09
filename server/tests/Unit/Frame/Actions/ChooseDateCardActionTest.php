<?php

use App\Frame\Actions\ChooseDateCardAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\DayWeatherData;
use App\Frame\Scenarios\ScenarioRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cardOn(string $day, ?DayWeatherData $weather = null): string
{
    return app(ChooseDateCardAction::class)->execute(brussels($day), $weather)->decoration ?? 'gewone-dag';
}

function rain(float $mm): DayWeatherData
{
    return new DayWeatherData(maxTemperature: 12, precipitationMm: $mm, snowfallCm: 0, windBeaufort: 3);
}

it('gives every occasion its card, and the one that wins where two meet', function (string $day, string $card) {
    config([
        'frame.birthdays' => [['name' => 'Ouder', 'date' => '1985-04-09', 'family' => true], ['name' => 'Oma', 'date' => '1950-05-02']],
        'frame.wedding_day' => '2012-09-11',
    ]);

    expect(cardOn($day))->toBe($card);
})->with([
    ['2027-04-09', 'verjaardag-in-huis'],
    ['2027-05-02', 'gewone-dag'],
    ['2027-09-11', 'trouwdag'],
    ['2026-12-05', 'gewone-dag'],
    ['2026-12-06', 'sinterklaas'],
    ['2026-12-07', 'kerst-stap-1'],
    ['2026-12-09', 'kerst-stap-1'],
    ['2026-12-10', 'kerst-stap-2'],
    ['2026-12-13', 'kerst-stap-3'],
    ['2026-12-16', 'kerst-stap-4'],
    ['2026-12-19', 'kerst-stap-5'],
    ['2026-12-21', 'kortste-dag'],
    ['2027-12-21', 'kerst-stap-5'],
    ['2027-12-22', 'kortste-dag'],
    ['2026-12-23', 'kerst-stap-6'],
    ['2026-12-24', 'kerstavond'],
    ['2026-12-25', 'kerst-stap-7'],
    ['2026-12-30', 'kerst-stap-7'],
    ['2026-12-31', 'nieuwjaar'],
    ['2027-01-01', 'nieuwjaar'],
    ['2027-01-02', 'gewone-dag'],
    ['2027-01-06', 'driekoningen'],
    ['2027-02-14', 'valentijn'],
    ['2027-02-07', 'carnaval'],
    ['2027-02-08', 'gewone-dag'],
    ['2027-03-14', 'pi-dag'],
    ['2027-03-28', 'pasen'],
    ['2027-03-29', 'gewone-dag'],
    ['2027-04-04', 'ronde-van-vlaanderen'],
    ['2027-04-11', 'parijs-roubaix'],
    ['2026-04-05', 'ronde-van-vlaanderen'],
    ['2031-04-13', 'parijs-roubaix'],
    ['2030-04-21', 'pasen'],
    ['2029-04-01', 'ronde-van-vlaanderen'],
    ['2028-04-09', 'verjaardag-in-huis'],
    ['2026-04-01', '1-april'],
    ['2027-05-01', '1-mei'],
    ['2027-05-04', '4-mei'],
    ['2027-05-09', 'moederdag'],
    ['2027-08-15', 'moederdag'],
    ['2027-06-13', 'vaderdag'],
    ['2027-06-21', 'langste-dag'],
    ['2028-06-20', 'langste-dag'],
    ['2028-06-21', 'gewone-dag'],
    ['2027-07-21', '21-juli'],
    ['2029-09-01', 'gewone-dag'],
    ['2029-09-03', 'eerste-schooldag'],
    ['2030-09-02', 'eerste-schooldag'],
    ['2027-10-30', 'gewone-dag'],
    ['2027-10-31', 'halloween'],
    ['2026-10-25', 'uur-verzetten'],
    ['2027-11-11', 'wapenstilstand'],
    ['2027-08-13', 'vrijdag-de-13e'],
    ['2030-12-13', 'vrijdag-de-13e'],
]);

it('gives the family birthday card to family only, also from the contacts, and 29 February on 28 February', function () {
    config(['frame.birthdays' => [
        ['name' => 'Kind', 'date' => '2016-02-29', 'family' => true],
        ['name' => 'Oma', 'date' => '1950-03-03'],
    ]]);

    iCloudAccounts(1);
    storeContactBirthday(1, 'Lotte Janssens', '2016-03-29', family: true);
    storeContactBirthday(1, 'Jan Peeters', '03-30');

    expect(cardOn('2032-02-29'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2032-02-28'))->toBe('gewone-dag')
        ->and(cardOn('2027-02-28'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2027-03-03'))->toBe('gewone-dag')
        ->and(cardOn('2027-03-29'))->toBe('verjaardag-in-huis')
        ->and(cardOn('2027-03-30'))->toBe('gewone-dag');
});

it('chooses a weather card only with a forecast, by the thresholds and in its months', function () {
    expect(cardOn('2027-03-09'))->toBe('gewone-dag')
        ->and(cardOn('2027-03-09', rain(4.9)))->toBe('gewone-dag')
        ->and(cardOn('2027-03-09', rain(5)))->toBe('regendag-licht')
        ->and(cardOn('2027-03-09', rain(10)))->toBe('regendag')
        ->and(cardOn('2027-03-09', rain(19.9)))->toBe('regendag')
        ->and(cardOn('2027-03-09', rain(20)))->toBe('regendag-zwaar')
        ->and(cardOn('2027-01-14', new DayWeatherData(1, 1, 0.5, 2)))->toBe('sneeuw-of-vorst')
        ->and(cardOn('2027-01-14', new DayWeatherData(-1, 0, 0, 2)))->toBe('sneeuw-of-vorst')
        ->and(cardOn('2027-01-14', new DayWeatherData(-1, 25, 0, 8)))->toBe('sneeuw-of-vorst')
        ->and(cardOn('2027-04-20', new DayWeatherData(1, 0, 2, 2)))->toBe('gewone-dag')
        ->and(cardOn('2027-07-10', new DayWeatherData(25, 0, 0, 2)))->toBe('gewone-dag')
        ->and(cardOn('2027-07-10', new DayWeatherData(25.5, 0, 0, 2)))->toBe('warme-dag')
        ->and(cardOn('2027-10-08', new DayWeatherData(14, 0, 0, 6)))->toBe('herfstwind')
        ->and(cardOn('2027-10-08', new DayWeatherData(14, 12, 0, 6)))->toBe('regendag')
        ->and(cardOn('2027-03-08', new DayWeatherData(14, 0, 0, 8)))->toBe('gewone-dag')
        ->and(cardOn('2027-12-08', new DayWeatherData(-3, 0, 2, 2)))->toBe('kerst-stap-1')
        ->and(cardOn('2027-12-24', rain(30)))->toBe('kerstavond');
});

it('reads the weather thresholds from config', function () {
    config(['frame.date_cards.weather.hot_above_degrees' => 30]);

    expect(cardOn('2027-07-10', new DayWeatherData(29, 0, 0, 2)))->toBe('gewone-dag')
        ->and(cardOn('2027-07-10', new DayWeatherData(31, 0, 0, 2)))->toBe('warme-dag');
});

it('leaves out the cards that are off, so the next one wins', function () {
    config(['frame.date_cards.off' => ['halloween', 'pasen', 'regendag-zwaar']]);

    expect(cardOn('2027-10-31'))->toBe('uur-verzetten')
        ->and(cardOn('2027-03-28'))->toBe('uur-verzetten')
        ->and(cardOn('2027-03-09', rain(30)))->toBe('gewone-dag');
});

it('takes the local day of a moment in UTC', function (string $utc, string $card, string $day) {
    $chosen = app(ChooseDateCardAction::class)->execute(CarbonImmutable::parse("{$utc} UTC"));

    expect($chosen->decoration ?? 'gewone-dag')->toBe($card)
        ->and("{$chosen->day} {$chosen->month}")->toBe($day);
})->with([
    ['2027-12-30 22:59', 'kerst-stap-7', '30 december'],
    ['2027-12-30 23:00', 'nieuwjaar', '31 december'],
    ['2028-01-01 22:59', 'nieuwjaar', '1 januari'],
    ['2028-01-01 23:00', 'gewone-dag', '2 januari'],
    ['2027-03-27 23:30', 'pasen', '28 maart'],
]);

it('gives the card its Dutch weekday and month', function () {
    expect(app(ChooseDateCardAction::class)->execute(brussels('2027-03-28 15:00')))
        ->toEqual(new DateCardData('Zondag', '28', 'maart', 'pasen'));
});

/*
 * The scenarios are the design reference and stay as they were drawn. Where a later decision
 * moved a card, the rules no longer give the design's card on that date.
 */
it('gives the six design scenarios the card they show, except where a decision moved the card', function (string $slug, ?string $ruleGives) {
    $scenarios = app(ScenarioRepository::class);
    $frame = $scenarios->find($slug);

    $card = app(ChooseDateCardAction::class)->execute($frame->updatedAt, $scenarios->weather($slug));

    if ($ruleGives === null) {
        expect($card)->toEqual($frame->dateCard);

        return;
    }

    expect($card->decoration ?? 'gewone-dag')->toBe($ruleGives)
        ->and($card->decoration)->not->toBe($frame->dateCard->decoration);
})->with([
    'kerstavond' => ['2026-12-24_1600_kerstavond', null],
    'sneeuw' => ['2027-01-14_0700_sneeuw', null],
    'gewone dag' => ['2027-02-07_1000_gewone-dag', 'carnaval'],
    '1 mei' => ['2027-05-01_0900_1-mei', null],
    'nationale feestdag' => ['2027-07-21_1800_nationale-feestdag', null],
    'halloween' => ['2027-10-25_1700_halloween-afval', 'gewone-dag'],
]);
