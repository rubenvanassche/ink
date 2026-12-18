@php
    $timeFormat = fn ($at) => $at->second === 0 ? $at->format('H:i') : $at->format('H:i:s');
    $stepLabel = fn ($target) => ($target->at->isSameDay($moment) ? '' : $target->at->format('D j M').' ').$timeFormat($target->at);
    $link = fn ($target) => route('preview.timeTravel.show', $target->query());
    $at = fn ($day) => route('preview.timeTravel.show', \App\Preview\TimeTravel\TimelineMoment::queryFor($day));
    $timezone = config('frame.schedule.timezone');
@endphp
<x-preview.layout title="Time travel">
    <x-slot:head>
        <script>
            /*
             * A step to another moment is a normal page load. When the visitor came here with a
             * step of this page (not with back, forward, a reload or a link from elsewhere), the
             * page stays hidden until it is scrolled to where the previous moment was.
             */
            (function () {
                try {
                    var saved = JSON.parse(sessionStorage.getItem('familieframe.timeTravelScroll') || 'null');
                    var navigation = performance.getEntriesByType('navigation')[0];

                    sessionStorage.removeItem('familieframe.timeTravelScroll');

                    if (saved && saved.url === location.href && (! navigation || navigation.type === 'navigate')) {
                        window.timeTravelScrollTo = saved.y;
                        document.documentElement.style.visibility = 'hidden';
                    }
                } catch (error) {
                    document.documentElement.style.visibility = '';
                }
            })();
        </script>
    </x-slot:head>
    <style>
        @font-face { font-family: 'Fraunces'; src: url('/fonts/Fraunces.ttf'); font-weight: 100 900; font-display: swap; }

        .time-travel > :not(.moment-bar) { max-width: 1200px; }
        .time-travel .lead { margin: 0 0 14px; color: #6B665E; max-width: 780px; }
        .time-travel section { margin-top: 44px; scroll-margin-top: calc(var(--bar, 64px) + 12px); }
        .time-travel section > h2 { margin: 0 0 4px; }
        .time-travel h3 { margin: 24px 0 4px; font-size: 15px; }
        .time-travel h3 + .lead { font-size: 14px; margin-bottom: 12px; }

        .moment-bar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 12px; margin: 0 -32px; padding: 10px 32px; background: #E9E6DF; border-bottom: 1px solid #CFC9BD; }
        .moment-bar .when { margin: 0 6px; font-family: 'Fraunces', Georgia, serif; font-size: 25px; font-weight: 600; line-height: 1.15; font-variant-numeric: lining-nums; }
        .moment-bar .jumps { display: flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
        .step { display: inline-flex; align-items: baseline; gap: 6px; padding: 5px 12px; border: 1px solid #B5AFA3; border-radius: 6px; background: #F4F2ED; color: #1F1D1A; font-weight: 600; text-decoration: none; white-space: nowrap; }
        .step:hover { border-color: #1F1D1A; }
        .step:focus-visible { outline: 2px solid #1D4ED8; outline-offset: 2px; }
        .step small { font-size: 13px; font-weight: 500; color: #6B665E; }
        kbd { font: 600 11px/1 system-ui, -apple-system, sans-serif; color: #6B665E; border: 1px solid #CFC9BD; border-bottom-width: 2px; border-radius: 4px; padding: 2px 5px; background: #FFFFFF; }

        .moment-facts { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 12px 0 0; padding: 0; list-style: none; font-size: 14px; color: #4A463F; }
        .moment-facts b { color: #1F1D1A; }

        .overview { margin-top: 22px; }
        .overview-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px 16px; margin-bottom: 10px; }
        .overview-head h3 { margin: 0; }
        .overview-head .week-steps { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 14px; }

        .week { display: grid; gap: 5px; }
        .week-row { display: grid; grid-template-columns: 96px repeat(var(--slots), minmax(0, 1fr)); gap: 3px; align-items: center; }
        .week-hours span { font-size: 11px; color: #8E877A; font-variant-numeric: tabular-nums; }
        .week-day { font-size: 13px; font-weight: 600; white-space: nowrap; }
        .week-day small { font-weight: 400; color: #6B665E; }
        .is-chosen .week-day { color: #1D4ED8; }
        .week .cell { position: relative; height: 26px; }
        .week .slot { position: absolute; inset: 0; border: 1px solid #CFC9BD; border-radius: 3px; background: #F4F2ED; }
        .week .slot:hover { border-color: #1F1D1A; }
        .week .slot.starts { background: #1F1D1A; border-color: #1F1D1A; }
        .week .slot.carried { background: #A39D92; border-color: #A39D92; }
        .week .slot.later { background: repeating-linear-gradient(135deg, #F4F2ED 0 3px, #DDD8CE 3px 5px); }
        .week .change::before { content: ''; position: absolute; left: -3px; top: -4px; bottom: -4px; width: 3px; border-radius: 2px; background: #1D4ED8; }
        .week .slot.chosen, .week .press.chosen { outline: 2px solid #1D4ED8; outline-offset: 2px; z-index: 1; }
        .week .press { position: absolute; top: 4px; bottom: 4px; width: 5px; margin-left: -2px; border-radius: 2px; background: #FFFFFF; box-shadow: 0 0 0 1px #1F1D1A; z-index: 1; }
        .week .press.change::before { left: -4px; }
        .week a:focus-visible { outline: 2px solid #1D4ED8; outline-offset: 2px; z-index: 2; }
        .week-legend { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 12px 0 0; padding: 0; list-style: none; font-size: 13px; color: #6B665E; }
        .week-legend li { display: flex; align-items: center; gap: 6px; }
        .week-legend .swatch { position: relative; display: inline-block; width: 18px; height: 14px; border: 1px solid #CFC9BD; border-radius: 3px; background: #F4F2ED; }
        .week-legend .swatch.starts { background: #1F1D1A; border-color: #1F1D1A; }
        .week-legend .swatch.carried { background: #A39D92; border-color: #A39D92; }
        .week-legend .swatch.later { background: repeating-linear-gradient(135deg, #F4F2ED 0 3px, #DDD8CE 3px 5px); }
        .week-legend .press-swatch { width: 5px; border: 0; background: #FFFFFF; box-shadow: 0 0 0 1px #1F1D1A; }
        .week-legend .change-swatch { width: 3px; height: 20px; border: 0; background: #1D4ED8; }

        .far { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 18px; font-size: 14px; }
        .far input, .far button { font: inherit; padding: 4px 8px; }

        iframe.sheet { display: block; width: 100%; height: 240px; border: 0; }
        .sources { margin: 10px 0 12px; font-size: 13px; color: #6B665E; max-width: 1200px; }

        .frame-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-bottom: 8px; }
        .frame-head h2 { margin: 0; }
        .frame-column .step { font: inherit; font-weight: 600; cursor: pointer; }
        .stage { position: relative; width: fit-content; background: #F4F2ED; outline: 1px solid #B5AFA3; }
        .stage::before { content: 'Chrome renders this frame the first time it is shown. That takes a few seconds.'; position: absolute; top: 80px; left: 24px; right: 24px; text-align: center; color: #6B665E; font-size: 14px; }
        .stage img { position: relative; display: block; width: 1200px; height: 1600px; max-width: none; image-rendering: pixelated; }
        [data-layout=side] .side-switch, [data-layout=full] .full-switch { display: none; }

        /*
         * Side by side the frame is scaled to fit under the moment bar. A browser that scales a
         * dithered picture smoothly (image-rendering: auto) shows the calmest result; pixelated
         * scaling drops dots and shimmers.
         */
        @media (min-width: 1200px) {
            [data-layout=side] .columns { display: grid; grid-template-columns: auto minmax(668px, 1fr); gap: 0 36px; align-items: start; margin-top: 44px; max-width: none; }
            [data-layout=side] .frame-column { position: sticky; top: calc(var(--bar, 64px) + 14px); margin-top: 0; }
            [data-layout=side] .frame-column .frame-lead { width: 0; min-width: 100%; margin: 10px 0 0; font-size: 13px; }
            [data-layout=side] .frame-column .note { width: 0; min-width: 100%; font-size: 13px; }
            [data-layout=side] .explain-column > section:first-child { margin-top: 0; }
            [data-layout=side] .stage img { width: auto; height: clamp(400px, calc(100vh - var(--bar, 64px) - 200px), 800px); image-rendering: auto; }
        }
        @media (max-width: 1199px) {
            .side-switch, .full-switch { display: none; }
        }

        @media (max-width: 900px) {
            .moment-bar { margin: 0 -32px; padding: 8px 32px; }
            .moment-bar .when { font-size: 20px; flex-basis: 100%; order: -1; margin: 0; }
            .moment-bar .jumps { margin-left: 0; }
            .week-row { grid-template-columns: 64px repeat(var(--slots), minmax(0, 1fr)); gap: 2px; }
            .week-day small { display: none; }
            .week-hours span:nth-child(even) { visibility: hidden; }
        }
    </style>

    <div class="time-travel" id="time-travel-page" data-layout="side">
        <h1>Time travel</h1>
        <p class="lead">
            The frame on the fridge at any moment: what the panel showed, or what it would show.
            Below the picture the page explains how the band of widgets was chosen, and what was left out.
        </p>

        <div class="moment-bar" id="moment-bar">
            <a class="step" href="{{ $link($previous) }}" data-key="ArrowLeft" rel="prev" title="Previous moment (←)"><kbd>←</kbd> {{ $stepLabel($previous) }}</a>
            <span class="when">{{ $moment->format('l j F Y') }}, {{ $timeFormat($moment) }}</span>
            <a class="step" href="{{ $link($next) }}" data-key="ArrowRight" rel="next" title="Next moment (→)">{{ $stepLabel($next) }} <kbd>→</kbd></a>
            <span class="jumps">
                @if($previousChange)
                    <a class="step" href="{{ $link($previousChange) }}" data-key="Shift+ArrowLeft" title="Previous change (Shift ←): {{ implode(', ', $previousChange->changes) }}"><kbd>⇧ ←</kbd> Previous change <small>{{ $stepLabel($previousChange) }}, {{ $previousChange->summary() }}</small></a>
                @endif
                @if($nextChange)
                    <a class="step" href="{{ $link($nextChange) }}" data-key="Shift+ArrowRight" title="Next change (Shift →): {{ implode(', ', $nextChange->changes) }}">Next change <small>{{ $stepLabel($nextChange) }}, {{ $nextChange->summary() }}</small> <kbd>⇧ →</kbd></a>
                @endif
            </span>
        </div>

        <section id="moment" style="margin-top: 18px;">
            <h2>Moment</h2>
            <p class="lead">
                The panel wakes every full hour from {{ sprintf('%02d:00', config('frame.schedule.first_hour')) }} to {{ sprintf('%02d:00', config('frame.schedule.last_hour')) }}, and when someone presses its button.
                Step between those moments with <kbd>←</kbd> and <kbd>→</kbd>. Hold <kbd>Shift</kbd> to skip to the next moment where the picture changes: another day, date card, widget or photo.
            </p>

            <ul class="moment-facts">
                <li>
                    @if($replayed)
                        <b>Replayed.</b> The device frame <code>{{ $replayed->directory }}</code>, what the panel showed.
                    @elseif($moment->greaterThan($now))
                        <b>Built.</b> This moment is after now and no frame was rendered ahead for it.
                    @else
                        <b>Built.</b> No device frame covers this moment.
                    @endif
                </li>
                @if($current?->isButtonPress())
                    <li><b>Button press.</b> Someone pressed the button of the frame.</li>
                @endif
                @if($current?->isChange())
                    <li><b>Changed here:</b> {{ implode(', ', $current->changes) }}.</li>
                @elseif($current)
                    <li>Same picture as the moment before.</li>
                @endif
            </ul>

            <div class="overview">
                <div class="overview-head">
                    <h3>Week of {{ $moment->startOfWeek(\Carbon\CarbonImmutable::MONDAY)->format('j F Y') }}</h3>
                    <span class="week-steps">
                        <a href="{{ $at($moment->subWeek()) }}">Previous week</a>
                        <a href="{{ $at($moment->subDay()) }}">Previous day</a>
                        <a href="{{ route('preview.timeTravel.show') }}">Now</a>
                        <a href="{{ $at($moment->addDay()) }}">Next day</a>
                        <a href="{{ $at($moment->addWeek()) }}">Next week</a>
                    </span>
                </div>
                <x-preview.time-travel-week :week="$week" :moment="$moment" :now="$now" />
            </div>

            <form class="far" method="get" action="{{ route('preview.timeTravel.show') }}">
                <label for="date">Go to</label>
                <input type="date" name="date" id="date" value="{{ $moment->format('Y-m-d') }}">
                <label for="time" class="muted">at</label>
                <input type="time" name="time" id="time" value="{{ $moment->format('H:i') }}">
                <button type="submit">Show</button>
                <span class="muted">Any date and time, also between the moments above and at night.</span>
            </form>
        </section>

        <div class="columns">
        <section id="frame" class="frame-column">
            <div class="frame-head">
                <h2>Frame</h2>
                <button type="button" class="step full-switch" data-layout-switch="full">Real size 1:1</button>
                <button type="button" class="step side-switch" data-layout-switch="side">Side by side</button>
            </div>
            <div class="stage">
                <img src="{{ $frameUrl }}" width="1200" height="1600" alt="The frame in the colours of the panel">
            </div>

            <p class="lead frame-lead">
                @if($replayed)
                    What the panel showed, replayed from the snapshot the server stored with the device frame: calendar, date card, weather, widgets and photo exactly as they were.
                @else
                    No device frame covers this moment, so the page builds it from what the server stores: the calendar from the stored events, the public holidays and the birthdays.
                    It has no weather, shopping list or garbage collections (this page never asks Home Assistant), so only the widgets that need none appear.
                    The photo is the one the hour gives among the synced album photos of today (the sample photos before the first sync), so it may differ from what the panel showed.
                @endif
            </p>

            @foreach($notes as $note)
                <p class="note">{{ $note }}</p>
            @endforeach
        </section>

        <div class="explain-column">
        <section id="band">
            <h2>Band</h2>
            <p class="lead">
                The date card and the four widgets between the photo and the calendar, drawn by this browser at their real size in the colours of the panel.
                Every widget scores itself from 0 to 100: urgent from 80, relevant from 40, filler below. Weer always takes the first column, the highest totals take the others.
                A widget the previous frame showed gets 5 extra points, so two close widgets do not swap every hour. The red line on each bar is the lowest total that got a column.
            </p>
            @if($frame->candidates === [])
                <p class="note">This device frame was stored before the server kept scores, so the page cannot say why these widgets were chosen.</p>
            @endif
            @if($frame->weatherReport || $frame->groceryList || $frame->garbageSchedule)
                <p class="sources">
                    @if($frame->weatherReport)
                        Weather fetched {{ $frame->weatherReport->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}.
                    @endif
                    @if($frame->groceryList)
                        Shopping list fetched {{ $frame->groceryList->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}: {{ count($frame->groceryList->items) }} open items.
                    @endif
                    @if($frame->garbageSchedule)
                        Garbage collections fetched {{ $frame->garbageSchedule->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}: {{ collect($frame->garbageSchedule->collections)->map(fn ($collection) => "{$collection->date} {$collection->type}")->implode(', ') ?: 'none in the next two weeks' }}.
                    @endif
                </p>
            @endif
            <iframe class="sheet" title="The band of this moment and the widgets that are not in it" srcdoc="{{ $sheet }}"></iframe>
        </section>
        </div>
        </div>
    </div>

    <script>
        (function () {
            var keys = {};

            document.querySelectorAll('[data-key]').forEach(function (link) {
                keys[link.dataset.key] = link.href;
            });

            function onKey(event) {
                if (event.metaKey || event.ctrlKey || event.altKey) {
                    return;
                }

                if (event.target.closest && event.target.closest('input, select, textarea, button')) {
                    return;
                }

                var target = keys[(event.shiftKey ? 'Shift+' : '') + event.key];

                if (! target) {
                    return;
                }

                event.preventDefault();
                rememberScroll(target);
                window.location.href = target;
            }

            /*
             * Remember where the visitor is, for the moment the page goes to (see the script in
             * the head). Only steps inside this page count; a link opened in another tab does not.
             */
            function rememberScroll(url) {
                try {
                    sessionStorage.setItem('familieframe.timeTravelScroll', JSON.stringify({ url: url, y: window.scrollY }));
                } catch (error) {
                    // Without storage the next moment starts at the top.
                }
            }

            function isMoment(url) {
                return url.origin === location.origin && url.pathname === location.pathname;
            }

            document.addEventListener('click', function (event) {
                var link = event.target.closest && event.target.closest('a[href]');

                if (! link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) {
                    return;
                }

                if (isMoment(new URL(link.href))) {
                    rememberScroll(link.href);
                }
            });

            document.querySelectorAll('form.far').forEach(function (form) {
                form.addEventListener('submit', function () {
                    var url = new URL(form.action);

                    url.search = new URLSearchParams(new FormData(form)).toString();

                    rememberScroll(url.href);
                });
            });

            document.addEventListener('keydown', onKey);

            var bar = document.getElementById('moment-bar');

            function measureBar() {
                document.documentElement.style.setProperty('--bar', bar.offsetHeight + 'px');
            }

            measureBar();
            window.addEventListener('resize', measureBar);

            /*
             * "Real size 1:1" shows the frame pixel for pixel in one column, "Side by side" next
             * to its explanation. The choice is remembered.
             */
            var page = document.getElementById('time-travel-page');

            page.querySelectorAll('[data-layout-switch]').forEach(function (button) {
                button.addEventListener('click', function () {
                    page.dataset.layout = button.dataset.layoutSwitch;
                    localStorage.setItem('familieframe.timeTravelLayout', button.dataset.layoutSwitch);
                });
            });

            page.dataset.layout = localStorage.getItem('familieframe.timeTravelLayout') || 'side';

            /*
             * The sheet draws the frame's own widgets in a document of its own, so the frame's
             * stylesheet stays apart from this page. It takes the height of its content.
             */
            var sheets = document.querySelectorAll('iframe.sheet');
            var waiting = sheets.length;

            /*
             * Back at the position of the previous moment once the sheets have their height, or
             * after a second at the latest. A shorter page ends at its bottom.
             */
            function restoreScroll() {
                if (window.timeTravelScrollTo === undefined) {
                    return;
                }

                window.scrollTo(0, Math.min(window.timeTravelScrollTo, document.documentElement.scrollHeight - window.innerHeight));
                window.timeTravelScrollTo = undefined;
                document.documentElement.style.visibility = '';
            }

            function sheetReady() {
                waiting--;

                if (waiting <= 0) {
                    restoreScroll();
                }
            }

            setTimeout(restoreScroll, 1000);

            if (waiting === 0) {
                restoreScroll();
            }

            sheets.forEach(function (frame) {
                var connected = false;

                function fit() {
                    frame.style.height = Math.ceil(frame.contentDocument.body.getBoundingClientRect().height) + 'px';
                }

                function connect() {
                    if (connected) {
                        return;
                    }

                    connected = true;

                    var inner = frame.contentDocument;

                    fit();
                    new ResizeObserver(fit).observe(inner.body);
                    inner.fonts.ready.then(function () {
                        fit();
                        sheetReady();
                    });
                    inner.addEventListener('keydown', onKey);
                }

                frame.addEventListener('load', connect);

                if (frame.contentDocument && frame.contentDocument.readyState === 'complete' && frame.contentDocument.body && frame.contentDocument.body.childElementCount > 0) {
                    connect();
                }
            });
        })();
    </script>
</x-preview.layout>
