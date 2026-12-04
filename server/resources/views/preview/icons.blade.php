<x-preview.layout title="Icons">
    @php
        $details = $rendered->details();
        $image = $rendered->url('ink-adapted.png');
        $zoom = 4;
    @endphp
    <style>
        .icon-group { margin-bottom: 40px; }
        .icon-group > .row { gap: 28px 32px; }
        .icon-tile { background: #F4F2ED; border: 1px solid #CFC9BD; border-radius: 8px; padding: 12px; }
        .icon-tile.recommended { border: 3px solid #15803D; padding: 10px; }
        .icon-tile h3 { display: flex; gap: 8px; align-items: center; font-family: ui-monospace, monospace; }
        .icon-tile .badge { font-family: system-ui, sans-serif; font-size: 12px; font-weight: 700; padding: 1px 8px; border-radius: 10px; background: #D6D2C8; }
        .icon-tile.recommended .badge { background: #15803D; color: #FFFFFF; }
        .icon-tile .note { margin: 0 0 4px; font-size: 13px; color: #6B665E; }
        .icon-tile .verdict { margin: 0 0 8px; font-size: 14px; max-width: 600px; }
        .icon-tile .crops { display: flex; gap: 16px; align-items: flex-start; }
        .crop { background-repeat: no-repeat; image-rendering: pixelated; outline: 1px solid #B5AFA3; }
    </style>

    <h1>Icons</h1>
    <p class="muted">
        Every icon in use, each in its real context (a widget or a weekday and a weekend calendar cell).
        Icons are drawn on the pixel grid of their rendered size (34 px for widgets, 17 px for the cake, 21 px for the broom), so straight strokes stay solid after snapping.
        All pictures come from one render through the real pipeline: Chrome, snapped to the six inks, shown in adapted ink colours.
        Each tile is shown at 1x, the icon part again at {{ $zoom }}x (nearest neighbour). Judge at 1x: that is the real size.
        Chrome {{ $details['chrome_ms'] ?? '?' }} ms, conversion {{ $details['conversion_ms'] ?? '?' }} ms, rendered {{ $details['rendered_at'] ?? '?' }}.
        <a href="{{ route('preview.icons.index', ['fresh' => 1]) }}">Render again</a>.
    </p>
    <p>
        @foreach($groups as $group)
            <a href="#{{ $group->key }}">{{ $group->title }}</a>@if(! $loop->last) · @endif
        @endforeach
    </p>

    @foreach($groups as $group)
        <section class="icon-group" id="{{ $group->key }}">
            <h2>{{ $group->title }}</h2>
            <p class="muted" style="max-width: 1100px;">{{ $group->description }}</p>
            <div class="row">
                @foreach($group->tiles as $tile)
                    <figure @class(['icon-tile', 'recommended' => $tile->recommended])>
                        <h3>
                            {{ $tile->name }}
                            @if($tile->current)
                                <span class="badge">current</span>
                            @endif
                            @if($tile->recommended)
                                <span class="badge">recommended</span>
                            @endif
                        </h3>
                        <p class="note">{{ $tile->note }}</p>
                        @if($tile->verdict)
                            <p class="verdict">{{ $tile->verdict }}</p>
                        @endif
                        <div class="crops">
                            <div class="crop" data-panel-pixels data-panel-src="{{ $image }}" data-panel-crop="{{ $tile->x }} {{ $tile->y }} {{ $tile->width() }} {{ $tile->height() }}" style="width: {{ $tile->width() }}px; height: {{ $tile->height() }}px; background-image: url('{{ $image }}'); background-position: -{{ $tile->x }}px -{{ $tile->y }}px;"></div>
                            @if($focus = $tile->focus())
                                <div class="crop" style="width: {{ $focus[2] * $zoom }}px; height: {{ $focus[3] * $zoom }}px; background-image: url('{{ $image }}'); background-size: {{ $width * $zoom }}px {{ $height * $zoom }}px; background-position: -{{ $focus[0] * $zoom }}px -{{ $focus[1] * $zoom }}px;"></div>
                            @endif
                        </div>
                    </figure>
                @endforeach
            </div>
        </section>
    @endforeach
</x-preview.layout>
