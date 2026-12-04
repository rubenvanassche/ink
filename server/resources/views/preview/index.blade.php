<x-preview.layout title="Index">
    <h1>Familieframe preview</h1>
    <p class="muted">Milestone 1: the frame in the browser and in six inks.</p>

    <h2>Frames</h2>
    <ul>
        @foreach($slugs as $slug)
            <li><a href="{{ route('preview.frames.show', $slug) }}">{{ $slug }}</a></li>
        @endforeach
    </ul>

    <h2>Other pages</h2>
    <ul>
        <li><a href="{{ route('preview.options.index') }}">Ink options</a>: every choice of the ink theme, rendered through the real pipeline.</li>
        <li><a href="{{ route('preview.catalogue.show') }}">Catalogue</a>: every date card and widget, in screen colours and in inks.</li>
        <li><a href="{{ route('preview.colourChart.show') }}">Colour chart</a>: the six inks, mixes of two inks and the named mixed colours, as a full frame.</li>
        <li><a href="{{ route('preview.faces.index') }}">Faces</a>: the sample photos dithered at the photo size of a frame.</li>
        <li><a href="{{ route('preview.icons.index') }}">Icons</a>: every icon in use, the redesign proposals and the weather set, in context and in inks.</li>
    </ul>

    <h2>How to read the ink pictures</h2>
    <ul>
        <li><b>Ink (measured)</b> paints each ink in its measured colour. It is honest, but looks dark on a monitor.</li>
        <li><b>Ink (adapted)</b> scales those colours so the white ink becomes screen white. This is closer to what your eye sees on the panel, because the eye adapts to the paper white.</li>
        <li>Dithered pictures are only correct at 1:1 pixel scale (or an exact multiple). Keep the browser zoom at 100%.</li>
    </ul>
</x-preview.layout>
