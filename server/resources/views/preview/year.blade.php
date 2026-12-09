<x-preview.layout title="Year {{ $year }}">
    <style>
        table.rules { border-collapse: collapse; background: #F4F2ED; font-size: 13px; }
        table.rules th, table.rules td { padding: 3px 10px; border-bottom: 1px solid #D6D1C6; text-align: left; vertical-align: top; }
        iframe.sheet { display: block; width: 100%; border: 0; min-height: 400px; }
    </style>

    <h1>Date cards of {{ $year }}</h1>
    <p class="muted" style="max-width: 1100px;">
        The card every day of the year gets from the rules in <code>App\Frame\DateCards\DateCardRules</code> and <code>config.yaml</code>, as real cards in the ink theme.
        Ordinary days are grey. Weather is not known ahead, so the year shows no weather cards unless you pick a weather for every day.
        Click a day to see what it gets with each weather. A device frame keeps the card of its first render of the day; this page stores nothing.
    </p>

    <form class="inline" method="get" action="{{ route('preview.year.show') }}" style="margin-bottom: 16px;">
        <a href="{{ route('preview.year.show', [...$choices, 'year' => $year - 1, 'day' => null]) }}">{{ $year - 1 }}</a>
        <label for="year">Year</label>
        <input type="number" name="year" id="year" value="{{ $year }}" min="2000" max="2099" style="width: 90px;">
        <label for="weather">Weather on every day</label>
        <select name="weather" id="weather">
            <option value="">None</option>
            @foreach($samples as $sample)
                <option value="{{ $sample->value }}" @selected($sample === $weather)>{{ $sample->label() }}</option>
            @endforeach
        </select>
        <label for="show">Show</label>
        <select name="show" id="show">
            <option value="all">Every day</option>
            <option value="special" @selected($onlySpecial)>Special days only, at 1:1</option>
        </select>
        <label for="scale">Size</label>
        <select name="scale" id="scale">
            <option value="half">Half</option>
            <option value="full" @selected($fullScale)>1:1</option>
        </select>
        <button type="submit">Show</button>
        <a href="{{ route('preview.year.show', [...$choices, 'year' => $year + 1, 'day' => null]) }}">{{ $year + 1 }}</a>
    </form>

    @if($day !== null)
        <h2>{{ $day->format('l j F Y') }} with each weather</h2>
        <iframe class="sheet" src="{{ route('dateCardYear', [...$choices, 'theme' => 'ink']) }}" onload="this.style.height = this.contentDocument.documentElement.scrollHeight + 'px'"></iframe>
        <h2>The whole year</h2>
    @endif

    <iframe class="sheet" src="{{ route('dateCardYear', [...$choices, 'day' => null, 'theme' => 'ink']) }}" onload="this.style.height = this.contentDocument.documentElement.scrollHeight + 'px'"></iframe>

    <h2>The rules</h2>
    <p class="muted">Highest priority first. On a day the highest rule that applies wins.</p>
    <table class="rules">
        <tr><th>Card</th><th>Name</th><th>Kind</th><th>Priority</th><th>When</th></tr>
        @foreach($rules as $rule)
            <tr>
                <td>{{ $rule->decoration->title() }}</td>
                <td><code>{{ $rule->name() }}</code></td>
                <td>{{ $rule->kind->value }}</td>
                <td>{{ $rule->priority }}</td>
                <td>{{ $rule->occasion->description() }}</td>
            </tr>
        @endforeach
        <tr><td>Gewone dag</td><td><code>gewone-dag</code></td><td></td><td>0</td><td>every other day</td></tr>
    </table>
</x-preview.layout>
