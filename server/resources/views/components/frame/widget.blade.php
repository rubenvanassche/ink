@props(['widget'])
@use('App\Frame\Data\Enums\WidgetLayout')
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
            <svg class="wsvg" viewBox="0 0 180 56" aria-hidden="true"><path d="M4 52h172"></path><path stroke-dasharray="3 6" d="M14 52a76 48 0 0 1 152 0"></path><circle class="sun" cx="{{ $widget->sun->x }}" cy="{{ $widget->sun->y }}" r="8"></circle></svg>
            @break
        @case(WidgetLayout::Rain)
            <span class="wv2" data-fit>{{ $widget->value }}</span>
            <div class="bars">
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
