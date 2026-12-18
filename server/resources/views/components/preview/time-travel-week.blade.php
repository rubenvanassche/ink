@props(['week', 'moment', 'now'])
@php
    $interval = (int) config('frame.schedule.interval_minutes');
    $hours = collect($week)->first()->filter(fn ($slot) => $slot->isSlot)->map(fn ($slot) => $slot->at->format('H'));

    $describe = function ($slot) use ($now) {
        $parts = [$slot->at->format($slot->at->second === 0 ? 'D j M H:i' : 'D j M H:i:s')];

        $parts[] = match (true) {
            $slot->replayed === null && $slot->at->greaterThan($now) => 'built, after now',
            $slot->replayed === null => 'built, no device frame',
            $slot->startsFrame && $slot->isButtonPress() => 'button press, '.$slot->replayed,
            $slot->startsFrame => 'device frame '.$slot->replayed,
            default => 'still '.$slot->replayed,
        };

        if ($slot->isChange()) {
            $parts[] = 'changed: '.implode(', ', $slot->changes);
        }

        return implode('. ', $parts);
    };
@endphp
<div class="week" style="--slots: {{ $hours->count() }}" role="grid" aria-label="Moments of the week">
    <div class="week-row week-hours" aria-hidden="true">
        <span></span>
        @foreach($hours as $hour)
            <span>{{ $hour }}</span>
        @endforeach
    </div>
    @foreach($week as $date => $moments)
        @php
            $day = \Carbon\CarbonImmutable::parse($date, $moment->timezone);
            $slots = $moments->filter(fn ($slot) => $slot->isSlot)->values();
            $presses = $moments->reject(fn ($slot) => $slot->isSlot);
        @endphp
        <div @class(['week-row', 'is-today' => $day->isSameDay($now), 'is-chosen' => $day->isSameDay($moment)]) role="row">
            <span class="week-day" role="rowheader">{{ $day->isSameDay($now) ? 'Today' : $day->format('D') }} <small>{{ $day->format('j M') }}</small></span>
            @foreach($slots as $slot)
                @php
                    $until = $slots[$loop->index + 1]->at ?? $slot->at->addMinutes($interval);
                    $inside = $presses->filter(fn ($press) => $loop->first ? $press->at->lessThan($until) : $press->at->greaterThanOrEqualTo($slot->at) && $press->at->lessThan($until));
                @endphp
                <span class="cell">
                    <a
                        href="{{ route('preview.timeTravel.show', $slot->query()) }}"
                        @class([
                            'slot',
                            'starts' => $slot->startsFrame,
                            'carried' => $slot->replayed !== null && ! $slot->startsFrame,
                            'later' => $slot->replayed === null && $slot->at->greaterThan($now),
                            'change' => $slot->isChange() && $slot->changes !== ['new day'],
                            'chosen' => $slot->at->equalTo($moment),
                        ])
                        title="{{ $describe($slot) }}"
                        aria-label="{{ $describe($slot) }}"
                        @if($slot->at->equalTo($moment)) aria-current="true" @endif
                    ></a>
                    @foreach($inside as $press)
                        <a
                            href="{{ route('preview.timeTravel.show', $press->query()) }}"
                            @class(['press', 'change' => $press->isChange(), 'chosen' => $press->at->equalTo($moment)])
                            style="left: {{ round(max(0, min(1, $slot->at->diffInSeconds($press->at, false) / ($interval * 60))) * 100, 1) }}%"
                            title="{{ $describe($press) }}"
                            aria-label="{{ $describe($press) }}"
                            @if($press->at->equalTo($moment)) aria-current="true" @endif
                        ></a>
                    @endforeach
                </span>
            @endforeach
        </div>
    @endforeach
</div>
<ul class="week-legend">
    <li><i class="swatch starts"></i>A device frame starts</li>
    <li><i class="swatch carried"></i>The panel still shows an earlier device frame</li>
    <li><i class="swatch"></i>Built from stored data</li>
    <li><i class="swatch later"></i>After now</li>
    <li><i class="swatch press-swatch"></i>Button press</li>
    <li><i class="swatch change-swatch"></i>The picture changes</li>
</ul>
