@use('App\Frame\Data\Enums\Layer')
<x-frame.page :settings="$settings">
    <div class="frame">
        <div class="photo">
            @if($settings->layer === Layer::Full)
                <img src="{{ $photoUrl }}" alt="{{ $frame->photoAlt }}" style="{{ $photoStyle ?? '' }}">
            @endif
        </div>
        <div class="sheet">
            <div class="band">
                <x-frame.date-card :card="$frame->dateCard" />
                @foreach($frame->widgets as $widget)
                    <x-frame.widget :widget="$widget" />
                @endforeach
            </div>
            <x-frame.calendar :days="$frame->days" :settings="$settings" />
            <x-frame.footer :frame="$frame" />
        </div>
    </div>
</x-frame.page>
