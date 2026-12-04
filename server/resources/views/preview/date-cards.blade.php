<x-preview.layout title="Date cards">
    @php
        $details = $rendered->details();
        $image = $rendered->url('ink-adapted.png');
        $screen = $rendered->url('screen.png');
        $zoom = 3;
        $width = $details['width'] ?? $sheet->width;
        $height = $details['height'] ?? $sheet->height();
        $card = function (array $tile, int $zoom = 1) use ($image, $width, $height, $sheet) {
            $style = "width: ".($sheet->tileWidth * $zoom)."px; height: ".($sheet->cardHeight * $zoom)."px; background-image: url('{$image}'); background-position: -".($tile['x'] * $zoom)."px -".($tile['y'] * $zoom)."px;";

            return $zoom === 1
                ? "<div class=\"crop\" data-panel-pixels data-panel-src=\"{$image}\" data-panel-crop=\"{$tile['x']} {$tile['y']} {$sheet->tileWidth} {$sheet->cardHeight}\" style=\"{$style}\"></div>"
                : "<div class=\"crop\" style=\"{$style} background-size: ".($width * $zoom)."px ".($height * $zoom)."px;\"></div>";
        };
    @endphp
    <style>
        .cards { display: flex; gap: 20px 16px; flex-wrap: wrap; align-items: flex-start; }
        .cards figure { width: 200px; }
        .crop { background-repeat: no-repeat; image-rendering: pixelated; outline: 1px solid #B5AFA3; }
        details summary { cursor: pointer; font-size: 13px; color: #6B665E; }
        details[open] { width: max-content; }
    </style>

    <h1>Date cards</h1>
    <p class="muted" style="max-width: 1100px;">
        Every card of the frame, from one render through the real pipeline: Chrome, snapped to the six inks, in adapted ink colours.
        Each card shows the widest day number and month it can meet, so this is its tightest layout. Drawings are decided pixel by pixel in <code>App\Frame\DateCards</code>.
        Judge at 1x or in real size mode; open a card for a {{ $zoom }}x enlargement.
        Chrome {{ $details['chrome_ms'] ?? '?' }} ms, conversion {{ $details['conversion_ms'] ?? '?' }} ms, rendered {{ $details['rendered_at'] ?? '?' }}.
        <a href="{{ route('preview.dateCards.index', ['fresh' => 1]) }}">Render again</a>, or run <code>php artisan render-date-cards</code>.
        The <a href="{{ $screen }}">screen theme render</a> shows the same cards in flat colours.
    </p>

    <h2>All cards</h2>
    <div class="cards">
        @foreach($sheet->tiles() as $tile)
            <figure>
                {!! $card($tile) !!}
                <figcaption><b>{{ $tile['decoration']->title() }}</b> <code>{{ $tile['decoration']->value }}</code></figcaption>
                <details><summary>{{ $zoom }}x</summary>{!! $card($tile, $zoom) !!}</details>
            </figure>
        @endforeach
    </div>
</x-preview.layout>
