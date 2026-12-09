<?php

use App\Contacts\Actions\GatherContactsStatusAction;
use App\Contacts\ContactsStatus;
use App\Models\ContactAccount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives one row per account of the environment, also one that never synced', function () {
    iCloudAccounts(1, 2);

    storeContactBirthday(1, 'Jan Peeters', '02-18');
    storeContactBirthday(3, 'Tom Wouters', '10-03');

    ContactAccount::query()->where('number', 1)->update(['list_members' => 4, 'problems' => ['This account has no list named "Gezin".']]);

    $statuses = app(GatherContactsStatusAction::class)->execute();

    expect(array_map(fn (ContactsStatus $status) => $status->number, $statuses))->toBe([1, 2])
        ->and($statuses[0]->birthdays)->toBe(1)
        ->and($statuses[0]->listMembers)->toBe(4)
        ->and($statuses[0]->problems)->toBe(['This account has no list named "Gezin".'])
        ->and($statuses[0]->syncedAt)->not->toBeNull()
        ->and($statuses[1]->birthdays)->toBe(0)
        ->and($statuses[1]->syncedAt)->toBeNull()
        ->and($statuses[1]->missingVariables)->toBe([]);
});

it('marks an error as failing only while it is newer than the last successful sync', function () {
    $now = CarbonImmutable::now();

    expect((new ContactsStatus(1, failedAt: $now, error: 'x'))->isFailing())->toBeTrue()
        ->and((new ContactsStatus(1, syncedAt: $now->subHour(), failedAt: $now, error: 'x'))->isFailing())->toBeTrue()
        ->and((new ContactsStatus(1, syncedAt: $now, failedAt: $now->subHour(), error: 'x'))->isFailing())->toBeFalse()
        ->and((new ContactsStatus(1))->isFailing())->toBeFalse();
});
