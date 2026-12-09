@use('App\Frame\Actions\ChooseBandAction')
<x-frame.page :settings="$settings" body-class="bands-page">
    <style>
        html, body.bands-page { background: #E9E6DF; }
        body.bands-page { overflow: visible; color: #1F1D1A; font-family: system-ui, -apple-system, sans-serif; font-size: 14px; padding: 12px 0 24px; width: max-content; }
        .situation { display: flex; gap: 24px; align-items: flex-start; margin-bottom: 36px; }
        .situation h2 { font-size: 18px; margin: 0 0 4px; }
        .situation p { margin: 0 0 10px; max-width: 1200px; color: #6B665E; }
        .strip { width: 1200px; background: var(--paper); padding: 16px 0; color: var(--ink); font-family: 'Nunito Sans', sans-serif; }
        .strip .band { margin-top: 0; }
        .strip.examples { display: flex; flex-wrap: wrap; gap: 16px; padding: 16px 44px; box-sizing: border-box; }
        .strip.examples figure { margin: 0; width: 212px; }
        .strip.examples figure > .w { height: 196px; }
        .strip.examples figcaption { font-family: system-ui, sans-serif; font-size: 12px; color: #6B665E; margin-top: 4px; }
        table.scores { border-collapse: collapse; background: #F4F2ED; font-size: 13px; margin-top: 52px; }
        table.scores th, table.scores td { padding: 3px 10px; border-bottom: 1px solid #D6D1C6; text-align: left; white-space: nowrap; }
        table.scores td.number { text-align: right; }
        table.scores tr.shown td { font-weight: 700; }
        table.scores tr:not(.shown) td { color: #8E877A; }
    </style>

    @foreach($bands as $band)
        <section class="situation" data-situation="{{ $band['situation']->slug }}">
            <div>
                <h2>{{ $band['situation']->title }}</h2>
                <p>{{ $band['situation']->moment->format('l j F Y, H:i') }}. {{ $band['situation']->description }}</p>
                <div class="strip">
                    <div class="band">
                        <x-frame.date-card :card="$band['dateCard']" />
                        @foreach(ChooseBandAction::columns($band['candidates']) as $candidate)
                            <x-frame.widget :widget="$candidate->widget" />
                        @endforeach
                    </div>
                </div>
            </div>
            <x-preview.candidates :candidates="$band['candidates']" />
        </section>
    @endforeach

    <section class="situation">
        <div>
            <h2>Regen: bars of 10 or 15 minutes</h2>
            <p>The heavy rain situation with the two lengths of <code>widgets.rain.bar_minutes</code> in config.yaml: 12 bars of 10 minutes, the step of the KMI radar (the default), or 8 bars of 15 minutes, as designed. The active value is {{ $barMinutes }}.</p>
            <div class="strip">
                <div class="band">
                    @foreach($rainOptions as $minutes => $option)
                        @foreach(ChooseBandAction::columns($option['candidates']) as $candidate)
                            @if($candidate->kind === \App\Frame\Widgets\WidgetKind::Rain)
                                <x-frame.widget :widget="$candidate->widget" />
                            @endif
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="situation" data-examples="rain">
        <div>
            <h2>Regen: light rain, a shower, a downpour and the widest times</h2>
            <p>The rain widget from the provider, with bars of {{ $barMinutes }} minutes. The time of the rain never breaks; the fit rule shrinks it when it is too wide.</p>
            <div class="strip examples">
                @foreach($rainExamples as $label => $widget)
                    <figure><x-frame.widget :widget="$widget" /><figcaption>{{ $label }}</figcaption></figure>
                @endforeach
            </div>
        </div>
    </section>

    <section class="situation" data-examples="pollen">
        <div>
            <h2>Pollen: the four levels in the colours of the KMI</h2>
            <p>Laag yellow, matig orange, hoog red, zeer hoog violet: one colour warmer than Zonkracht and Lucht for the same word, as the KMI shows it.</p>
            <div class="strip examples">
                @foreach($pollenExamples as $label => $widget)
                    <figure><x-frame.widget :widget="$widget" /><figcaption>{{ $label }}</figcaption></figure>
                @endforeach
            </div>
        </div>
    </section>
    <section class="situation" data-examples="groceries">
        <div>
            <h2>Boodschappen: short and long lists</h2>
            <p>From {{ config('frame.groceries.minimum') }} to {{ config('frame.groceries.maximum') }} open items (<code>groceries.minimum</code> and <code>groceries.maximum</code> in config.yaml). Up to three items show by name, each on exactly one line; more show as a count. A name never wraps and free lines stay empty. A name too wide at 24 pixels shrinks, down to 18 pixels, and all names of the widget take the smallest size that was needed. A name too wide at 18 pixels ends with an ellipsis. The score falls from 65 at the minimum to 40 at the maximum.</p>
            <div class="strip examples">
                @foreach($groceryExamples as $label => $candidate)
                    <figure>
                        @if($candidate)<x-frame.widget :widget="$candidate->widget" />@endif
                        <figcaption>{{ $label }}: {{ $candidate ? "score {$candidate->score}" : 'no widget with the bounds of config.yaml' }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>

    <section class="situation" data-examples="garbage">
        <div>
            <h2>Afval: one, two and three types</h2>
            <p>The waste types of the next collection day, with the short names of <code>garbage.names</code> (Papier becomes Papier en karton); a type without a name shows as Home Assistant names it. Here also the types of <code>garbage.ignore</code>, which the frame leaves out.</p>
            <div class="strip examples">
                @foreach($garbageExamples as $label => $candidate)
                    <figure>
                        @if($candidate)<x-frame.widget :widget="$candidate->widget" />@endif
                        <figcaption>{{ $label }}</figcaption>
                    </figure>
                @endforeach
            </div>
            <table class="scores" style="margin-top: 16px;">
                <tr><th>Collection on Tuesday 9 March, at</th><th>Afval score</th></tr>
                @foreach($garbageTimeline as $label => $candidate)
                    <tr @class(['shown' => $candidate !== null])><td>{{ $label }}</td><td class="number">{{ $candidate?->score ?? 'not shown' }}</td></tr>
                @endforeach
            </table>
        </div>
    </section>
</x-frame.page>
