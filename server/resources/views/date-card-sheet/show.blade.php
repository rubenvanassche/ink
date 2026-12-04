<x-frame.page :settings="$settings" body-class="date-card-sheet-page">
    <style>
        body.date-card-sheet-page { overflow: visible; }
        .date-card-sheet { position: relative; background: #FFFFFF; color: var(--ink); font-family: 'Nunito Sans', sans-serif; font-weight: 600; }
        .date-card-sheet .heading { position: absolute; left: 24px; font-family: 'Fraunces', serif; font-size: 28px; line-height: 1; }
        .date-card-sheet .tile { position: absolute; width: 200px; }
        .date-card-sheet .tile > .w { width: 200px; height: 192px; box-sizing: border-box; }
        .date-card-sheet .name { font-size: 15px; font-weight: 800; margin-top: 6px; text-align: center; white-space: nowrap; }
    </style>
    <div class="date-card-sheet" style="width: {{ $sheet->width }}px; height: {{ $sheet->height() }}px;">
        <div class="heading" style="top: 20px;">Datumkaarten</div>
        <div class="heading" style="top: {{ $sheet->choicesTop() - 12 }}px;">Open keuzes</div>
        @foreach(array_keys($sheet->choices()) as $row => $label)
            <div class="name" style="position: absolute; left: 24px; top: {{ $sheet->choiceRowY($row) - 26 }}px; margin: 0;">{{ $label }}</div>
        @endforeach
        @foreach($sheet->tiles() as $tile)
            <div class="tile" style="left: {{ $tile['x'] }}px; top: {{ $tile['y'] }}px;">
                <x-frame.date-card :card="$sheet->sample($tile['decoration'])" />
                <div class="name">{{ $tile['decoration']->title() }}</div>
            </div>
        @endforeach
    </div>
</x-frame.page>
