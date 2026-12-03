@props(['days', 'settings'])
<div class="calendar">
    <div class="wk"><span>ma</span><span>di</span><span>wo</span><span>do</span><span>vr</span><span class="wke">za</span><span class="wke">zo</span></div>
    <div class="cal">
        @foreach($days as $day)
            <x-frame.day :day="$day" :settings="$settings" />
        @endforeach
    </div>
</div>
