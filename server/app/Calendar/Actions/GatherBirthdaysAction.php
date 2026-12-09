<?php

namespace App\Calendar\Actions;

use App\Calendar\Birthday;
use App\Contacts\ICloudAccount;
use App\Models\ContactBirthday;
use Illuminate\Support\Collection;

/*
 * Every birthday of the frame, from `birthdays` in config.yaml and from the stored contacts of
 * the iCloud accounts in the environment. The calendar, the Jarig widget and the date card
 * read only this list, so they do not know where a birthday came from.
 *
 * The label of a contact is the label of `contacts.labels` for its full name (without regard
 * to case), else its first name. When contacts with different full names share a first name
 * and a birthday, and none of them has a label in config.yaml, each of them shows with the
 * full name, so two people never merge into one.
 *
 * Then the same person shows once: birthdays with the same label (trimmed, without regard to
 * case) on the same month and day are one, whether they come from two accounts, two cards or
 * a card and config.yaml. The first one gives the label (config.yaml before the contacts,
 * then by account number); the year is the first one known, and family wins.
 */
class GatherBirthdaysAction
{
    /** @return Collection<int, Birthday> */
    public function execute(): Collection
    {
        return collect(config('frame.birthdays'))
            ->map(Birthday::fromConfig(...))
            ->merge($this->contacts())
            ->groupBy(fn (Birthday $birthday) => $birthday->key())
            ->map(fn (Collection $same) => new Birthday(
                $same->first()->name,
                $same->first()->month,
                $same->first()->day,
                $same->first(fn (Birthday $birthday) => $birthday->year !== null)?->year,
                $same->contains(fn (Birthday $birthday) => $birthday->family),
            ))
            ->values();
    }

    /** @return Collection<int, Birthday> */
    protected function contacts(): Collection
    {
        $accounts = ICloudAccount::numbers();

        if ($accounts === []) {
            return collect();
        }

        $labels = collect(config('frame.contacts.labels'))
            ->mapWithKeys(fn (array $label) => [mb_strtolower(trim($label['contact'])) => $label['label']]);

        $contacts = ContactBirthday::query()
            ->join('contact_accounts', 'contact_accounts.id', '=', 'contact_birthdays.contact_account_id')
            ->whereIn('contact_accounts.number', $accounts)
            ->orderBy('contact_accounts.number')
            ->orderBy('contact_birthdays.full_name')
            ->select('contact_birthdays.*')
            ->get();

        $clashes = $contacts
            ->reject(fn (ContactBirthday $contact) => $labels->has(mb_strtolower($contact->full_name)))
            ->groupBy(fn (ContactBirthday $contact) => $this->firstNameKey($contact))
            ->filter(fn (Collection $same) => $same->map(fn (ContactBirthday $contact) => mb_strtolower($contact->full_name))->unique()->count() > 1);

        return $contacts
            ->toBase()
            ->map(fn (ContactBirthday $contact) => new Birthday(
                match (true) {
                    $labels->has(mb_strtolower($contact->full_name)) => $labels->get(mb_strtolower($contact->full_name)),
                    $clashes->has($this->firstNameKey($contact)) => $contact->full_name,
                    default => $contact->first_name,
                },
                $contact->month,
                $contact->day,
                $contact->year,
                $contact->family,
            ));
    }

    protected function firstNameKey(ContactBirthday $contact): string
    {
        return mb_strtolower($contact->first_name)."|{$contact->month}-{$contact->day}";
    }
}
