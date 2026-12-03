<x-preview.layout title="Colour chart">
    <h1>Colour chart</h1>
    @php($details = $rendered->details())
    <p class="muted">
        The six inks, every pair of two inks at 4/16, 8/16 and 12/16, and the named mixed colours of the ink theme
        (<code>config/inks.php</code>, recompute with <code>php artisan ink-mixes</code>). It is a full frame, so it can be shown on the panel and photographed.
        Chrome {{ $details['chrome_ms'] ?? '?' }} ms, conversion {{ $details['conversion_ms'] ?? '?' }} ms, rendered {{ $details['rendered_at'] ?? '?' }}.
    </p>
    <div class="row" style="margin-bottom: 16px;">
        <form class="inline" method="post" action="{{ route('preview.renders.store') }}">
            @csrf
            <input type="hidden" name="scenario" value="colour-chart">
            <button type="submit">Render again</button>
        </form>
        <a href="{{ $rendered->url('frame.bin') }}">Frame file (960,000 bytes)</a>
    </div>

    <x-preview.viewer
        id="colour-chart"
        :width="1200"
        :height="1600"
        selected="Ink (adapted)"
        :images="[
            'Ink (measured)' => $rendered->url('ink.png'),
            'Ink (adapted)' => $rendered->url('ink-adapted.png'),
        ]"
    />
</x-preview.layout>
