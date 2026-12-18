{{-- The widgets of a time travel moment at 1:1 in the ink theme: the band with its date card, then the widgets that lost on score and those with nothing to show (as their empty shell). --}}
<x-frame.page :settings="$settings" body-class="time-travel-sheet">
    @include('time-travel.style')

    <div class="cards">
        <div class="card" data-widget="datum">
            <x-frame.date-card :card="$dateCard" />
            <div class="verdict">
                <div class="head"><span>Date card</span></div>
                <p>{{ $dateCardReason }}</p>
            </div>
        </div>
        @foreach($widgets as $widget)
            @php($verdict = collect($verdicts)->first(fn ($verdict) => $verdict->outcome->isShown() && $verdict->widget->title === $widget->title))
            <div class="card" data-widget="{{ $verdict?->kind->value }}">
                <x-frame.widget :widget="$widget" />
                @if($verdict)
                    @include('time-travel.verdict', ['verdict' => $verdict, 'cut' => $cut])
                @endif
            </div>
        @endforeach
    </div>

    <h2 id="not-shown">Not shown</h2>
    <p class="lead">Every other widget the frame knows, and why it is not in the band at this moment. The near misses come first.</p>

    @if($verdicts === [])
        <p class="note">This device frame has no scores, so the page cannot say which widgets were left out.</p>
    @else
        @foreach([
            ['Lost on score', 'These widgets had something to show, drawn here as the frame would have drawn them, but their total stayed under the red line.', $lost, 'None: every widget that wanted a column got one.'],
            ['Nothing to show', 'These widgets did not ask for a column: their value stayed under its threshold in config.yaml, it was not their time of day, or their source had no data.', $absent, 'None.'],
        ] as [$title, $lead, $group, $none])
            <h3>{{ $title }} ({{ count($group) }})</h3>
            <p class="lead">{{ $lead }}</p>
            @if($group === [])
                <p class="lead">{{ $none }}</p>
            @else
                <div class="cards">
                    @foreach($group as $verdict)
                        <div @class(['card', 'ghost' => $verdict->candidate === null]) data-widget="{{ $verdict->kind->value }}">
                            <x-frame.widget :widget="$verdict->widget" />
                            @include('time-travel.verdict', ['verdict' => $verdict, 'cut' => $cut])
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach
    @endif
</x-frame.page>
