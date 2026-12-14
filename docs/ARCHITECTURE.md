# Architecture

This document describes the system as it is, in the order a reviewer reads the code. It records the decisions and their reasons. Where it differs from `docs/BRIEF.md`, this document wins. Everything marked **(unverified)** still needs a test; section 15 lists those tests.

## 1. Overview

A battery powered 13.3 inch Spectra 6 panel (1200 by 1600 pixels, six inks) hangs on the kitchen refrigerator. Every hour it wakes, asks a Laravel server on the NAS for a finished picture, paints it and sleeps again. The server does all the work: it gathers the data, renders the frame in headless Chrome, converts it to the six inks and stores the result before the device asks.

```
calendars, weather, groceries, garbage (Home Assistant), contacts, photos (iCloud)
        |
        v
  FrameData snapshot, stored as JSON next to the render
        |
        +--> interface: Chrome renders the Blade page, every pixel snaps to an ink
        +--> photo: cropped around the faces, dithered to the six inks
        |
        v
  combine, pack to 4 bits per pixel (frame.bin), store on the data disk
        |
        v
  the Tesserae device API: the device only downloads a file
```

The code lives in `server/`. `design/` holds the reference design and is never edited. `deploy/` holds the compose file and the deployment guide. `.github/workflows/` runs the tests and builds the image.

## 2. Where we changed the brief

| Brief | Decision | Why |
|---|---|---|
| An unchanged frame is skipped with ETag and 304, which saves energy | The ETag stays, but we expect no saving | The photo changes every hour, so every frame differs. The battery plan assumes 17 repaints a day. |
| Refresh every 1 to 2 hours | Every hour from 07:00 to 23:00, set in `config.yaml` | Ruben's choice. The interval can change without touching the firmware. |
| Footer "Bijgewerkt wo 2 dec · 10:00" | "wo 2 dec · 15u", always with the date | Minutes do not matter. The date keeps the footer true when the frame gets stuck. |
| Render when the device asks | Render 5 minutes before each slot and store the file | The device must not wait with its radio on. Only a button press renders on request. |
| Dither the photo area, keep the rest pure | Two layers combined after conversion | The widget band overlaps the photo, so a split by area cannot work. |
| Screen colours for paper, grid, greys and purple | An ink theme that maps every design token to an ink or a fixed pattern | Dithered greys and thin lines turn into noise. |
| Battery widget below 10 percent | A voltage bound now, a prediction after milestone 10 (section 13) | Voltage says little about remaining charge, and 10 percent is too late. |
| On failure, retry after 30 minutes | Sleep one hour, no retry logic | A failed wake costs less than a repaint. |
| Widgets "Aandoen" and "Vanavond" | "Aandoen" is gone. "Vanavond" exists but is not connected. | "Aandoen" is not wanted. "Vanavond" waits for an app that is not ready. |
| "Regen" shows 9 hours | 2 hours from the KMI rain radar | The frame refreshes hourly. |
| Sinterklaas card from the arrival until 6 December | 6 December only | No yearly date list is needed. |
| Precedence by group | One fixed order of all cards | The groups left out the fun cards and the Christmas steps. |
| Birthdays as a calendar | A list in `config.yaml` plus two lists of the iCloud contacts | The frame shows names like "Oma", which no calendar holds. The contacts are where the family already keeps birthdays. |
| Garbage shown on Monday | The day before the collection Home Assistant reports, rising in the evening, never on the day itself | A collection moved after a public holiday then works too. |
| Calendars as ICS links or CalDAV | The calendar entities of Home Assistant | One integration and one token. Home Assistant already handles iCloud, the shared calendars and repeating events. We get no calendar colours (they are set in `config.yaml`). |
| Weather from Open-Meteo, Buienradar and MeteoAlarm | All weather from Home Assistant: the KMI integration `irm_kmi`, Met.no for the UV index, OpenWeatherMap for air quality and gusts | One source and one token. KMI is the best forecast for Belgium and brings warnings, pollen and the rain radar. A community integration can change its answers with any update; one class keeps every assumption (section 6). |
| Our own firmware | The open source Tesserae firmware (section 12) | It lists our board and panel as verified. Our own firmware and contract live on in the git tag `before-simplification`. |

## 3. The device API

The device runs the Tesserae firmware, and the server speaks its device API. `docs/TESSERAE.md` describes what the firmware sends and expects (v1.71.0), how we answer, and the curl lines that walk through one wake. The code: `routes/api.php`, the controllers in `App\Http\Controllers\Tesserae`, and `App\Tesserae\Actions`.

* A device pairs on its first wake: it announces itself on `POST /api/v1/device/discover` and gets a token at once. Only the SHA 256 hash of the token is stored. There are no pairing codes and no accounts.
* A wake is `GET /api/v1/device/<id>/frame` (JSON with a download address and an ETag), the download of the frame, and `POST /api/v1/device/<id>/status`, whose answer carries the sleep time (`next_poll_s`).
* The frame is 1200 by 1600 pixels, rows from the top, two pixels per byte, the left one in the high nibble: exactly 960,000 bytes, never compressed or chunked. The stored `frame.bin` uses the codes of Seeed_GFX (white `0x0`, black `0xF`, red `0x6`, yellow `0xB`, blue `0xD`, green `0x2`); `ReadTesseraeFrameAction` translates it to the codes of the firmware with one table of the 36 possible bytes.
* The frame request gives up after 10 seconds, so the server never renders inside it. A frame that does not exist yet gets a `204`, renders after the answer, and the status answer asks the device back in 60 seconds. A failed render is remembered on the device: its next request gets a `503` and an hour of sleep, and the panel keeps the picture it shows.
* The answers never offer an update and never switch on features that keep the radio on.
* Every request is a row in the device log (`device_requests`), shown on `/preview/device-log`.
* The endpoints and the preview pages have no login and must only be reachable on the home network.

## 4. Schedule

`App\Device\SlotSchedule` holds every schedule rule.

* `config.yaml` sets the timezone, the first hour, the last hour and the interval: `Europe/Brussels`, 07:00, 23:00 and one hour by default, 17 slots a day.
* Slots are wall clock times, so summer time needs nothing special. A wall clock time that does not exist moves forward and is used once.
* `php artisan render-device-frame` runs every minute and renders the frame of the next slot when it starts within 5 minutes and does not exist yet. A missed minute is caught up by the next one.
* A request up to 5 minutes before a slot belongs to that slot, so a device with a fast timer gets the new frame.
* The sleep time runs from the request to the slot after the one served, calculated on every wake, so errors do not add up. The timer of the device drifts a few percent; we build no correction.
* A button press renders at that moment, also at night, with a new photo. When the next slot is less than 15 minutes away, the server skips it, so the panel does not repaint twice in a row.
* The scheduled command and a render after a `204` share a lock per frame (`render:<folder>`), so the second waits and then finds the frame ready.
* The server has no low battery rule: the firmware stops connecting below its own cutoff.

## 5. Rendering

Read in this order: `App\Device\Actions\RenderDeviceFrameAction`, `App\Frame\Actions\GatherFrameDataAction`, `App\Frame\Actions\RenderFrameAction`.

1. **Snapshot.** `GatherFrameDataAction` collects everything one frame shows into `FrameData`: the six weeks of the calendar, the legend, the footer moment, the date card, the band of widgets with every candidate and its score, the weather, the groceries, the garbage and the photo. `RenderFrameAction` stores it as `snapshot.json` in the render folder. Rendering reads only the snapshot, so every frame is repeatable and the time travel page can replay it.
2. **Interface.** Browsershot asks the Chrome container to open `/snapshots/<folder>?theme=ink&layer=interface` at 1200 by 1600 with a transparent background. Chrome loads the page and the fonts from the app over the compose network. Chrome is needed because the design relies on grid layout, `clip-path` and variable fonts. Now and then Chrome captures the white default background instead of a transparent one; `App\Frame\Rendering\Chrome` takes the screenshot again, and after three attempts the render fails rather than sending a frame without its photo.
3. **Snap.** `SnapInterfaceToInksAction` gives every pixel the nearest ink in Oklab, without dithering. A smoothed edge between two inks goes to one of those two (never a third ink), and to the ink of the thinner shape once it covers 35 percent of the pixel, which keeps small text whole.
4. **Photo.** The photo fills every row from the top in which the interface leaves a pixel transparent (the band leaves the photo visible beside it). The photo is cropped by the crop rule (section 9) and dithered by `DitherPhotoAction` (below). `DitherPhotoWithCacheAction` keeps the result in `frames/photo-cache/` under a hash of every input: the photo file, the size, the crop, the faces, the palette, the dither settings and `frame.version` (the commit of the image). Without a version (development, tests) the newest change to the dither code stands in. A dithered photo costs about 10 seconds on the NAS, a cached one nothing.
5. **Compose and pack.** `ComposeFrameAction` puts the interface over the photo; transparent pixels outside the photo become white. `PackFrameAction` packs to `frame.bin`. `WriteInkPreviewAction` writes `ink-adapted.png`, the frame in the measured ink colours scaled so the white ink is screen white, for the device log and the time travel page.

Device frames are stored per local day, `frames/device/2026-12-04/1500/` for a slot and `frames/device/2026-12-04/153112-button/` for a button press, each with `frame.bin`, `ink-adapted.png`, `interface.png`, `snapshot.json` and `render.json` (photo, crop, timings). A failed render leaves no folder, and the status page shows the failure until a render succeeds.

### Photo dithering

`DitherPhotoAction` is plain PHP and deterministic. The settings are `dither` in `config/inks.php`.

1. **White balance** (`white_balance`, `white_balance_max_shift`, `white_balance_keeps_skin`, class `WhiteBalance`). The light, nearly grey parts outside the faces (Oklab lightness 0.5 to 0.97, chroma below 0.06, not of skin hue) are averaged. Only the warm or cold part of that average counts (hue 80 degrees and its opposite), because a green or purple tint is more often the scene than the light. The cone responses are scaled (von Kries) so the cast loses 40 percent, at most 0.02 of chroma; colours of skin hue keep their colour. Without it, the mid tone lift turns a cream wall under a lamp into yellow dots on white. This is the only use of the faces in the dithering.
2. **Shadow chroma** (`shadow_chroma`): colour fades out between lightness 0.15 and 0.40, so dark clothes become black instead of black with coloured dots.
3. **Tone.** Lightness goes through a gentle S curve (`contrast`) and a mid tone lift (`midtone_lift`, added at lightness 2/3, less towards both ends). The lift brings skin up to where white, red and yellow ink mix it without dark dots. Colours that already use most of the chroma the inks reach at their hue are not lifted (`lift_full_below_cusp_share`, `lift_none_above_cusp_share`), because a lighter red is only a paler one.
4. **Gamut.** Chroma is scaled by `saturation` and added to the panel's own grey (between the black and the white ink, slightly blue). When the inks cannot mix the result, it moves at constant hue towards a grey at the lightness of the cusp, the most colourful mix at that hue (`InkGamut`, searched once per degree). Mixes of yellow and green ink are much darker than both, so the cusp of yellow green lies near the green ink.
5. **Target table.** Steps 1 to 4 are computed on a 33 by 33 by 33 grid of sRGB colours and interpolated in between.
6. **Ink set** (`OpposedInkRule`). Per grid point, every coloured ink whose hue lies more than `opposite_hue_angle` (90 degrees) from the target is left out, when the other inks can still mix the target. Without it skin was half red and half green dots and meadows had red dots. The hue is measured from the panel grey (`opposed_hue_from_grey`), because the black ink is bluish. Black and white always stay; near greys may use every ink.
7. **Error diffusion.** Serpentine Stucki in linear light relative to the white ink. Each pixel takes the nearest ink of its set in Oklab (`chroma_weight`). The target plus the carried error stays within the range of the inks; letting it run further puts black dots in rows across smooth backgrounds. Below lightness 0.55 only 70 percent of the error is passed on (`error_kept`, `full_error_between`), so a lone light dot in near black does not appear; mid tones and skin keep all of it.

Measured in December 2026 on 12 album photos and 11 sample photos, steps 1, 2, the grey hue and the error share (together called `careful`, chosen by the owner over two other settings) brought coloured dots in dark areas from 14.5 to 6.2 percent and the colour cast of grey areas from 0.012 to 0.008, with skin noise unchanged. Tried and dropped: a darker toe for the shadows, exposure from the faces, less error everywhere, a Lanczos downscale in linear light, a lower saturation.

Limits the panel sets: the green ink is a grey green, so greens stay muted; skin is a mix of red, yellow and white dots and looks redder up close. Known fault: a dark face in shadow gets contour lines of green dots and flat black patches; it showed on test photos, not on the family's own. A comparison on 9 December 2026 with four libraries (epdoptimize, epaper-image-convert, OpenDisplay epaper-dithering, cleishm/epaper-image) kept our own conversion; only cleishm/epaper-image came close. If photos disappoint on the real panel, compare with it there before tuning.

### Text on the coarse grid

Headless Chrome on Linux draws text at whole pixel positions with its default font flags; keep them. `--font-render-hinting` and `--disable-font-subpixel-positioning` switch to quarter pixel positions. Text stays smoothed and the snap decides. The ink theme sets weights so stems are about 1.7 pixels wide, which the stroke rule turns into 2, and draws small Fraunces numbers at optical size 9 (`frame.css`, "Ink theme text tuning").

### Palette and ink theme

The palette in `config/inks.php` is the measured colour of each ink, from a published measurement of a 13.3 inch Spectra 6 panel **(unverified)**. When the board arrives, `php artisan show-ink-bars` shows the six inks on the panel; photograph them and correct the values, then run `php artisan ink-mixes` to recompute the levels of the named mixes.

Every design token maps to an ink or a fixed pattern (`frame.css`, the ink theme). The owner chose:

| Element | Problem | Choice |
|---|---|---|
| Paper `#F4F2ED` | Not an ink | White ink |
| Grid lines `#CFC9BD` | Dither into noise | Thin black line |
| Weekend tint `#ECE8DF` | Dither into noise | A dot pattern; text on a dotted cell gets a small white backing |
| Past day numbers `#A6A096` | Nearer to white than to black | A fine black and white pattern |
| Birthday text `#6B665E` | Small grey text | Black |
| Tweelingenstraat purple `#9A45D6` | No purple ink | Yellow with a black outline and black bar text |
| Rain bars at 45 percent opacity | Not an ink | Blue bars, the low bars in the light blue mix |
| Orange and violet accents | No such ink | A named mix (`inks.mixes`): two inks in a fixed 4 by 4 tile |

One colour means one severity on the whole frame: UV and air quality colour their icon green, yellow, orange, red and violet from mild to extreme, and the warnings use yellow, orange and red for code geel, oranje and rood. Pollen is the exception by the owner's choice: it takes the KMI colours of its levels, one step warmer, so the frame matches the KMI site. A mix only works for filled shapes of about 4 pixels or wider, so the calendar colours stay pure inks. The mix tiles are fixed backgrounds anchored to the page origin, and the page sets `image-rendering: pixelated` (not on the photo), so every tile sits on whole pixels.

The port fixes four layout bugs of the design: widget text gets a fit rule (it shrinks, then it is cut); the band and the calendar end at the same pixel; the weekday header columns line up with the calendar; the broom sits next to the day number.

## 6. Data sources

| Data | Source | Refresh | When the source fails |
|---|---|---|---|
| Calendars | Calendar entities of Home Assistant | Every 15 minutes | Keep the stored events, show the error on the status page |
| Public holidays | `spatie/holidays` for Belgium | Calculated | |
| Birthdays | `config.yaml`, plus two lists of the iCloud contacts | `config.yaml` on change, contacts nightly at 04:00 | Keep the stored birthdays per account |
| Weather, forecast, wind, pollen, rain radar, warnings | `irm_kmi` in Home Assistant | Before each device render, at most once in 5 minutes | Use the answer while under 3 hours old, then Weer shows empty values and the other weather widgets disappear |
| UV index | Hourly forecast of Met.no in Home Assistant | With the weather | Widget disappears |
| Air quality, gusts | OpenWeatherMap in Home Assistant | With the weather | Widget or gust line disappears |
| Sun, moon, daylight | Calculated from `location` | | |
| Groceries | The Bring! to-do entity, `todo.get_items` | Before each device render, at most once in 5 minutes | Keep for 90 minutes |
| Garbage | The afvalbeheer (RecycleApp) calendar | Before a device render, at most once an hour | Keep for two days |
| Photos | iCloud shared albums by public link | Nightly at 04:30 | Keep the local copy |

All Home Assistant answers were checked against Home Assistant 2026.12.1 and `irm_kmi` 0.3.4.

* **Home Assistant.** `HOME_ASSISTANT_URL` and `HOME_ASSISTANT_TOKEN` live in the environment, never in `config.yaml`. The `Http::homeAssistant()` macro in `AppServiceProvider` holds the address, the token, the timeouts and one try per request. `HomeAssistantException` extends the exception of the HTTP client, so every caller catches one exception. `App\HomeAssistant\StoredAnswer` keeps the last good answer of a source in the cache, with the entity in the key, and its last error.
* **Calendars.** `HomeAssistantCalendars` reads `GET /api/calendars/<entity>?start=&end=`: repeating events expanded, `start` and `end` as `dateTime` or `date` (an all day end is the day after). An occurrence shares the `uid` of its series and has a `recurrence_id`. `php artisan refresh-calendars` asks from the Monday of last week to 26 weeks ahead and replaces the stored events of that range in one transaction (`calendars`, `calendar_events`). An event is identified by uid (or title), recurrence id, start and end.
* **Weather.** `App\Weather\WeatherReport` is the model; widgets and date cards read only that. `HomeAssistantWeather` keeps every assumption about the answers: the KMI entity and `weather.get_forecasts`, `irm_kmi.get_forecasts_radar`, the warnings attribute, the pollen sensors, Met.no for UV, OpenWeatherMap for air quality (its index 1 to 5 becomes 10, 30, 50, 70, 90 of the European index) and gusts. Every entity reports metric units. Only the weather entity must answer; another failing entity leaves only its part unknown. KMI's daily minimum is the coming night, so Weer widens the day's range with the temperature now.
* **Groceries.** `HomeAssistantGroceries`: open items only, in list order; the description is ignored.
* **Garbage.** `HomeAssistantGarbage` reads the calendar, not the sensors, from today for 15 days; each event is one waste type. The name comes from `garbage.names`, then the built in names; `garbage.ignore` hides types. An event rule hides the garbage events from the calendar.
* **Contacts.** `App\Contacts\Actions\SyncContactsAction` reads every account of the environment (`ICLOUD_1_USERNAME` and `ICLOUD_1_APP_PASSWORD`, optionally a second) over CardDAV with the HTTP client and `sabre/vobject`, only over HTTPS to hosts under `icloud.com`. It finds the address book, asks for the cards with a `BDAY` and for the lists, and stores only first name, full name, month, day, optional year and the family flag of the members of `contacts.list` and `contacts.family_list` (`contact_birthdays`). The year 1604 means no year. A failing account keeps its stored birthdays. The cost of this choice: an app specific password gives full access to the iCloud account.
* **Birthdays.** `GatherBirthdaysAction` merges `config.yaml` and the contacts. A contact shows by its first name or its label in `contacts.labels`. The same name on the same day is one person; `config.yaml` names it first and family wins. 29 February falls on 28 February in other years.

### Event rules and calendar layout

`config.yaml` holds `event_rules`: a regular expression on the title (anywhere, ignoring case unless it starts with `(?-i)`), optionally limited to one calendar, that hides the event, gives it a short name or turns it into the broom icon. The first match wins. Rules apply when the frame is built, never to holidays.

`BuildCalendarAction` feeds the stored events, holidays and birthdays to `CombineCalendarEntriesAction` and `LayOutCalendarAction`:

* Six weeks from the Monday of this week, local days in the schedule's timezone.
* A day has three lines; a bar or an empty bar track counts as a line. When the lines do not fit, it shows one less and "+N".
* All day events of several days are bars in two tracks per week row: the earliest first, then the longest. A bar crossing a row keeps flat ends and repeats its label. A third overlapping bar becomes ordinary lines.
* Other entries: holidays, all day events, timed events by start time, ties in the order of `config.yaml`. A timed event that ends at midnight does not touch the next day.
* The same title (after the rules, without emoji, ignoring case) shows once: all day before timed, longer before shorter, then the legend order. Then all day events of one legend entry with the same title on following days join into one bar.
* A bar label may run over every day of its bar in that row. Titles are never shortened in PHP; the stylesheet cuts them. Emoji are left out because the fonts cannot draw them.

## 7. Widgets

Each widget is one class in `App\Frame\Widgets\Providers`. It receives a `WidgetContext` (the local moment, the weather, the battery voltage, the groceries, the garbage; null when missing or too old) and returns a candidate with a score from 0 to 100, or a `NoWidget` with the reason in one English sentence. `GatherWidgetCandidatesAction` asks every provider; `ChooseBandAction` picks the band.

* **Scores.** Urgent 80 to 100, relevant 40 to 79, filler below 40.
* **Band.** Four columns. Weer is always first, Batterij takes the last column when it applies, the highest totals fill the rest.
* **Stability.** A widget the previous device frame showed gets 5 extra points (not the pinned ones). Among equal totals the shown widget wins, then the earlier one in the column order.
* **Order.** Columns follow the fixed order of `WidgetKind`, not the score: Weer, Waarschuwing, Regen, Wind, Afval, Morgen, Zonkracht, Jarig, Boodschappen, Vanavond, Lucht, Pollen, Zon, Maan, Daglicht, Batterij.
* **Fillers.** Zon, Maan and Daglicht always answer, so the band is never empty.
* **Empty values.** Without weather Weer shows a dash and the cloud icon and the other weather widgets disappear.
* **Snapshot.** A device frame stores every candidate with score, bonus and whether it was shown, so the next frame knows the previous band and the time travel page can explain it.

| Widget | Appears when | Score |
|---|---|---|
| Weer | Always, column one | Pinned |
| Batterij | Below `battery.widget_below_mv` (3500 mV, a placeholder until milestone 10) | Pinned |
| Waarschuwing | A KMI warning, code geel or higher, now or within 24 hours | Geel 95, oranje 98, rood 100 |
| Afval | From `garbage.days_before` (1) days before a collection, never on the day itself | 80, 90 from `garbage.evening_from_hour` (18:00) |
| Regen | At least 0.1 mm per hour on the radar in the next 2 hours | 80 plus 3 per mm per hour, at most 89 |
| Wind | The strongest wind now or in 6 hours from 5 Beaufort | 50 plus 6 per Beaufort above, at most 79 |
| Morgen | From 17:00 | 45, or 60 with rain, heat, frost, snow or wind tomorrow |
| Zonkracht | The highest UV index of the rest of today from 6 | 50 plus 5 per step, at most 79 |
| Jarig | A birthday in the list | 70 |
| Boodschappen | From `groceries.minimum` (1) to `groceries.maximum` (15) open items | 65 falling to 40 |
| Vanavond | Never: not connected | |
| Lucht | European index from 61 | 50 plus 1 per 2 points, at most 79 |
| Pollen | A plant of `weather.pollen` at hoog or higher | Hoog 55, zeer hoog 65 |
| Maan | Always | Full and new moon 35, a quarter 20, otherwise 10 |
| Daglicht | Always | 15 plus 2 per day closer than 10 days to a solstice |
| Zon | Always | 25 |

A warning always outranks rain: the highest rain score plus the bonus (94) stays under code geel. A short grocery list scores higher than a long one: a long list means the trip is planned, a short one holds what the shop did not have.

Some texts: Waarschuwing says the code and when ("wind vanaf 16 u"); Regen shows 12 bars of 10 minutes on a log scale; Boodschappen shows up to three names, one line each, all shrunk to the size the widest needs down to 18 pixels (`fitNames` in `components/frame/page.blade.php`), and four or more as a count; the Chrome of the frame has no Dutch hyphenation. Zonkracht, Lucht and Pollen colour their icon by `WidgetAccent`. Zon draws its arc pixel by pixel (`SunArc`).

`App\Astronomy\Sun` uses the NOAA algorithm and `Moon` Meeus chapter 49. Against timeanddate.com for Brussels they agree to the minute; PHP's `date_sun_info()` differs by a minute on 471 of 730 days, so our own calculation stays.

## 8. Date cards

* **One card per day.** The first device render of a local day chooses the card and stores it (`date_cards`, `KeepDateCardAction`), with the forecast of that render. Later renders that day show the stored card, so it never changes during the day. The time travel page shows a stored card or what the rules give, and never stores one.
* **One place.** `App\Frame\DateCards\Decoration` lists every card in priority order, and `Decoration::appliesOn()` holds the rule of each card in one `match`. `ChooseDateCardAction` takes the first card that applies and is not in `date_cards.off`; family birthdays and the wedding day it checks itself.
* **Every card is one day**, except the Christmas steps (7 to 30 December) and New Year (31 December and 1 January).
* **Calculated days.** Easter from `easter_days()` (the calendar extension), the solstices as the local days in Belgium for 2026 to 2048, the clock change from the timezone.

| Card | When |
|---|---|
| Verjaardag in huis | a birthday with `family: true` |
| Trouwdag | `wedding_day` |
| Kerstavond, Sinterklaas, Nieuwjaar, Driekoningen, Valentijn, 1 mei, 21 juli, Wapenstilstand | 24 Dec, 6 Dec, 31 Dec and 1 Jan, 6 Jan, 14 Feb, 1 May, 21 Jul, 11 Nov |
| Moederdag, Vaderdag | second Sunday of May and 15 August; second Sunday of June |
| Eerste schooldag | the first weekday from 1 September |
| Ronde van Vlaanderen, Parijs-Roubaix | first Sunday of April; one week later |
| Pasen, Carnaval | Easter Sunday; 49 days before |
| Halloween | 31 October |
| Kortste dag, Langste dag | the December and June solstice |
| Pi-dag, 1 april, 4 mei, Vrijdag de 13e | 14 Mar, 1 Apr, 4 May, every Friday the 13th |
| Uur verzetten | the day the clock moves |
| Kerst stap 7 down to 1 | 25 to 30, 22 to 23, 19 to 21, 16 to 18, 13 to 15, 10 to 12, 7 to 9 December |
| Sneeuw of vorst | snow, or a maximum below 0, November to March |
| Zware regen, Regendag, Lichte regen | from 20, 10 and 5 mm |
| Herfstwind | from 6 Beaufort, September to November |
| Warme dag | above 25 degrees, May to September |
| Gewone dag | every other day |

The weather thresholds live in `date_cards.weather` of `config.yaml`. `WeatherReport::dayWeather()` gives the rules maximum, rain, snow (a snowy condition counts as 1 cm) and wind.

**Drawings.** Each card is 192 pixels high. An ordinary day is black with weekday, number and month centred; a special day has the text on the left and one drawing on the right. Each drawing is a class in `App\Frame\DateCards\Drawings` that paints a 196 by 196 canvas with circles, polygons, rings and lines in the six inks or the named mixes, deciding every pixel in PHP. A drawing names the days and months it can fall on (`days()`, `months()`), and `DecorationTest` checks it keeps 6 pixels from the widest text among them.

## 9. Photos

* **Albums.** iCloud shared albums with a public link, listed under `photos.albums`. Anyone with a link sees the album, so links live only in `config.yaml` on the NAS: never in the repository, a log, the database or a page. Folders and rows hold a hash of the link (`AlbumLink::key()`).
* **The service.** `App\Photos\ICloudSharedAlbum` reads an album the way its web page does (CloudKit web services, no sign in, not an official API). It resolves the link to a partition and an anonymous token, lists `CPLAsset` and `CPLMaster` records page by page, and takes the medium JPEG (2048 pixels, upright, so no HEIC support is needed). The master record name is the checksum of the original, so the same picture in two albums shows once.
* **Sync.** `php artisan sync-photos` (nightly at 04:30, `SyncPhotosAction`) downloads new photos to `photos/<key>/<asset>.jpg`, downloads a changed photo again (it loses its faces), and deletes photos that left the album. A failing or empty listing changes nothing. When `config.yaml` is valid, albums no longer in it are deleted.
* **Faces.** The MediaPipe face detector runs in the Chrome container: Chrome opens `/face-detection`, which loads `@mediapipe/tasks-vision` from `public/mediapipe/tasks-vision` (a link into `node_modules`) and the full range model `public/mediapipe/blaze_face_full_range.tflite`. It runs on the whole photo and on overlapping tiles, keeps faces scoring 0.5 or more, and stores relative boxes on the photo row (`photos.faces`). `sync-photos` searches new photos; `php artisan detect-faces` does it by hand. The faces of the sample photos are in `server/resources/scenarios/photos/faces.json`. A render never detects; it reads the stored faces. On the 7 real photos 11 of 13 faces were found, at under a second per photo on a Mac.
* **Crop** (`App\Photos\Crop\PhotoCropper`). The photo area is 1200 pixels wide and about 690 high; the band covers its bottom 106 pixels. The crop is always the largest window of that shape (no zoom). Faces under 3 percent of the short side do not count; the main faces get a head box and must all sit above the band, with 40 percent of the free height above them. Without faces the window sits at 35 percent from the top. A photo is skipped when its main faces do not fit together, when a face is larger than the area, or when it would be enlarged more than 1.25 times.
* **Choice** (`ChooseFramePhotoAction`). The usable photos (not hidden, not skipped; else the sample photos) are shown in rounds: every round shows each photo once in an order shuffled with the round number as seed, so a slot always gives the same photo and the time travel page shows what the panel showed. A button press shows another photo, seeded by its moment.
* **Photo page.** `/preview/photos` shows every photo with its faces, its crop, why it is skipped, and a "never show" button that sets `hidden` on the photo row.

## 10. The data folder and `config.yaml`

One folder holds everything that must survive a new image: `FAMILIEFRAME_DATA_PATH` (`/data` in the container, `server/storage/app/data` in development). Every path derives from it.

* `config.yaml` and `config.last-valid.yaml`, the last version that passed the checks.
* `database.sqlite`: events, contact birthdays, the device and its log, the date cards, the photos with their faces and hidden flag, and the cache with the locks shared by the web server and the scheduler.
* `photos/`: the local copy of the albums. Before the first sync the frame shows the sample photos in `server/resources/scenarios/photos/`.
* `frames/`: renders, snapshots and `photo-cache/`.

`php artisan prepare-data-disk` creates what is missing (folders, the SQLite file, the migrations, an example `config.yaml`) and runs at every start of the container. Passwords and tokens go in the environment, never in `config.yaml`.

**Loading.** FrankenPHP runs in classic mode, so every request and command boots Laravel and `AppServiceProvider` applies `config.yaml` each time; an edit applies to the next request without a restart. `ApplyConfigFileAction::rules()` is one Laravel validation array with every accepted key; a key fills `config('frame.<key>')`, and the default in `config/frame.php` applies to a key the file leaves out. An unknown key is a warning on the preview pages, not an error. An invalid file falls back to `config.last-valid.yaml`, else to the defaults, with a red banner on every preview page.

**Cleanup.** Nightly at 03:30 `prune-data-disk` deletes device frame day folders and unused cached photos older than `frame.keep_weeks` (4) weeks, and `model:prune` the old device log rows.

**Status.** `/preview` shows the version (`FAMILIEFRAME_VERSION`), the data folder, whether `config.yaml` is valid, the schedule, the last device request, the last failed render, then per calendar, Home Assistant source, contacts account and album the last success and the last error. Never a token, a link or a name.

## 11. Preview and testing

* **Pages.** Status, Time travel, Photos, the device log and Config. `/snapshots/<folder>` is the page Chrome renders.
* **Config** (`/preview/config`). The state of `config.yaml` with the full list of ignored keys, the file as it is on disk, the value in effect of every key (from the file or the default, `ListConfigValuesAction`), then how the file works and every key it accepts. The codes of album links are masked everywhere (`AlbumLink::mask`), also in the error banner. The documentation is written in the view; a test fails when a key of `ApplyConfigFileAction::rules()` is not documented there, or the page documents a key the rules do not have. A list item rule (a key ending in `.*`) counts as part of its list.
* **Time travel** (`/preview/time-travel?date=2026-12-08&time=15:00`, seconds for a button press). The moments are the slots of the schedule and the stored button presses (`TimeTravelTimeline`); the arrow keys step between them, Shift with an arrow jumps to the next change (day, date card, band, photo, replayed or built), and the scroll position is kept. A week grid shows every slot of the week. A moment a device frame covered replays its snapshot, exactly what the panel showed; other moments are built from the stored events without weather, groceries or garbage, and never ask Home Assistant. The picture renders on its own address (`/preview/time-travel/frame`, one render at a time per moment), so the page shows at once; side by side it is scaled by the browser (`image-rendering: auto`, the calmest for a dithered picture), "Real size 1:1" shows it pixel for pixel. Next to it one sheet draws the band at 1:1 in the ink theme, in the colours of the ink picture (`AdaptInkColoursAction`), with the reason for each column, then the widgets that lost on score and those with nothing to show (`ExplainWidgetsAction`).
* **Scenarios.** The six design frames as fake data in `server/tests/Fixtures/scenarios/`, for the tests and the picture check.
* **A wake by hand.** `docs/TESSERAE.md` section 12 has the curl lines.
* **Ink bars.** `php artisan show-ink-bars` puts six ink bars on the panel at its next wake.
* **Tests** run on every change in GitHub Actions, which also builds the image.

## 12. Firmware

The board runs `dmellok/tesserae-device-firmware` (AGPL 3.0, ESP IDF), release v1.71.0, pinned. It lists our board and panel as verified and works the way the frame needs: deep sleep, a pull over plain HTTP, an ETag, a raw frame of 960,000 bytes, a Wi-Fi setup page and a low battery screen. `docs/PLAN.md` (milestone 9) says how to flash it. What it costs: two requests on an unchanged wake and three on a paint; a button press shows its frame about 90 seconds later; its 3300 mV battery gate is fixed; updates only come from their signed releases, which our server never offers; it releases often, so read the changelog before moving on.

## 13. Battery

**Budget (unverified).** A 3000 mAh cell gives about 2500 usable mAh, 28 mAh a day over 90 days. 17 repaints at 1 to 1.5 mAh cost 17 to 25 mAh; sleep at 100 microampere costs 2.4 mAh a day, at 1 milliampere 24. Hourly refresh reaches three months only below about 1.3 mAh per repaint and 200 microampere of sleep. Buy a cell with a protection circuit, check the connector and polarity against Seeed's documentation, and take the largest that fits.

**Finding out early.** Measure the sleep current with a multimeter on day 1 (bridged while awake). Test 1: three days of sleep. Test 2: three days of a repaint every 5 minutes, about seven weeks of use. Then choose between the three month target and the interval. Savings kept ready: a fixed network address, a two hour interval at midday, fewer photo changes.

**Low battery.** The Batterij widget appears below `battery.widget_below_mv` (`App\Device\Battery`, a placeholder until milestone 10). Below 3300 mV the firmware paints "Battery empty" and stops connecting until 3450 mV. The server sends no notifications; the owner sees a silent device in the device log.

## 14. Docker and deployment

* The NAS is a Synology DS920+ (Celeron J4125, 8 GB). `deploy/docker-compose.yml` has three services: `ink-web` and `ink-scheduler` (one Laravel image, the second runs `schedule:work`) and `chrome` (`chromedp/headless-shell`, pinned, `shm_size: 1gb`). There is no queue. `deploy/README.md` is the guide.
* **Image** (`docker/Dockerfile`, built from the repository root): FrankenPHP in classic mode, PHP 8.5 with GD, intl, pcntl and calendar, Composer packages without dev packages, Node with Puppeteer and no Chrome, and the MediaPipe npm package. Base images are pinned by digest. The caches are built when a container starts. FrankenPHP serves static files and PHP in one process; the Caddyfile does not compress, so the frame is never chunked.
* **Network.** Only `ink-web` publishes a port (`FAMILIEFRAME_PORT`, 8380). Chrome is `chrome:9222` and loads pages from `http://ink-web:8080`. Chrome refuses a DevTools `Host` header other than `localhost`, so `Chrome` resolves `CHROME_HOST` to an address first.
* **Concurrency.** A render keeps 2 to 3 requests busy (the waiting request, Chrome loading page and photo). `ink-web` runs 12 PHP threads. Browsershot waits up to 60 seconds per screenshot.
* **State.** All state is in the data folder; the cache store is the database, so both services share the locks. The containers run as `PUID:PGID`, never as root, in UTC; the app converts every moment to the schedule's timezone.
* **Build.** `.github/workflows/image.yml` builds for `linux/amd64` on every change and pushes `main` to `ghcr.io/rubenvanassche/ink` (`latest` and the short commit), a private package the NAS pulls with a `read:packages` token.

## 15. Open points

| Item | Resolved in |
|---|---|
| The palette measured on our own panel, and the mix levels after it | Milestone 9 |
| The Tesserae firmware on our board: first frame, colours, orientation, sharp text, text size | Milestone 9 |
| Their keys Key2 and Key3, and their battery reading on the EE02 | Milestone 9 |
| A render after a `204` under FrankenPHP on the NAS: the answer reaches the device before the render starts | Milestone 9 |
| No contact with other hosts in Local mode | Milestone 9, on the router |
| Sleep current, repaint cost, timer drift, the voltages of the Batterij widget | Milestones 9 and 10 |
| Battery connector, polarity, protection circuit | Before buying |
| Whether plain black shadows look better than `careful` on the panel, and whether faces look as red as in the preview | Milestone 9 |
| A real KMI warning (the keys of the `warnings` attribute and the levels) | The first warning |
| The UV index of KMI in summer, and Met.no against it | Spring 2027 |
| A real air quality index of 4 or 5, a real gust value | The first bad or windy day |
| The rain amounts of the three rain cards | Milestone 11 |
| A garbage collection moved after a holiday | The first holiday week |
| A photo added and removed in the real album, a video, an edited photo, a second album with the same picture | When it happens; the sync summary shows it |
| Face detection time on the NAS | The first `sync-photos` there |
| Whether iCloud ever throttles CardDAV with an app specific password | Watched on the status page |
