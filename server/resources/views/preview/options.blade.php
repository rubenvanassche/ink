<x-preview.layout title="Ink options">
    <h1>Ink options</h1>
    <p class="muted">
        Each crop comes from a full render through the real pipeline (Chrome, snapped to inks, photo dithered),
        with one option changed and every other option at its default. Crops are shown at 2x with sharp pixels, in the adapted colours.
        The current default is marked.
    </p>

    @foreach($options as $key => $option)
        <h2>{{ $option['label'] }} <span class="muted" style="font-weight: 400; font-size: 14px;">{{ $key }}, shown in {{ $option['scenario'] }}</span></h2>
        @php($zoom = $option['zoom'])
        @if($option['choices']->first()['frames'])
            <p class="muted">
                Whole frames per choice: each small picture is a third of the size, averaged in linear light (roughly what you see from a distance).
                Click one to open the frame at 1:1. Below them are 1:1 crops of {{ $option['scenario'] }} and the other preview scenarios.
            </p>
        @endif
        <div class="row">
            @foreach($option['choices'] as $choice => $item)
                <figure @if($item['frames']) style="flex-basis: 100%;" @endif>
                    @if($item['frames'])
                        <div style="display: flex; gap: 12px; align-items: flex-start; margin-bottom: 8px;">
                            @foreach($item['frames'] as $slug => $frame)
                                <a href="{{ $frame->url('ink-adapted.png') }}" title="{{ $slug }} at 1:1">
                                    <img src="{{ $frame->url('ink-adapted-reduced.png') }}" width="400" height="533" alt="{{ $slug }}" style="display: block; outline: {{ $item['isDefault'] ? '4px solid #1D4ED8' : '1px solid #B5AFA3' }};">
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-start;">
                        @foreach([['rendered' => $item['rendered'], 'crops' => $option['crops']], ...$item['sections']] as $source)
                            @php([$pageWidth, $pageHeight] = $source['rendered']->size('ink-adapted.png', [1200, 1600]))
                            @foreach($source['crops'] as [$x, $y, $width, $height])
                                <div
                                    class="pixels"
                                    @if($zoom === 1) data-panel-pixels data-panel-src="{{ $source['rendered']->url('ink-adapted.png') }}" data-panel-crop="{{ $x }} {{ $y }} {{ $width }} {{ $height }}" @endif
                                    style="width: {{ $width * $zoom }}px; height: {{ $height * $zoom }}px; background: url('{{ $source['rendered']->url('ink-adapted.png') }}') no-repeat; background-size: {{ $pageWidth * $zoom }}px {{ $pageHeight * $zoom }}px; background-position: -{{ $x * $zoom }}px -{{ $y * $zoom }}px; outline: {{ $item['isDefault'] ? '4px solid #1D4ED8' : '1px solid #B5AFA3' }};"
                                ></div>
                            @endforeach
                        @endforeach
                    </div>
                    <figcaption>
                        <b>{{ $item['label'] }}</b> <span>({{ $choice }})</span>
                        @if($item['isDefault'])
                            <b style="color: #1D4ED8;">· current default</b>
                        @endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
    @endforeach
</x-preview.layout>
