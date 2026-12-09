<?php

namespace App\Contacts\Actions;

use App\Contacts\AddressBook;
use App\Contacts\ContactsException;
use App\Contacts\ContactsSync;
use App\Contacts\ICloudAccount;
use App\Contacts\ICloudContacts;
use App\Contacts\VCard;
use App\Models\ContactAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
 * Replaces the stored birthdays of one iCloud account with those of the members of the two
 * lists of config.yaml (`contacts.list` and `contacts.family_list`). A sync asks for the
 * address book and its ctag; when the ctag and the list names are those of the last stored
 * sync, it stops there (one request). Otherwise it asks for the lists and for the cards with
 * a birthday (two more requests) and swaps the stored birthdays in one transaction. Only the
 * fields the frame needs are kept; the cards themselves are never written anywhere.
 *
 * When iCloud fails, the stored birthdays stay and the account keeps the error for the status
 * block, also after a later success, which the block then shows as no longer current.
 */
class SyncContactsAction
{
    public function __construct(protected ICloudContacts $contacts) {}

    /** @throws ContactsException */
    public function execute(ICloudAccount $account, CarbonImmutable $now): ContactsSync
    {
        $model = $this->model($account);

        try {
            return $this->sync($account, $model, $now);
        } catch (ContactsException $exception) {
            $model->update(['failed_at' => $now->utc(), 'error' => $exception->getMessage()]);

            throw $exception;
        }
    }

    /** @throws ContactsException */
    protected function sync(ICloudAccount $account, ContactAccount $model, CarbonImmutable $now): ContactsSync
    {
        $missing = $account->missingVariables();

        if ($missing !== []) {
            throw ContactsException::notConfigured($missing);
        }

        $list = $this->listName('frame.contacts.list');
        $familyList = $this->listName('frame.contacts.family_list');

        if ($list === null && $familyList === null) {
            throw ContactsException::listsMissing();
        }

        $addressBook = $this->contacts->addressBook($account, $model->home_url);

        $lists = json_encode([$list, $familyList]);

        if ($this->isUnchanged($model, $addressBook, $lists)) {
            $model->update(['home_url' => $addressBook->home, 'synced_at' => $now->utc()]);

            return ContactsSync::unchanged($model);
        }

        $groups = collect($this->contacts->groups($account, $addressBook));

        $notFound = collect([$list, $familyList])
            ->filter()
            ->reject(fn (string $name) => $this->groupNamed($groups, $name) !== null)
            ->values();

        if ($notFound->count() === collect([$list, $familyList])->filter()->count()) {
            throw ContactsException::listsNotFound($notFound->all());
        }

        $listMembers = $this->members($groups, $list);
        $familyMembers = $this->members($groups, $familyList);

        $cards = collect($this->contacts->cardsWithBirthday($account, $addressBook))
            ->filter(fn (VCard $card) => $card->uid !== null)
            ->unique(fn (VCard $card) => $card->uid);

        $members = $cards->filter(fn (VCard $card) => isset($listMembers[$card->uid]) || isset($familyMembers[$card->uid]));

        $unreadable = $members->filter(fn (VCard $card) => $card->birthday === null);

        $unreadable->each(fn (VCard $card) => Log::warning("Contacts {$account->name()}: skipped a birthday in a form that cannot be read: {$card->unreadableBirthday}"));

        $rows = $members
            ->filter(fn (VCard $card) => $card->birthday !== null)
            ->map(fn (VCard $card) => [
                'contact_account_id' => $model->id,
                'uid_hash' => hash('sha256', $card->uid),
                'first_name' => mb_substr($card->firstName, 0, 255),
                'full_name' => mb_substr($card->fullName, 0, 255),
                'month' => $card->birthday->month,
                'day' => $card->birthday->day,
                'year' => $card->birthday->year,
                'family' => isset($familyMembers[$card->uid]),
            ])
            ->values();

        $problems = $notFound->map(fn (string $name) => "This account has no list named \"{$name}\".")->all();

        $sync = new ContactsSync(
            changed: true,
            cardsWithBirthday: $cards->count(),
            listMembers: count($listMembers),
            listBirthdays: $cards->filter(fn (VCard $card) => $card->birthday !== null && isset($listMembers[$card->uid]))->count(),
            familyListMembers: count($familyMembers),
            familyListBirthdays: $cards->filter(fn (VCard $card) => $card->birthday !== null && isset($familyMembers[$card->uid]))->count(),
            birthdays: $rows->count(),
            skippedBirthdays: $unreadable->count(),
            problems: $problems,
        );

        DB::transaction(function () use ($model, $rows, $addressBook, $lists, $sync, $now) {
            $model->birthdays()->delete();

            $rows->chunk(200)->each(fn (Collection $chunk) => DB::table('contact_birthdays')->insert($chunk->all()));

            $model->update([
                'home_url' => $addressBook->home,
                'ctag' => $addressBook->ctag,
                'lists' => $lists,
                'cards_with_birthday' => $sync->cardsWithBirthday,
                'list_members' => $sync->listMembers,
                'list_birthdays' => $sync->listBirthdays,
                'family_list_members' => $sync->familyListMembers,
                'family_list_birthdays' => $sync->familyListBirthdays,
                'skipped_birthdays' => $sync->skippedBirthdays,
                'problems' => $sync->problems,
                'synced_at' => $now->utc(),
                'changed_at' => $now->utc(),
            ]);
        });

        return $sync;
    }

    /*
     * Another Apple ID under the same number is another account: what was stored for the old
     * one goes, its address book home included.
     */
    protected function model(ICloudAccount $account): ContactAccount
    {
        ContactAccount::query()
            ->where('number', $account->number)
            ->where('username_hash', '!=', $account->usernameHash())
            ->delete();

        return ContactAccount::query()->firstOrCreate(
            ['number' => $account->number],
            ['username_hash' => $account->usernameHash()],
        );
    }

    protected function listName(string $key): ?string
    {
        $name = trim((string) config($key));

        return $name === '' ? null : $name;
    }

    protected function isUnchanged(ContactAccount $model, AddressBook $addressBook, string $lists): bool
    {
        if ($model->changed_at === null || $addressBook->ctag === null) {
            return false;
        }

        return $addressBook->ctag === $model->ctag && $lists === $model->lists;
    }

    /** @param Collection<int, VCard> $groups */
    protected function groupNamed(Collection $groups, string $name): ?VCard
    {
        return $groups->first(fn (VCard $group) => mb_strtolower($group->fullName) === mb_strtolower($name));
    }

    /**
     * @param  Collection<int, VCard>  $groups
     * @return array<string, true> the UIDs of the members of every list with this name
     */
    protected function members(Collection $groups, ?string $name): array
    {
        if ($name === null) {
            return [];
        }

        return $groups
            ->filter(fn (VCard $group) => mb_strtolower($group->fullName) === mb_strtolower($name))
            ->flatMap(fn (VCard $group) => $group->members)
            ->unique()
            ->mapWithKeys(fn (string $uid) => [$uid => true])
            ->all();
    }
}
