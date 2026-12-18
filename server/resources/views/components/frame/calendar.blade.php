@props(['days'])
<div class="calendar">
    <div class="wk"><span>ma</span><span>di</span><span>wo</span><span>do</span><span>vr</span><span>za</span><span>zo</span></div>
    <div class="cal">
        @foreach($days as $day)
            <x-frame.day :day="$day" />
        @endforeach
    </div>
</div>
