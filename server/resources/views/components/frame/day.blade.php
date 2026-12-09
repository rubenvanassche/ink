@props(['day', 'settings'])
@use('App\Frame\Data\Enums\BarPosition')
@use('App\Frame\Data\Enums\Theme')
<div @class(['c', 'p' => $day->past, 'now' => $day->today, 'we' => $day->weekend])>
    <span class="hd">
        <span class="n">{{ $day->label }}</span>
        @if($day->birthday)
            <span class="bw">
                @if($settings->theme === Theme::Ink && $settings->is('birthday', 'icon_pattern'))
                    <x-frame.icon name="cake-small" mask class="ck-pattern" />
                @else
                    <x-frame.icon name="cake-small" class="ck" />
                @endif
                <span class="bn">{{ $day->birthday }}</span>
            </span>
        @endif
        @if($day->broom)
            <span class="bd"><x-frame.icon name="broom" class="cl" /></span>
        @endif
    </span>
    @foreach($day->bars as $bar)
        @if($bar->color === null)
            <span class="br gap"></span>
            @continue
        @endif
        <span @class([
            'br',
            $bar->color->value,
            'bs' => in_array($bar->position, [BarPosition::Start, BarPosition::Single], true),
            'be' => in_array($bar->position, [BarPosition::End, BarPosition::Single], true),
        ])>@if($bar->label)<span class="bl"@if($bar->labelDays > 1) style="--days: {{ $bar->labelDays }};{{ $bar->labelReachesEnd ? ' --right-inset: 16px;' : '' }}"@endif>{{ $bar->label }}</span>@endif</span>
    @endforeach
    @foreach($day->events as $event)
        <span @class(['e', 'h' => $event->holiday, 'more' => $event->more, $event->color?->value])>{{ $event->title }}</span>
    @endforeach
</div>
