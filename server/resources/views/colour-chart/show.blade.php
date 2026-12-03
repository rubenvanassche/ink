<x-frame.page :settings="$settings">
    <style>
        .chart { width: 1200px; height: 1600px; box-sizing: border-box; overflow: hidden; background: #FFFFFF; color: #000000; font-family: 'Nunito Sans', sans-serif; font-weight: 700; padding: 34px 40px; display: flex; flex-direction: column; gap: 12px; }
        .chart h1 { font-family: 'Fraunces', serif; font-weight: 600; font-size: 40px; line-height: 1; margin: 0; }
        .chart h2 { font-size: 17px; font-weight: 800; letter-spacing: 3px; text-transform: uppercase; margin: 10px 0 0; }
        .chart .row { display: grid; gap: 10px; }
        .chart .inks { grid-template-columns: repeat(6, 1fr); }
        .chart .pairs { grid-template-columns: repeat(3, 1fr); gap: 14px 32px; }
        .chart .named { grid-template-columns: repeat(5, 1fr); gap: 14px 10px; }
        .chart .pair-title { font-size: 16px; margin-bottom: 4px; }
        .chart .levels { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
        .chart .swatch { height: 96px; box-shadow: inset 0 0 0 1px #000000; }
        .chart .inks .swatch, .chart .named .swatch { height: 110px; }
        .chart .label { font-size: 15px; line-height: 1.2; margin-top: 4px; }
        .chart .label span { display: block; font-weight: 600; font-size: 14px; }
    </style>
    <div class="chart">
        <h1>Kleurenkaart</h1>

        <h2>Zes inkten</h2>
        <div class="row inks">
            @foreach($inks as $ink)
                <div><div class="swatch" style="background: {{ $ink['colour'] }}"></div><div class="label">{{ $ink['label'] }}</div></div>
            @endforeach
        </div>

        <h2>Twee inkten gemengd</h2>
        <div class="row pairs">
            @foreach($pairs as $pair)
                <div>
                    <div class="pair-title">{{ $pair['title'] }}</div>
                    <div class="levels">
                        @foreach($pair['mixes'] as $mix)
                            <div><div class="swatch" style="background: {{ $mix->cssBackground() }}"></div><div class="label">{{ $mix->level }}/16 {{ $pair['over'] }}</div></div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <h2>Mengkleuren</h2>
        <div class="row named">
            @foreach($named as $item)
                <div><div class="swatch" style="background: {{ $item['mix']->cssBackground() }}"></div><div class="label">{{ $item['label'] }}<span>{{ $item['description'] }}</span></div></div>
            @endforeach
        </div>
    </div>
</x-frame.page>
