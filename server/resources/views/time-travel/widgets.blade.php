{{-- Widgets of a time travel moment at 1:1, in the ink theme: the band (with its date card first) or the widgets that are not in it. A candidate is drawn as the frame would draw it, a widget without one as its empty shell. --}}
<x-frame.page :settings="$settings" body-class="time-travel-sheet">
    @include('time-travel.style')

    <div class="cards">
        @if($dateCard ?? null)
            <div class="card" data-widget="datum">
                <x-frame.date-card :card="$dateCard" />
                <div class="verdict">
                    <div class="head"><span>Date card</span></div>
                    <p>{{ $dateCardReason }}</p>
                </div>
            </div>
            @foreach($widgets as $widget)
                @php($verdict = collect($verdicts)->first(fn ($verdict) => $verdict->widget->title === $widget->title))
                <div class="card" data-widget="{{ $verdict?->kind->value }}">
                    <x-frame.widget :widget="$widget" />
                    @if($verdict)
                        @include('time-travel.verdict', ['verdict' => $verdict, 'cut' => $cut])
                    @endif
                </div>
            @endforeach
        @else
            @foreach($verdicts as $verdict)
                <div @class(['card', 'ghost' => $verdict->candidate === null]) data-widget="{{ $verdict->kind->value }}">
                    <x-frame.widget :widget="$verdict->widget" />
                    @include('time-travel.verdict', ['verdict' => $verdict, 'cut' => $cut])
                </div>
            @endforeach
        @endif
    </div>
</x-frame.page>
