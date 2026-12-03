<x-frame.page :settings="$settings" body-class="catalogue-page">
    <div class="catalogue">
        <div class="catalogue-title">Alle datumkaarten en widgets</div>
        @foreach($catalogue->sections as $section)
            <div @class(['lab', 'first' => $loop->first])>{{ $section->title }}</div>
            <div class="dg">
                @foreach($section->cards as $item)
                    <div class="cell">
                        <x-frame.date-card :card="$item->card" />
                        <div class="cap"><b>{{ $item->title }}</b>{{ $item->caption }}</div>
                    </div>
                @endforeach
            </div>
        @endforeach
        <div class="lab">Widgets</div>
        <div class="wg">
            @foreach($catalogue->widgets as $item)
                <div class="cell">
                    <x-frame.widget :widget="$item->widget" />
                    <div class="cap"><b>{{ $item->title }}</b>{{ $item->caption }}</div>
                </div>
            @endforeach
        </div>
    </div>
</x-frame.page>
