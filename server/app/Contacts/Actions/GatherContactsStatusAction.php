<?php

namespace App\Contacts\Actions;

use App\Contacts\ContactsStatus;
use App\Contacts\ICloudAccount;
use App\Models\ContactAccount;

/*
 * Every iCloud account of the environment with its stored birthdays and the state of its last
 * sync, one row per account so a failing one shows. An account that never synced shows
 * without numbers.
 */
class GatherContactsStatusAction
{
    /** @return array<int, ContactsStatus> */
    public function execute(): array
    {
        $stored = ContactAccount::query()
            ->withCount('birthdays')
            ->whereIn('number', ICloudAccount::numbers())
            ->get()
            ->keyBy('number');

        return collect(ICloudAccount::all())
            ->map(function (ICloudAccount $account) use ($stored) {
                $model = $stored->get($account->number);

                return new ContactsStatus(
                    number: $account->number,
                    missingVariables: $account->missingVariables(),
                    birthdays: $model?->birthdays_count ?? 0,
                    cardsWithBirthday: $model?->cards_with_birthday,
                    listMembers: $model?->list_members,
                    listBirthdays: $model?->list_birthdays,
                    familyListMembers: $model?->family_list_members,
                    familyListBirthdays: $model?->family_list_birthdays,
                    skippedBirthdays: $model?->skipped_birthdays ?? 0,
                    problems: $model?->problems ?? [],
                    syncedAt: $model?->synced_at,
                    changedAt: $model?->changed_at,
                    failedAt: $model?->failed_at,
                    error: $model?->error,
                );
            })
            ->values()
            ->all();
    }
}
