@props(['card'])
@use('App\Frame\DateCards\DateCardArt')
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
        $art = DateCardArt::for(Decoration::from($card->decoration));
        $colours = $art->textColours;
    @endphp
    <div class="w wd dc" style="--dc-screen: {{ PixelCanvas::screenColour($art->background) }}; --dc-ink: {{ Ink::fromConfigKey($art->background)->canonicalColour() }};">
        <svg class="dc-art" width="{{ $art->width }}" height="{{ $art->height }}" viewBox="0 0 {{ $art->width }} {{ $art->height }}" shape-rendering="crispEdges" aria-hidden="true"><g class="dc-screen">{!! $art->screenSvg !!}</g><g class="dc-ink">{!! $art->inkSvg !!}</g></svg>
        <div class="dc-text"><span class="dd dc-{{ $colours['weekday'] }}">{{ $card->weekday }}</span><span class="dn dc-{{ $colours['number'] }}">{{ $card->day }}</span><span class="dm dc-{{ $colours['month'] }}">{{ $card->month }}</span></div>
        @if($clip = $art->inverseClip)
            <div class="dc-text" style="clip-path: {{ $clip }}" aria-hidden="true"><span class="dd dc-black">{{ $card->weekday }}</span><span class="dn dc-black">{{ $card->day }}</span><span class="dm dc-black">{{ $card->month }}</span></div>
        @endif
    </div>
@endif
