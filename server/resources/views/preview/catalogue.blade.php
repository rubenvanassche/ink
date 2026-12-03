<x-preview.layout title="Catalogue">
    <h1>Catalogue</h1>
    @php($details = $rendered->details())
    <p class="muted">
        Every date card and widget. The ink version is snapped to the six inks with the default ink theme.
        Chrome {{ $details['chrome_ms'] ?? '?' }} ms, conversion {{ $details['conversion_ms'] ?? '?' }} ms, rendered {{ $details['rendered_at'] ?? '?' }}.
    </p>
    <form class="inline" method="post" action="{{ route('preview.renders.store') }}" style="margin-bottom: 16px;">
        @csrf
        <input type="hidden" name="scenario" value="catalogue">
        <button type="submit">Render again</button>
    </form>

    <x-preview.viewer
        id="catalogue"
        :width="1840"
        :height="3130"
        selected="Ink (adapted)"
        :images="[
            'Design' => $designUrl,
            'Screen' => $rendered->url('screen.png'),
            'Ink (measured)' => $rendered->url('ink.png'),
            'Ink (adapted)' => $rendered->url('ink-adapted.png'),
        ]"
    />
</x-preview.layout>
