<x-preview.layout :title="$frame->slug">
    <h1>{{ $frame->slug }}</h1>
    @php($details = $rendered->details())
    <p class="muted">
        Photo {{ $photo }}, photo height {{ $details['photo_height'] ?? '?' }} px,
        frame file {{ number_format($details['frame_bytes'] ?? 0) }} bytes,
        Chrome {{ $details['chrome_ms'] ?? '?' }} ms, conversion {{ $details['conversion_ms'] ?? '?' }} ms,
        rendered {{ $details['rendered_at'] ?? '?' }}.
    </p>

    <div class="row" style="margin-bottom: 16px;">
        <form class="inline" method="get" action="{{ route('preview.frames.show', $frame->slug) }}">
            <label for="photo">Photo</label>
            <select name="photo" id="photo">
                @foreach($photos as $option)
                    <option value="{{ $option }}" @selected($option === $photo)>{{ $option }}{{ $option === $frame->photo ? ' (scenario photo)' : '' }}</option>
                @endforeach
            </select>
            <button type="submit">Show</button>
        </form>
        <form class="inline" method="post" action="{{ route('preview.renders.store') }}">
            @csrf
            <input type="hidden" name="scenario" value="{{ $frame->slug }}">
            <input type="hidden" name="photo" value="{{ $photo }}">
            <button type="submit">Render again</button>
        </form>
        <a href="{{ $rendered->url('frame.bin') }}">Frame file (960,000 bytes)</a>
    </div>

    <h2>1:1 viewer</h2>
    <p class="muted">Click a tab (or use the arrow keys) to flip between the pictures in place.@if($photo !== $frame->photo) The design image has the scenario photo, not the chosen one.@endif</p>
    <x-preview.viewer
        id="frame"
        :width="1200"
        :height="1600"
        selected="Ink (adapted)"
        :images="[
            'Design' => $designUrl,
            'Screen' => $rendered->url('screen.png'),
            'Ink (measured)' => $rendered->url('ink.png'),
            'Ink (adapted)' => $rendered->url('ink-adapted.png'),
        ]"
    />

    <h2>Reduced overview</h2>
    <p class="note">These pictures are shown at a quarter of their size. The browser mixes the dots when it scales, so the ink pictures look darker and greener here than they are. Judge colours in the 1:1 viewer above.</p>
    <div class="row">
        @foreach(['Design' => $designUrl, 'Screen' => $rendered->url('screen.png'), 'Ink (measured)' => $rendered->url('ink.png'), 'Ink (adapted)' => $rendered->url('ink-adapted.png')] as $label => $url)
            @if($url)
                <figure>
                    <img src="{{ $url }}" width="300" height="400" alt="{{ $label }}" style="display: block;">
                    <figcaption>{{ $label }}, reduced</figcaption>
                </figure>
            @endif
        @endforeach
    </div>
</x-preview.layout>
