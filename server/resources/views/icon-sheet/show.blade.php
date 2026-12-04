<x-frame.page :settings="$settings" body-class="icon-sheet-page">
    <style>
        body.icon-sheet-page { overflow: visible; }
        .icon-sheet { position: relative; width: {{ $width }}px; height: {{ $height }}px; background: #FFFFFF; color: var(--ink); font-family: 'Nunito Sans', sans-serif; font-weight: 600; }
        .icon-sheet .tile { position: absolute; display: flex; gap: 16px; }
        .icon-sheet .tile > .w { width: 210px; height: 196px; flex: none; }
        .icon-sheet .tile.days { gap: 0; }
        .icon-sheet .tile.days > .c { width: 159px; height: 119px; flex: none; }
    </style>
    <div class="icon-sheet">
        @foreach($groups as $group)
            @foreach($group->tiles as $tile)
                <div @class(['tile', 'days' => $tile->days !== []]) style="left: {{ $tile->x }}px; top: {{ $tile->y }}px;">
                    @foreach($tile->widgets as $widget)
                        <x-frame.widget :widget="$widget" />
                    @endforeach
                    @foreach($tile->days as $day)
                        <x-frame.day :day="$day" :settings="$settings" />
                    @endforeach
                </div>
            @endforeach
        @endforeach
    </div>
</x-frame.page>
