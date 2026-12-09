<?php

use App\Calendar\Actions\GatherBirthdaysAction;
use App\Calendar\Birthday;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array<int, string> */
function gatheredBirthdays(): array
{
    return app(GatherBirthdaysAction::class)
        ->execute()
        ->map(fn (Birthday $birthday) => sprintf('%s %s%02d-%02d%s', $birthday->name, $birthday->year === null ? '' : "{$birthday->year}-", $birthday->month, $birthday->day, $birthday->family ? ' family' : ''))
        ->all();
}

it('gives the birthdays of config.yaml alone without an account, as before', function () {
    config(['frame.birthdays' => [
        ['name' => 'Oma', 'date' => '1950-01-20'],
        ['name' => 'Lotte', 'date' => '06-12', 'family' => true],
    ]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');

    expect(gatheredBirthdays())->toBe(['Oma 1950-01-20', 'Lotte 06-12 family']);
});

it('adds the contacts of the accounts in the environment with their first name', function () {
    iCloudAccounts(1);

    config(['frame.birthdays' => [['name' => 'Oma', 'date' => '1950-01-20']]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Lotte Janssens', '2016-06-12', family: true);

    expect(gatheredBirthdays())->toBe(['Oma 1950-01-20', 'Jan 02-18', 'Lotte 2016-06-12 family']);
});

it('leaves out the contacts of an account that is no longer in the environment', function () {
    iCloudAccounts(2);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(2, 'Lotte Janssens', '2016-06-12');

    expect(gatheredBirthdays())->toBe(['Lotte 2016-06-12']);
});

it('shows the same person once across accounts, keeping the year and family', function () {
    iCloudAccounts(1, 2);

    storeContactBirthday(1, 'Lotte Janssens', '06-12');
    storeContactBirthday(2, 'Lotte Janssens', '2016-06-12', family: true);

    expect(gatheredBirthdays())->toBe(['Lotte 2016-06-12 family']);
});

it('shows a contact and an entry of config.yaml with the same name on the same day once', function () {
    iCloudAccounts(1);

    config(['frame.birthdays' => [['name' => 'lotte ', 'date' => '06-12', 'family' => true]]]);

    storeContactBirthday(1, 'Lotte Janssens', '2016-06-12');

    expect(gatheredBirthdays())->toBe(['lotte  2016-06-12 family']);
});

it('keeps the first year when two copies have different years', function () {
    iCloudAccounts(1, 2);

    storeContactBirthday(1, 'Jan Peeters', '1970-02-18');
    storeContactBirthday(2, 'Jan Peeters', '1971-02-18');

    expect(gatheredBirthdays())->toBe(['Jan 1970-02-18']);
});

it('keeps two people with the same first name on different days', function () {
    iCloudAccounts(1);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Jan Claes', '09-30');

    expect(gatheredBirthdays())->toBe(['Jan 09-30', 'Jan 02-18']);
});

it('shows the full names when two different people share a first name and a birthday', function () {
    iCloudAccounts(1, 2);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Jan Claes', '02-18');
    storeContactBirthday(2, 'Jan Peeters', '1970-02-18');

    expect(gatheredBirthdays())->toBe(['Jan Claes 02-18', 'Jan Peeters 1970-02-18']);
});

it('uses the label of config.yaml for a full name, without regard to case', function () {
    iCloudAccounts(1);

    config(['frame.contacts.labels' => [['contact' => 'jan peeters', 'label' => 'Nonkel Jan']]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Jan Claes', '09-30');

    expect(gatheredBirthdays())->toBe(['Jan 09-30', 'Nonkel Jan 02-18']);
});

it('gives the label to every contact with that full name', function () {
    iCloudAccounts(1, 2);

    config(['frame.contacts.labels' => [['contact' => 'Jan Peeters', 'label' => 'Nonkel Jan']]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(2, 'Jan Peeters', '1970-02-18');

    expect(gatheredBirthdays())->toBe(['Nonkel Jan 1970-02-18']);
});

it('lets a label solve a shared first name without the full names', function () {
    iCloudAccounts(1);

    config(['frame.contacts.labels' => [['contact' => 'Jan Claes', 'label' => 'Peter Jan']]]);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(1, 'Jan Claes', '02-18');

    expect(gatheredBirthdays())->toBe(['Peter Jan 02-18', 'Jan 02-18']);
});

it('merges a labelled contact with the entry of config.yaml it replaces', function () {
    iCloudAccounts(1);

    config([
        'frame.birthdays' => [['name' => 'Nonkel Jan', 'date' => '02-18']],
        'frame.contacts.labels' => [['contact' => 'Jan Peeters', 'label' => 'Nonkel Jan']],
    ]);

    storeContactBirthday(1, 'Jan Peeters', '1970-02-18');

    expect(gatheredBirthdays())->toBe(['Nonkel Jan 1970-02-18']);
});
