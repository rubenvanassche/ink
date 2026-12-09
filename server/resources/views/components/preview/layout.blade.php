@props(['title'])
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · Familieframe preview</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px 32px 64px; font: 15px/1.45 system-ui, -apple-system, sans-serif; color: #1F1D1A; background: #E9E6DF; }
        a { color: #1D4ED8; }
        h1 { font-size: 26px; margin: 0 0 4px; }
        h2 { font-size: 19px; margin: 36px 0 8px; }
        h3 { font-size: 15px; margin: 0 0 6px; }
        nav.top { display: flex; gap: 18px; margin-bottom: 18px; font-weight: 600; }
        .muted { color: #6B665E; }
        .note { background: #FFF8D6; border: 1px solid #E5D27A; padding: 8px 12px; border-radius: 6px; max-width: 1200px; }
        .zoom-warning { background: #FDE2E1; border-color: #E0908C; }
        .config-error { background: #FDE2E1; border: 2px solid #C0392B; color: #7A1A12; margin-bottom: 18px; }
        .config-error ul { margin: 6px 0; padding-left: 20px; font-weight: 600; }
        .row { display: flex; gap: 24px; align-items: flex-start; flex-wrap: wrap; }
        .scroll-row { display: flex; gap: 16px; align-items: flex-start; overflow-x: auto; padding-bottom: 8px; }
        .scroll-row > figure { flex: none; }
        form.inline { display: inline-flex; gap: 8px; align-items: center; margin: 0; }
        button, select { font: inherit; padding: 4px 10px; }
        .pixels { image-rendering: pixelated; display: block; }
        figure { margin: 0; }
        figcaption { font-size: 13px; color: #6B665E; margin-top: 4px; }

        .viewer > input { position: absolute; opacity: 0; pointer-events: none; }
        .viewer > label { display: inline-block; padding: 6px 14px; margin: 0 4px 8px 0; border: 1px solid #B5AFA3; border-radius: 6px; background: #F4F2ED; cursor: pointer; font-weight: 600; }
        .viewer > input:checked + label { background: #1F1D1A; color: #FFFFFF; border-color: #1F1D1A; }
        .viewer > input:focus-visible + label { outline: 2px solid #1D4ED8; outline-offset: 2px; }
        .viewer .stage { position: relative; overflow: hidden; outline: 1px solid #B5AFA3; }
        .viewer .stage img { position: absolute; top: 0; left: 0; display: none; image-rendering: pixelated; max-width: none; object-fit: cover; }
    </style>
    {{ $head ?? '' }}
</head>
<body>
    <nav class="top">
        <a href="{{ route('preview.index') }}">Index</a>
        <a href="{{ route('preview.timeTravel.show') }}">Time travel</a>
        <a href="{{ route('preview.year.show') }}">Year</a>
        <a href="{{ route('preview.bands.index') }}">Bands</a>
        <a href="{{ route('preview.options.index') }}">Ink options</a>
        <a href="{{ route('preview.catalogue.show') }}">Catalogue</a>
        <a href="{{ route('preview.colourChart.show') }}">Colour chart</a>
        <a href="{{ route('preview.photos.index') }}">Photos</a>
        <a href="{{ route('preview.faces.index') }}">Faces</a>
        <a href="{{ route('preview.icons.index') }}">Icons</a>
        <a href="{{ route('preview.dateCards.index') }}">Date cards</a>
        <a href="{{ route('preview.deviceRequests.index') }}">Device log</a>
    </nav>

    <x-preview.config-file-banner />

    <x-preview.real-size />

    <p class="note zoom-warning" hidden>Your browser zoom is not 100%. Dithered pictures are only correct at 100% zoom, because scaling mixes the dots and makes them look darker.</p>

    {{ $slot }}

    <script>
        if (! Number.isInteger(window.devicePixelRatio)) {
            document.querySelector('.zoom-warning').hidden = false;
        }
    </script>
</body>
</html>
