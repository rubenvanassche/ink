<?php

namespace App\Calendar\Actions;

use App\Calendar\Birthday;
use App\Models\ContactBirthday;
use Illuminate\Support\Collection;

/*
 * Every birthday of the frame: `birthdays` of config.yaml, then the stored contacts of the
 * iCloud accounts in the environment, shown by their first name or by their label in
 * `contacts.labels`. The same name on the same day is one person: the first one gives the
 * name, the first known year counts, and family wins.
 */
class GatherBirthdaysAction
{
    /** @return Collection<int, Birthday> */
    public function execute(): Collection
    {
        $labels = collect(config('frame.contacts.labels'))
            ->mapWithKeys(fn (array $label) => [mb_strtolower(trim($label['contact'])) => $label['label']]);

        $contacts = ContactBirthday::query()
            ->whereIn('account', array_column(config('services.icloud.accounts'), 'number'))
            ->orderBy('account')
            ->orderBy('full_name')
            ->get()
            ->map(fn (ContactBirthday $contact) => new Birthday(
                $labels->get(mb_strtolower($contact->full_name), $contact->first_name),
                $contact->month,
                $contact->day,
                $contact->year,
                $contact->family,
            ));

        return collect(config('frame.birthdays'))
            ->map(Birthday::fromConfig(...))
            ->merge($contacts)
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
}
