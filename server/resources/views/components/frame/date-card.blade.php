@props(['card'])
@use('App\Frame\Data\Enums\DateCardVariant')
@if($card->variant === DateCardVariant::Tricolour)
    <div class="w wd full">
        <svg class="dec" viewBox="0 0 3 1" preserveAspectRatio="none" aria-hidden="true"><path style="fill: var(--ink)" d="M0 0h1v1h-1z"></path><path style="fill: var(--deco-yellow)" d="M1 0h1v1h-1z"></path><path style="fill: var(--deco-red)" d="M2 0h1v1h-1z"></path></svg>
        @foreach(['a', 'b', 'c'] as $part)
            <div class="ly {{ $part }}"><span class="dd">{{ $card->weekday }}</span><span class="dn">{{ $card->day }}</span><span class="dm">{{ $card->month }}</span></div>
        @endforeach
    </div>
@else
    <div @class(['w wd', 'dx' => $card->decoration !== null, 'red' => $card->variant === DateCardVariant::Red])>
        @if($card->decoration)
            <svg class="dec" viewBox="0 0 200 46" preserveAspectRatio="xMidYMax meet" aria-hidden="true">@include("components.frame.decorations.{$card->decoration}")</svg>
        @endif
        <span class="dd">{{ $card->weekday }}</span><span class="dn">{{ $card->day }}</span><span class="dm">{{ $card->month }}</span>
    </div>
@endif
