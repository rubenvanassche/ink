<x-preview.layout title="Time travel">
    <h1>Time travel</h1>
    <p class="muted">
        The frame for {{ $moment->format('l j F Y, H:00') }} ({{ $moment->timezone->getName() }}).
        The calendar comes from the stored events, the public holidays and the birthdays of config.yaml.
        The date card is the card a device frame stored for that day, or else the card the rules give (without weather until milestone 6); this page never stores one.
        The photo and the widgets are still fake.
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
