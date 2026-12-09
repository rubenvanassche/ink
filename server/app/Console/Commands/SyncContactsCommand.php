<?php

namespace App\Console\Commands;

use App\Contacts\Actions\SyncContactsAction;
use App\Contacts\ContactsException;
use App\Contacts\ContactsSync;
use App\Contacts\ICloudAccount;
use App\Models\ContactAccount;
use App\Models\ContactBirthday;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncContactsCommand extends Command
{
    protected $signature = 'sync-contacts';

    protected $description = 'Store the birthdays of the contacts in the lists of config.yaml, for every iCloud account in the environment. Add -v to see the names.';

    public function handle(SyncContactsAction $syncContacts): int
    {
        $accounts = collect(ICloudAccount::all());

        $forgotten = ContactAccount::query()->whereNotIn('number', ICloudAccount::numbers())->delete();

        if ($forgotten > 0) {
            $this->comment("Forgot the stored birthdays of {$forgotten} ".Str::plural('account', $forgotten).' no longer in the environment.');
        }

        if ($accounts->isEmpty()) {
            $this->comment('No iCloud account is set (ICLOUD_1_USERNAME and ICLOUD_1_APP_PASSWORD), so the birthdays come from config.yaml only.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();

        $failed = 0;

        foreach ($accounts as $account) {
            $this->info("Syncing {$account->name()}...");

            try {
                $this->report($syncContacts->execute($account, $now));
            } catch (ContactsException $exception) {
                $failed++;

                $this->error("  {$exception->getMessage()} The stored birthdays stay.");
            }

            $this->names($account);
        }

        if ($failed > 0) {
            $this->error("{$failed} of {$accounts->count()} ".Str::plural('account', $accounts->count()).' failed.');

            return self::FAILURE;
        }

        $this->comment($accounts->count() === 1 ? 'The account is up to date.' : 'All accounts are up to date.');

        return self::SUCCESS;
    }

    protected function report(ContactsSync $sync): void
    {
        if (! $sync->changed) {
            $this->line("  Nothing changed since the last sync, the {$sync->birthdays} stored ".Str::plural('birthday', $sync->birthdays).' stay.');

            return;
        }

        $this->line("  {$sync->cardsWithBirthday} ".Str::plural('contact', $sync->cardsWithBirthday).' with a birthday.');

        $lists = [
            [config('frame.contacts.list'), $sync->listMembers, $sync->listBirthdays],
            [config('frame.contacts.family_list'), $sync->familyListMembers, $sync->familyListBirthdays],
        ];

        foreach ($lists as [$name, $members, $birthdays]) {
            if (blank($name)) {
                continue;
            }

            $this->line("  List \"{$name}\": {$members} ".Str::plural('member', $members).", {$birthdays} with a birthday.");
        }

        foreach ($sync->problems as $problem) {
            $this->warn("  {$problem}");
        }

        if ($sync->skippedBirthdays > 0) {
            $this->warn("  Skipped {$sync->skippedBirthdays} ".Str::plural('birthday', $sync->skippedBirthdays).' in a form that cannot be read, see the log.');
        }

        $this->line("  Stored {$sync->birthdays} ".Str::plural('birthday', $sync->birthdays).'.');
    }

    protected function names(ICloudAccount $account): void
    {
        if (! $this->output->isVerbose()) {
            return;
        }

        ContactBirthday::query()
            ->whereRelation('account', 'number', $account->number)
            ->orderBy('month')
            ->orderBy('day')
            ->get()
            ->each(fn (ContactBirthday $birthday) => $this->line(sprintf(
                '    %s%02d-%02d %s (first name %s)%s',
                $birthday->year === null ? '' : "{$birthday->year}-",
                $birthday->month,
                $birthday->day,
                $birthday->full_name,
                $birthday->first_name,
                $birthday->family ? ', family' : '',
            )));
    }
}
