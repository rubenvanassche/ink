<x-preview.layout title="Time travel">
    <h1>Time travel</h1>
    <p class="muted">
        The frame for {{ $moment->format('l j F Y, H:00') }} ({{ $moment->timezone->getName() }}).
        @if($replayed)
            This replays the device frame <code>{{ $replayed->directory }}</code>, the one the panel showed at that moment, from its stored snapshot: calendar, date card, weather and widgets exactly as they were.
        @else
            No device frame covers this moment, so the page builds it: the calendar from the stored events, the public holidays and the birthdays of config.yaml, the date card a device frame stored for that day or else the card the rules give without weather (this page never stores one), and no weather, so Weer shows empty values and only the widgets that need no weather appear.
            The photo is still fake.
        @endif
    </p>

    <form class="inline" method="get" action="{{ route('preview.timeTravel.show') }}" style="margin-bottom: 16px;">
        <label for="date">Date</label>
        <input type="date" name="date" id="date" value="{{ $moment->format('Y-m-d') }}">
        <label for="hour">Hour</label>
        <select name="hour" id="hour">
            @foreach(range(0, 23) as $hour)
                <option value="{{ $hour }}" @selected($hour === $moment->hour)>{{ sprintf('%02d:00', $hour) }}</option>
            @endforeach
        </select>
        <button type="submit">Show</button>
        <a href="{{ route('preview.timeTravel.show', ['date' => $moment->subWeek()->format('Y-m-d'), 'hour' => $moment->hour]) }}">One week back</a>
        <a href="{{ route('preview.timeTravel.show', ['date' => $moment->addWeek()->format('Y-m-d'), 'hour' => $moment->hour]) }}">One week ahead</a>
    </form>

    @foreach($notes as $note)
        <p class="note">{{ $note }}</p>
    @endforeach

    <h2>The band</h2>
    <x-preview.candidates :candidates="$frame->candidates" :weather="$frame->weatherReport" :groceries="$frame->groceryList" :garbage="$frame->garbageSchedule" />

    <h2>1:1 viewer</h2>
    <x-preview.viewer
        id="time-travel"
        :width="1200"
        :height="1600"
        selected="Ink (adapted)"
        :images="[
            'Screen' => $rendered->url('screen.png'),
            'Ink (measured)' => $rendered->url('ink.png'),
            'Ink (adapted)' => $rendered->url('ink-adapted.png'),
        ]"
    />
</x-preview.layout>
