<x-preview.layout title="Bands">
    <style>
        iframe.sheet { display: block; width: 100%; border: 0; min-height: 400px; }
        table.scores { border-collapse: collapse; background: #F4F2ED; font-size: 13px; }
        table.scores th, table.scores td { padding: 3px 10px; border-bottom: 1px solid #D6D1C6; text-align: left; }
    </style>

    <h1>Bands</h1>
    <p class="muted" style="max-width: 1100px;">
        How the band chooses its four widgets, for invented weather. Every provider gives a score from 0 to 100: urgent is 80 to 100, relevant 40 to 79, filler below 40.
        Weer always takes the first column and Batterij the last one; the highest totals fill the rest, where a widget of the previous frame gets 5 extra points.
        The columns keep a fixed order. Bold rows are shown. The thresholds come from <code>widgets</code> in config.yaml, the scores from the providers in <code>App\Frame\Widgets\Providers</code>.
        The cards and widgets are the frame's own, in the ink theme, drawn by this browser.
    </p>

    <iframe class="sheet" src="{{ route('bands', ['theme' => 'ink']) }}" onload="this.style.height = this.contentDocument.documentElement.scrollHeight + 'px'"></iframe>
</x-preview.layout>
