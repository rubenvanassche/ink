<x-frame.page :settings="$settings" body-class="date-card-year-page">
    @php
        $shortWeekdays = ['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo'];
        $months = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
        $label = fn ($day) => $shortWeekdays[$day->dayOfWeekIso - 1].' '.$day->day.' '.substr($months[$day->month - 1], 0, 3);
        $link = fn ($day) => route('preview.year.show', [...$links, 'day' => $day->format('Y-m-d')]);
    @endphp
    <style>
        html, body.date-card-year-page { background: #E9E6DF; }
        body.date-card-year-page { overflow: visible; color: #1F1D1A; font-family: 'Nunito Sans', sans-serif; font-weight: 600; padding: 12px 0 24px; }
        .year { display: grid; grid-template-columns: repeat(3, max-content); gap: 28px 36px; }
        .year.full { grid-template-columns: max-content; }
        .month h2 { font-family: 'Fraunces', serif; font-size: 26px; margin: 0 0 6px; }
        .weeks { display: grid; grid-template-columns: repeat(7, 104px); gap: 4px; }
        .full .weeks { grid-template-columns: repeat(7, 204px); }
        .head { font-size: 11px; font-weight: 800; letter-spacing: 2px; text-transform: uppercase; color: #6B665E; }
        .day { display: block; color: inherit; text-decoration: none; }
        .card { width: 100px; height: 96px; overflow: hidden; }
        .card > .w { width: 200px; height: 192px; box-sizing: border-box; zoom: 0.5; }
        .full .card { width: 200px; height: 192px; }
        .full .card > .w { zoom: 1; }
        .day.plain .card { opacity: 0.28; }
        .cap { font-size: 10px; line-height: 1.2; margin-top: 2px; min-height: 24px; }
        .full .cap { font-size: 13px; }
        .cap b { display: block; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .plain .cap { color: #8E877A; }
        .list { display: flex; flex-wrap: wrap; gap: 18px 14px; }
        .list .day { width: 200px; }
        .list .card { width: 200px; height: 192px; }
        .list .card > .w { zoom: 1; }
        .list .cap { font-size: 13px; min-height: 0; }
        .list .beat { color: #9B1C1C; }
        .timing { font-size: 12px; color: #6B665E; margin-top: 18px; }
    </style>

    @if($day !== [])
        <div class="list">
            @foreach($day as $weather => $choice)
                <a class="day" href="{{ $link($choice->day) }}" target="_top">
                    <div class="card"><x-frame.date-card :card="$choice->card()" /></div>
                    <div class="cap"><b>{{ $weather }}</b>{{ $choice->winner()?->decoration->title() ?? 'Gewone dag' }} · {{ $choice->ruleName() }} · {{ $choice->priority() }}</div>
                </a>
            @endforeach
        </div>
    @elseif($onlySpecial)
        <div class="list">
            @foreach($choices->filter(fn ($choice) => $choice->winner() !== null) as $choice)
                <a class="day" href="{{ $link($choice->day) }}" target="_top">
                    <div class="card"><x-frame.date-card :card="$choice->card()" /></div>
                    <div class="cap">
                        <b>{{ $label($choice->day) }} · {{ $choice->winner()->decoration->title() }}</b>
                        {{ $choice->ruleName() }} · priority {{ $choice->priority() }}
                        @foreach(array_slice($choice->candidates, 1) as $beaten)
                            <div class="beat">beats {{ $beaten->name() }} ({{ $beaten->priority }})</div>
                        @endforeach
                    </div>
                </a>
            @endforeach
        </div>
    @else
        <div @class(['year', 'full' => $fullScale])>
            @foreach($choices->groupBy(fn ($choice) => $choice->day->month) as $month => $days)
                <section class="month">
                    <h2>{{ $months[$month - 1] }} {{ $days->first()->day->year }}</h2>
                    <div class="weeks">
                        @foreach($shortWeekdays as $weekday)
                            <div class="head">{{ $weekday }}</div>
                        @endforeach
                        @foreach($days as $choice)
                            <a @class(['day', 'plain' => $choice->winner() === null]) href="{{ $link($choice->day) }}" target="_top" @if($loop->first) style="grid-column-start: {{ $choice->day->dayOfWeekIso }}" @endif>
                                <div class="card"><x-frame.date-card :card="$choice->card()" /></div>
                                <div class="cap">
                                    @if($choice->winner() === null)
                                        {{ $label($choice->day) }}
                                    @else
                                        <b>{{ $choice->winner()->decoration->title() }}</b>{{ $label($choice->day) }} · {{ $choice->priority() }}
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    <p class="timing">{{ $special }} special days. Rules {{ $rulesMs }} ms, page <span data-page-ms>{{ defined('LARAVEL_START') ? (int) round((microtime(true) - LARAVEL_START) * 1000) : '?' }}</span> ms on the server.</p>
</x-frame.page>
