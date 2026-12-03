<x-preview.layout title="Ink options">
    <h1>Ink options</h1>
    <p class="muted">
        Each crop comes from a full render through the real pipeline (Chrome, snapped to inks, photo dithered),
        with one option changed and every other option at its default. Crops are shown at 2x with sharp pixels, in the adapted colours.
        The current default is marked.
    </p>

    @foreach($options as $key => $option)
        @php([$pageWidth, $pageHeight] = $option['pageSize'])
        <h2>{{ $option['label'] }} <span class="muted" style="font-weight: 400; font-size: 14px;">{{ $key }}, shown in {{ $option['scenario'] }}</span></h2>
        <div class="row">
            @foreach($option['choices'] as $choice => $item)
                <figure>
                    <div style="display: flex; gap: 8px; align-items: flex-start;">
                        @foreach($option['crops'] as [$x, $y, $width, $height])
                            <div
                                class="pixels"
                                style="width: {{ $width * 2 }}px; height: {{ $height * 2 }}px; background: url('{{ $item['rendered']->url('ink-adapted.png') }}') no-repeat; background-size: {{ $pageWidth * 2 }}px {{ $pageHeight * 2 }}px; background-position: -{{ $x * 2 }}px -{{ $y * 2 }}px; outline: {{ $item['isDefault'] ? '4px solid #1D4ED8' : '1px solid #B5AFA3' }};"
                            ></div>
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
