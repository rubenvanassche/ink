@php
    $timeFormat = fn ($at) => $at->second === 0 ? $at->format('H:i') : $at->format('H:i:s');
    $stepLabel = fn ($target) => ($target->at->isSameDay($moment) ? '' : $target->at->format('D j M').' ').$timeFormat($target->at);
    $link = fn ($target) => route('preview.timeTravel.show', $target->query());
    $at = fn ($day) => route('preview.timeTravel.show', \App\Preview\TimeTravel\TimelineMoment::queryFor($day));
    $lost = collect($verdicts)->filter(fn ($verdict) => $verdict->candidate !== null && ! $verdict->candidate->shown);
    $absent = collect($verdicts)->filter(fn ($verdict) => $verdict->candidate === null);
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

        #time-travel > label { top: calc(var(--bar, 64px) + 8px); }
        #time-travel .stage { background: #F4F2ED; }
        #time-travel .stage::before { content: 'Chrome renders this frame the first time it is shown. That takes a few seconds.'; position: absolute; top: 120px; left: 0; right: 0; text-align: center; color: #6B665E; }

        iframe.sheet { display: block; width: 100%; height: 240px; border: 0; }
        .sources { margin: 10px 0 0; font-size: 13px; color: #6B665E; max-width: 1200px; }

        .full-head, .scaled-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-bottom: 8px; }
        .full-head h2, .scaled-head h2 { margin: 0; }
        .time-travel .scaled, .full-head [data-layout-switch] { display: none; }
        .frame-column .step { font: inherit; font-weight: 600; cursor: pointer; }
        .scaled-tabs { display: inline-flex; gap: 4px; }
        .scaled-tabs input { position: absolute; opacity: 0; pointer-events: none; }
        .scaled-tabs label { padding: 4px 10px; border: 1px solid #B5AFA3; border-radius: 6px; background: #F4F2ED; cursor: pointer; font-size: 13px; font-weight: 600; }
        .scaled-tabs input:checked + label { background: #1F1D1A; color: #FFFFFF; border-color: #1F1D1A; }
        .scaled-tabs input:focus-visible + label { outline: 2px solid #1D4ED8; outline-offset: 2px; }
        .scaled-stage { position: relative; width: fit-content; background: #F4F2ED; outline: 1px solid #B5AFA3; }
        .scaled-stage::before { content: 'Chrome renders this frame the first time it is shown.'; position: absolute; top: 80px; left: 24px; right: 24px; text-align: center; color: #6B665E; font-size: 14px; }
        .scaled-stage picture { display: none; }
        .scaled-stage img { position: relative; display: block; width: auto; height: var(--frame-height, 760px); image-rendering: auto; }
        .scaled:has(#scaled-0:checked) [data-scaled-index="0"],
        .scaled:has(#scaled-1:checked) [data-scaled-index="1"],
        .scaled:has(#scaled-2:checked) [data-scaled-index="2"] { display: block; }

        @media (min-width: 1200px) {
            [data-layout=side] .columns { display: grid; grid-template-columns: auto minmax(668px, 1fr); gap: 0 36px; align-items: start; margin-top: 44px; max-width: none; }
            [data-layout=side] .frame-column { position: sticky; top: calc(var(--bar, 64px) + 14px); margin-top: 0; }
            [data-layout=side] .frame-column .frame-lead { width: 0; min-width: 100%; margin: 10px 0 0; font-size: 13px; }
            [data-layout=side] .frame-column .note { width: 0; min-width: 100%; font-size: 13px; }
            [data-layout=side] .explain-column > section:first-child { margin-top: 0; }
            [data-layout=side] .scaled { display: block; }
            [data-layout=side] .full { display: none; }
            [data-layout=full] .full-head [data-layout-switch] { display: inline-flex; }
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
            <div class="scaled" aria-label="The frame, scaled to fit the window">
                <div class="scaled-head">
                    <h2>Frame</h2>
                    <span class="scaled-tabs" role="radiogroup" aria-label="Picture">
                        @foreach($frameUrls as $label => $url)
                            <input type="radio" name="scaled-picture" id="scaled-{{ $loop->index }}" value="{{ $loop->index }}" @checked($label === 'Ink (adapted)')>
                            <label for="scaled-{{ $loop->index }}">{{ $label }}</label>
                        @endforeach
                    </span>
                    <button type="button" class="step" data-layout-switch="full">Real size 1:1</button>
                </div>
                <div class="scaled-stage">
                    @foreach($frameUrls as $label => $url)
                        <picture data-scaled-index="{{ $loop->index }}">
                            <source media="(max-resolution: 1.5dppx), (-webkit-max-device-pixel-ratio: 1.5)" srcset="{{ $halfUrls[$label] }}">
                            <img src="{{ $url }}" width="1200" height="1600" alt="{{ $label }}">
                        </picture>
                    @endforeach
                </div>
            </div>

            <div class="full">
                <div class="full-head">
                    <h2>Frame</h2>
                    <button type="button" class="step" data-layout-switch="side">Side by side</button>
                </div>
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

            <div class="full">
                <x-preview.viewer
                    id="time-travel"
                    :width="1200"
                    :height="1600"
                    selected="Ink (adapted)"
                    :images="$frameUrls"
                />
            </div>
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
            <iframe class="sheet" title="The band of this moment" srcdoc="{{ $bandSheet }}"></iframe>
            @if($frame->weatherReport || $frame->groceryList || $frame->garbageSchedule)
                <p class="sources">
                    @if($frame->weatherReport)
                        Weather fetched {{ $frame->weatherReport->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}.@foreach($frame->weatherReport->problems as $problem) {{ $problem }}@endforeach
                    @endif
                    @if($frame->groceryList)
                        Shopping list fetched {{ $frame->groceryList->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}: {{ count($frame->groceryList->items) }} open items.
                    @endif
                    @if($frame->garbageSchedule)
                        Garbage collections fetched {{ $frame->garbageSchedule->fetchedAt->setTimezone($timezone)->format('j M Y H:i') }}: {{ collect($frame->garbageSchedule->collections)->map(fn ($collection) => "{$collection->date} {$collection->type}")->implode(', ') ?: 'none in the next two weeks' }}.
                    @endif
                </p>
            @endif
        </section>

        <section id="not-shown">
            <h2>Not shown</h2>
            <p class="lead">Every other widget the frame knows, and why it is not in the band at this moment. The near misses come first.</p>

            @if($verdicts === [])
                <p class="note">This device frame has no scores, so the page cannot say which widgets were left out.</p>
            @else
                <h3>Lost on score ({{ $lost->count() }})</h3>
                <p class="lead">These widgets had something to show, drawn here as the frame would have drawn them, but their total stayed under the red line.</p>
                @if($lost->isEmpty())
                    <p class="muted">None: every widget that wanted a column got one.</p>
                @else
                    <iframe class="sheet" title="Widgets that lost on score" srcdoc="{{ $lostSheet }}"></iframe>
                @endif

                <h3>Nothing to show ({{ $absent->count() }})</h3>
                <p class="lead">These widgets did not ask for a column: their value stayed under its threshold in config.yaml, it was not their time of day, or their source had no data.</p>
                <iframe class="sheet" title="Widgets with nothing to show" srcdoc="{{ $absentSheet }}"></iframe>
            @endif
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
             * Side by side the frame is scaled to fit the window under the moment bar, next to
             * its explanation. "Real size 1:1" (or the real size mode of the page) switches to
             * one column with the 1:1 viewer.
             */
            var page = document.getElementById('time-travel-page');
            var column = page.querySelector('.frame-column');
            var stage = page.querySelector('.scaled-stage');

            function fitFrame() {
                var others = Array.prototype.reduce.call(column.children, function (sum, child) {
                    return child.offsetParent === null || child.contains(stage) ? sum : sum + child.offsetHeight + 10;
                }, page.querySelector('.scaled-head').offsetHeight + 8);

                var byHeight = window.innerHeight - bar.offsetHeight - others - 32;
                var byWidth = (page.clientWidth - 36 - 668) * 4 / 3;

                /*
                 * At most half size: 600 by 800 points shows the half size copy pixel for pixel on
                 * a screen of one pixel per point, and the full picture pixel for pixel on two.
                 */
                page.style.setProperty('--frame-height', Math.max(400, Math.min(800, byHeight, byWidth)) + 'px');
            }

            function setLayout(layout, remember) {
                page.dataset.layout = layout;

                if (remember) {
                    localStorage.setItem('familieframe.timeTravelLayout', layout);
                }

                fitFrame();
                window.dispatchEvent(new Event('resize'));
            }

            page.querySelectorAll('[data-layout-switch]').forEach(function (button) {
                button.addEventListener('click', function () {
                    setLayout(button.dataset.layoutSwitch, true);
                });
            });

            document.querySelectorAll('[data-size-mode]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (button.dataset.sizeMode === 'real') {
                        setLayout('full', false);
                    }
                });
            });

            setLayout(localStorage.getItem('familieframe.sizeMode') === 'real' ? 'full' : (localStorage.getItem('familieframe.timeTravelLayout') || 'side'), false);
            window.addEventListener('resize', fitFrame);

            /*
             * The sheets draw the frame's own widgets in a document of their own, so the
             * frame's stylesheet stays apart from this page. Each takes the height of its content.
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
