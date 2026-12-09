@props(['widget'])
@use('App\Frame\Data\Enums\WidgetLayout')
@use('App\Frame\Widgets\SunArc')
<div class="w" @if($widget->accent) data-accent="{{ $widget->accent->value }}" style="--accent: {{ $widget->accent->inkFill() }}" @endif>
    <div class="wh"><x-frame.icon :name="$widget->icon" class="ic" /><span class="wt">{{ $widget->title }}</span></div>
    @switch($widget->layout)
        @case(WidgetLayout::Value)
            <span class="wv" data-fit>{{ $widget->value }}</span>
            @break
        @case(WidgetLayout::Text)
            <span class="wv2" data-fit>{{ $widget->value }}</span>
            @break
        @case(WidgetLayout::Lines)
            <span class="wv2 lines">{!! collect($widget->lines)->map(fn (string $line) => e($line))->implode('<br>') !!}</span>
            @break
        @case(WidgetLayout::Sun)
            @php($arc = new SunArc)
            @php($paths = $arc->paths($widget->sun->progress()))
            <svg class="wsun" width="{{ $arc->width }}" height="{{ $arc->height }}" viewBox="0 0 {{ $arc->width }} {{ $arc->height }}" shape-rendering="crispEdges" aria-hidden="true">
                <path d="{{ $paths['line'] }}"></path>
                @if($paths['sun'])
                    <path d="{{ $paths['ring'] }}"></path>
                    <path class="sun" d="{{ $paths['sun'] }}"></path>
                @endif
            </svg>
            <span class="wu">{{ $widget->sun->rise }} – {{ $widget->sun->set }}</span>
            @break
        @case(WidgetLayout::Rain)
            <span class="wv2" data-fit>{{ $widget->value }}</span>
            <div @class(['bars', 'twelve' => count($widget->rain->bars) === 12])>
                @foreach($widget->rain->bars as $bar)
                    <i @class(['hi' => $bar->high]) style="height: {{ $bar->height }}px"></i>
                @endforeach
            </div>
            <span class="wu scale"><span>{{ $widget->rain->from }}</span><span>{{ $widget->rain->to }}</span></span>
            @break
    @endswitch
    @if($widget->sub)
        <span class="wu">{{ $widget->sub }}</span>
    @endif
</div>
