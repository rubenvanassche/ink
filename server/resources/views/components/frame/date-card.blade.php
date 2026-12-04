@props(['card'])
@use('App\Frame\DateCards\Decoration')
@use('App\Frame\DateCards\PixelCanvas')
@use('App\Frame\Inks\Ink')
@if($card->decoration === null)
    <div class="w wd"><span class="dd">{{ $card->weekday }}</span><span class="dn">{{ $card->day }}</span><span class="dm">{{ $card->month }}</span></div>
@else
    @php
        /*
         * The drawing comes as whole pixels: six inks for the ink theme, flat colours for the
         * screen theme. Where text crosses a light area, a black copy of the text is clipped to it.
         */
        $drawing = Decoration::from($card->decoration)->drawing();
        $canvas = $drawing->canvas();
        $colours = $drawing->textColours();
        $background = $drawing->background();
    @endphp
    <div class="w wd dc" style="--dc-screen: {{ PixelCanvas::screenColour($background) }}; --dc-ink: {{ Ink::fromConfigKey($background)->canonicalColour() }};">
        <svg class="dc-art" width="{{ $canvas->width }}" height="{{ $canvas->height }}" viewBox="0 0 {{ $canvas->width }} {{ $canvas->height }}" shape-rendering="crispEdges" aria-hidden="true"><g class="dc-screen">{!! $canvas->screenSvg() !!}</g><g class="dc-ink">{!! $canvas->inkSvg() !!}</g></svg>
        <div class="dc-text"><span class="dd dc-{{ $colours['weekday'] }}">{{ $card->weekday }}</span><span class="dn dc-{{ $colours['number'] }}">{{ $card->day }}</span><span class="dm dc-{{ $colours['month'] }}">{{ $card->month }}</span></div>
        @if($clip = $drawing->inverseClip())
            <div class="dc-text" style="clip-path: {{ $clip }}" aria-hidden="true"><span class="dd dc-black">{{ $card->weekday }}</span><span class="dn dc-black">{{ $card->day }}</span><span class="dm dc-black">{{ $card->month }}</span></div>
        @endif
    </div>
@endif
