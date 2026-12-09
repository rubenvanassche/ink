<?php

namespace Database\Seeders;

use App\Calendar\Actions\RefreshCalendarAction;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/*
 * For local development only: invented events for the calendars of
 * resources/config.example.yaml, around the current week, so the frame shows every layout
 * rule without Home Assistant. It replaces the stored events of those calendars.
 *
 *     php artisan db:seed --class=SampleCalendarsSeeder
 */
class SampleCalendarsSeeder extends Seeder
{
    public function run(RefreshCalendarAction $refreshCalendar): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample calendars are for local development only.');
        }

        $now = CarbonImmutable::now(config('frame.schedule.timezone'));
        $monday = $now->startOfWeek(CarbonImmutable::MONDAY);

        [$from, $until] = $refreshCalendar->range($now);

        $events = [
            'calendar.thuis' => [
                ['Etentje vrienden', $monday->addDays(5)->setTime(19, 0), $monday->addDays(5)->setTime(23, 0)],
                ['Poetsvrouw', $monday->addDays(2)->setTime(9, 0), $monday->addDays(2)->setTime(12, 0)],
                ['Poetsvrouw', $monday->addDays(16)->setTime(9, 0), $monday->addDays(16)->setTime(12, 0)],
                ['Poetsvrouw', $monday->addDays(30)->setTime(9, 0), $monday->addDays(30)->setTime(12, 0)],
                ['PMD ophaling', $monday->addDays(8), $monday->addDays(9)],
                ['Weekendje weg', $monday->addDays(25)->setTime(18, 0), $monday->addDays(27)->setTime(16, 0)],
                ['Kapper', $monday->addDays(10)->setTime(10, 0), $monday->addDays(10)->setTime(11, 0)],
                ['Nieuwjaarsreceptie', $monday->addDays(33)->setTime(15, 0), $monday->addDays(33)->setTime(18, 0)],
            ],
            'calendar.papa' => [
                ['Thuiswerk', $monday->addDays(1), $monday->addDays(2)],
                ['Teamdag', $monday->addDays(10)->setTime(8, 30), $monday->addDays(10)->setTime(17, 0)],
                ['Verlof', $monday->addDays(17), $monday->addDays(22)],
                ['Tandarts', $monday->addDays(10)->setTime(16, 0), $monday->addDays(10)->setTime(16, 30)],
            ],
            'calendar.mama' => [
                ['Ouderschapsverlof mama', $monday, $monday->addDay()],
                ['Ouderschapsverlof mama', $monday->addWeeks(2), $monday->addWeeks(2)->addDay()],
                ['Ouderschapsverlof mama', $monday->addWeeks(4), $monday->addWeeks(4)->addDay()],
                ['Congres', $monday->addDays(18), $monday->addDays(21)],
                ['Yoga', $monday->addDays(10)->setTime(19, 30), $monday->addDays(10)->setTime(21, 0)],
            ],
            'calendar.kind' => [
                ['Kerstvakantie', $monday->addDays(12), $monday->addDays(28)],
                ['Kijkdag school', $monday->addDays(3)->setTime(14, 0), $monday->addDays(3)->setTime(16, 0)],
                ['Feestje klas', $monday->addDays(10)->setTime(13, 0), $monday->addDays(10)->setTime(15, 0)],
            ],
            'calendar.oma_en_opa' => [
                ['Familiedag', $monday->addDays(13), $monday->addDays(14)],
                ['Uitstap zee', $monday->addDays(19), $monday->addDays(21)],
            ],
        ];

        foreach ($events as $entityId => $calendarEvents) {
            $calendar = Calendar::query()->updateOrCreate(['entity_id' => $entityId], [
                'refreshed_at' => $now->utc(),
                'refreshed_from' => $from->utc(),
                'refreshed_until' => $until->utc(),
            ]);

            $calendar->events()->delete();

            foreach ($calendarEvents as $index => [$title, $start, $end]) {
                $allDay = $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00';

                CalendarEvent::query()->create([
                    'calendar_id' => $calendar->id,
                    'key' => "sample-{$index}",
                    'title' => $title,
                    'all_day' => $allDay,
                    'starts_on' => $allDay ? $start->format('Y-m-d') : null,
                    'ends_on' => $allDay ? $end->format('Y-m-d') : null,
                    'starts_at' => $allDay ? null : $start->utc(),
                    'ends_at' => $allDay ? null : $end->utc(),
                ]);
            }

            $this->command?->info('Stored '.count($calendarEvents)." sample events for {$entityId}.");
        }
    }
}
