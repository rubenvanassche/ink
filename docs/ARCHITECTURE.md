# Architecture

This document records the decisions from the planning interview of 2 December 2026. Where it differs from `docs/BRIEF.md`, this document wins. The brief stays in the repository as background.

Everything marked **(unverified)** still needs a test. Section 17 lists each of those tests and the milestone that runs it.

## 1. Overview

A battery powered 13.3 inch Spectra 6 panel sits on the kitchen refrigerator. Once per hour it wakes, asks a Laravel server on the NAS for a finished picture, paints it and sleeps again. The server does all the work: it collects data, renders the frame in headless Chrome, converts it to the six inks and stores the result before the device asks for it.

```
calendars, weather, Home Assistant, photos
        |
        v
  data snapshot (stored per frame)
        |
        +--> photo layer: crop around faces, dither to six inks
        +--> interface layer: Chrome render, snap to pure inks
        |
        v
  combine, pack to 4 bits per pixel, store on the data disk
        |
        v
  GET /api/frame  (the device only downloads a file)
```

## 2. Where we overruled or changed the brief

| Brief | Decision | Why |
|---|---|---|
| An unchanged frame is skipped with ETag and 304, which saves energy | The ETag stays, but we expect no saving from it | The photo changes every hour, so every frame differs. The battery plan assumes 17 repaints per day. |
| Refresh every 1 to 2 hours | Every hour from 07:00 to 23:00, set in `config.yaml` | Ruben's choice. The interval can change later without new firmware. |
| Footer "Bijgewerkt wo 2 dec · 10:00" | "wo 2 dec · 15u", always with the date | Minutes do not matter. The date keeps the footer true when the frame gets stuck. |
| Render when the device asks | Render 5 minutes before each slot and store the file | The device must not wait with its radio on. Only a button press renders on request. |
| Dither the photo area, keep the rest pure | Two separate layers that are combined after conversion | The widget band overlaps the photo, so a split by area cannot work. |
| Screen colours for paper, grid, greys and purple | An ink theme that maps every design token to an ink or a fixed pattern | Dithered greys and thin lines turn into noise. Options are shown in milestone 1. |
| Battery widget below 10 percent | Three steps based on predicted days left and voltage (section 14) | Voltage says little about remaining charge, and 10 percent is too late. |
| On failure, retry after 30 minutes | Sleep one hour, no retry logic | A failed wake costs less than a repaint. Simple firmware is worth more. |
| Widgets "Aandoen" and "Vanavond" | "Aandoen" is removed from the catalogue, the scenarios and the code. "Vanavond" stays in the catalogue but is not connected. | "Aandoen" is not wanted. "Vanavond" waits for an app that is not ready. |
| "Regen" shows 9 hours | "Regen" shows 2 hours from Buienradar | Two hours is enough because the frame refreshes hourly. |
| Sinterklaas card from the arrival until 6 December | 6 December only | No yearly date list is needed. |
| Mother's Day in May or on 15 August | Both dates | Ruben's choice. |
| Race dates from a maintained list | First Sunday of April, Parijs Roubaix one week later, with an override per year | The rule is right most years. The override covers the exceptions. |
| Precedence by group | A priority number per card | The groups left out the fun cards and the Christmas steps. |
| Birthdays as a calendar | A list in `config.yaml` | The frame shows names like "Oma", which no calendar or contact list holds. |
| Garbage shown on Monday | The day before the collection day that Home Assistant reports | A moved collection after a public holiday then works too. |
| Calendar feeds as ICS links | CalDAV with an app-specific password, public ICS links as fallback | Shared calendars work and nothing becomes public. |
| Firmware starter | Needs fixes before it compiles (section 13) | It calls a constructor that the library does not have. |

## 3. Repository layout

* `server/`: the Laravel application.
* `firmware/`: one PlatformIO project with two programs, the real firmware and a test pattern.
* `design/`: reference only, never edited.
* `docs/`: the brief, this document and the plan.
* `deploy/`: an example compose file and an example `config.yaml`.
* `.github/workflows/`: server tests, the image build and the firmware compile.

## 4. Device and server contract

The device sends `GET <FRAME_URL>` over plain HTTP. The endpoint has no authentication and must only be reachable on the home network. The same holds for the preview pages.

### Request headers

| Header | Meaning |
|---|---|
| `If-None-Match` | ETag of the frame on the panel, if any |
| `X-Device-Id` | Identifier of the chip, so a second frame needs no contract change |
| `X-Firmware` | Firmware version |
| `X-Wake-Reason` | `timer`, `button` or `power` |
| `X-Battery-Mv` | Battery voltage in millivolts, measured before the radio starts |
| `X-Rssi` | Wi-Fi signal strength of this connection |
| `X-Wifi-Ms` | How long this Wi-Fi connect took |
| `X-Reset-Reason` | Why the chip started, which reveals a brownout |
| `X-Prev-Awake-Ms` | Total awake time of the previous wake |
| `X-Prev-Result` | Result of the previous wake: `ok`, `unchanged`, `wifi_failed`, `http_failed`, `paint_failed` or `low_battery` |
| `X-Failed-Wakes` | Number of failed wakes since the last successful request |

The device cannot know the length of the current wake while it is still awake, so it reports the previous one. Laravel writes every request to a device log. That log is the error log and the source for the battery page.

### Response

* `200` with a body of exactly 960,000 bytes, no compression, no chunked encoding, `Content-Length` required.
* `304` with no body when `If-None-Match` matches.
* `503` when no frame exists yet. The device then sleeps one hour.
* `ETag`: a hash of the frame bytes.
* `X-Sleep-Seconds`: how long to sleep. The firmware limits it to between 60 seconds and 24 hours.

### Frame body

1200 by 1600 pixels, row by row from the top, 4 bits per pixel, two pixels per byte, left pixel in the high bits. The codes match `TFT_EPD_*` in Seeed_GFX2:

| Ink | Code |
|---|---|
| white | `0x0` |
| black | `0xF` |
| red | `0x6` |
| yellow | `0xB` |
| blue | `0xD` |
| green | `0x2` |

The library treats 1200 by 1600 portrait as the normal orientation of the panel, so the frame needs no rotation. The codes, the bit order and the orientation are checked with the test pattern **(unverified)**.

## 5. Schedule and sleep time

* `config.yaml` holds the timezone, the first hour, the last hour and the interval. The start values are `Europe/Brussels`, 07:00, 23:00 and one hour.
* The server calculates in local time, so summer and winter time need no special handling.
* A scheduled command renders the frame for a slot 5 minutes before that slot.
* `X-Sleep-Seconds` is the number of seconds from the request to the next slot. The server calculates it on every request, so timing errors do not add up. After the last slot of the day it is the time until the first slot of the next day.
* The device has no clock. Its sleep timer can be off by up to a few percent, probably under 1 percent. We build no correction. The server logs the sleep it asked for and the sleep it got, so the real drift is known after one week.
* A device that arrives before its frame is ready gets a frame that is rendered at that moment.
* A button press always renders at that moment, at night too. It shows the current date, the current hour and a new photo. The sleep time afterwards runs until the next slot.
* If the next slot is less than 15 minutes away after a button press, the server skips that slot, so the panel does not repaint twice in a row.

## 6. Rendering pipeline

1. **Snapshot.** The server collects all input for one frame (events, weather, widget values, chosen photo, date card) into one data object and stores it as JSON. Rendering reads only the snapshot. This makes every frame repeatable and makes replay possible.
2. **Interface layer.** Browsershot asks a separate Chrome container to render the Blade view at 1200 by 1600 with a transparent background. Chrome loads the page and the fonts from the application over the compose network. Chrome is needed because the design relies on grid layout, `clip-path` and variable fonts.
3. **Snap to inks.** Every pixel of the interface layer goes to the nearest ink without dithering. Half transparent edge pixels become fully visible or fully transparent. Text edges lose their smoothing, which is correct for this panel.
4. **Photo layer.** Imagick decodes and crops the photo (section 9). The server raises contrast and saturation, then dithers with Floyd Steinberg error diffusion. Colour distances are measured in Oklab, a colour space that matches how the eye sees differences.
5. **Combine and pack.** The interface layer goes on top of the photo layer. The result is packed to 4 bits per pixel and hashed for the ETag.
6. **Store.** The data disk gets the packed frame, a PNG in simulated ink colours, a PNG in screen colours and the snapshot.

The dithering is written in plain PHP. A frame may take a few seconds because it is rendered ahead of time.

The catalogue page has no fixed height. Chrome takes a full page screenshot of it, and the preview sizes its viewer from the rendered picture, so new cards and widgets never fall off the bottom. For that screenshot Chrome first makes its window as tall as the page: the mix tiles are fixed backgrounds, so they sit on whole pixels from the page origin, and Chrome does not paint fixed backgrounds below the window.

Three things keep rendering fast. The dithered photo layer is cached on the frames disk (`photo-cache/`), keyed by a hash of the photo contents, the target size, the palette and dither settings and the dither code, so only a changed input dithers again. A caller asks only for the files it needs: the device endpoint (milestone 2) will need only `frame.bin`, the options page only the adapted ink pictures, and skipping the screen render saves a Chrome call. `php artisan render-frames` renders 6 items at the same time, each in its own process. When several renders share Chrome, a transparent screenshot now and then comes back with a white background, so the server takes a transparent screenshot again when it has no transparent pixel.

### Text on the coarse grid

Headless Chrome on Linux already draws text at whole pixel positions, because its default hinting is `full` at device scale factor 1. Keep the Chrome container on its default font flags. `--font-render-hinting=none|slight|medium` and, despite its name, `--disable-font-subpixel-positioning` switch to quarter pixel positions, so the same letter comes out differently from place to place. Fonts are not fitted to the grid horizontally in any mode: our fonts carry no hinting instructions, and FreeType ignores horizontal instructions of hinted fonts too. Of the fontconfig settings only `antialias` reaches web fonts. Aliased text is thinner than smoothed text plus the stroke rule of the snap, and it also uses quarter pixel positions, so text stays smoothed and the snap decides. The ink theme sets weights so that stems are about 1.7 pixels wide, which the stroke rule turns into 2 pixels, and draws small Fraunces numbers at optical size 9 (`frame.css`, block "Ink theme text tuning").

### Palette

The palette is a config file with the measured colour of each ink. It starts with published measurements of Spectra 6 panels **(unverified)**. When the board arrives we show a colour chart on the panel, photograph it and correct the values. The ink preview uses the same palette, so the preview shows dull inks and not ideal screen colours.

### Ink theme

The design tokens stay in one place. Each token maps to an ink or to a fixed pattern. Where a token cannot be shown as designed, the ink theme chose one way, partly through options on the preview site:

| Element | Problem | Choice |
|---|---|---|
| Paper `#F4F2ED` | Not an ink | White ink |
| Grid lines `#CFC9BD` | Dither into noise | Option: thin black line (default), dotted black line, no line |
| Weekend tint `#ECE8DF` | Dither into noise | Option: a denser dot pattern (default), a sparse one, no tint, or a marked header only. Text, numbers and events on a dotted cell get a small white backing |
| Past day numbers `#A6A096` | Nearer to white than to black | Option: a fine black and white pattern (default), outlined numbers, smaller black numbers |
| Birthday text `#6B665E` | Small grey text | Option: black (default), or a fine pattern for the icon only |
| Tweelingenstraat purple `#9A45D6` | No purple ink | Yellow with a black outline and black bar text |
| Rain bars at 45 percent opacity | Not an ink | Blue bars, the low bars in the light blue mix |
| Colours of the widget accents | No orange ink | Fixed ink theme colours, see below |

The warning triangle takes the colour of the KMI code: yellow, red, and code oranje as the light orange mix (a fixed 4 by 4 tile of red and yellow, config `inks.mixes`), so it differs clearly from code rood. One colour means one severity on the whole frame: UV, air quality and pollen colour their icon with green, yellow, orange, red and violet from mild to extreme, and the warnings use the same yellow, orange and red for code geel, oranje and rood (section 10). The text stays black. The rain bars are blue, the low bars the light blue mix. Garbage widgets stay black. A mix only works for filled shapes of about 4 pixels or wider, never for text or thin lines, so the calendar colours stay pure inks. These values live in `frame.css`; an earlier `scheme` option to switch them is gone.

Chrome sometimes draws a pattern tile in a cell with a subpixel offset and smooths it, which turns dots into dashes. The ink theme sets `image-rendering: pixelated` on the page (not on the photo), which keeps every tile on whole pixels.

Dark red, dark blue and dark green of the calendars map directly to the red, blue and green inks.

### Layout bugs in the design that the port fixes

* "handschoenen" ran past the widget border in the snow frame of the design (the "Aandoen" widget, now removed). Widget text gets a fit rule: the font shrinks in steps until the text fits, then the text is cut.
* The band ends at 1148 pixels and the calendar at 1156 pixels, because the band has 44 pixels of padding on the left and 52 on the right. The port aligns them.
* The weekday header has 8 pixels of padding on the whole row, so its columns are narrower than the calendar columns and drift up to 7 pixels to the left. The port pads each header cell instead. Today's number box moves left by its own padding, so the digit lines up with the header and the other day numbers and the box edge lines up with the cell edge. This applies to both themes.
* The broom icon sits at the far right of its cell and reads as part of the next day. Milestone 1 shows a position next to the day number.

## 7. Data sources and caching

| Data | Source | Refresh | When the source fails |
|---|---|---|---|
| Calendars | iCloud over CalDAV from Ruben's account, with an app-specific password. Shared calendars are read through the same account **(unverified)**. Fallback: public ICS links. | Every 15 minutes | Keep the last good copy |
| Public holidays | `spatie/holidays` for Belgium | Calculated | Not applicable |
| Birthdays | List in `config.yaml` | On config change | Not applicable |
| Forecast, wind, UV index | Open-Meteo | Before each render | Use the copy while it is under 3 hours old, then show empty values |
| Air quality and pollen | Open-Meteo air quality service | Before each render | Widget disappears |
| Rain in the next 2 hours | Buienradar rain endpoint **(unverified)** | Before each render | Widget disappears |
| Weather warnings | MeteoAlarm feed for Belgium **(unverified)**, or Home Assistant | Before each render | Widget disappears |
| Sun, moon, daylight | Calculated on the server | Calculated | Not applicable |
| Groceries (Bring!) | Home Assistant | Before each render | Widget disappears |
| Garbage collection | Home Assistant | Daily | Widget disappears |
| Photos | `photos/` on the data disk | Scanned daily | Keep the known list |

* Events are stored in SQLite. `sabre/vobject` expands repeating events, including exceptions and time zones.
* The source type is set per calendar in `config.yaml`, so CalDAV and ICS links can exist side by side.
* The server reads Home Assistant through its API with a long-lived access token. The entity names are looked up in the Home Assistant milestone.
* Open-Meteo is the only forecast source at the start. Buienradar is used for the rain widget only.

### Event rules

`config.yaml` holds a list of rules that match event titles by regular expression. Each rule can do one of three things:

* hide the event (garbage collection, which is a widget),
* give it a short name ("Ouderschapsverlof"),
* turn it into an icon in the day cell ("poets" becomes the broom).

### Calendar layout rules

* All-day events first, then by start time. No hours are shown.
* A day shows at most three lines. With more events it shows two events and "+2".
* All-day events of several days run as one bar across the days, in two bar tracks.
* School holidays are normal events in a family calendar.
* Six weeks stay, starting on the Monday of the current week. The frame is read from close by. A five week variant is only built if the real panel shows that the text is too small.

## 8. The data disk and `config.yaml`

One mounted folder holds everything that must survive a new image:

* `config.yaml`: timezone, schedule, location, calendars and colours, event rules, birthdays, personal dates, date card overrides, widget thresholds, battery thresholds.
* `database.sqlite`: events, source caches, the device log, photo data.
* `photos/`: the photo collection.
* `frames/`: rendered frames, previews and snapshots, kept for a few weeks.

Passwords and tokens are not in `config.yaml`. They go in the environment of the compose file. When `config.yaml` has an error, the server keeps the last valid version and shows the error on the preview page.

## 9. Photos

* Ruben copies photos into `photos/`. The photos show people, not landscapes.
* **Face detection** runs once per photo and stores the face positions in SQLite. Nothing leaves the NAS. The first choice is the MediaPipe face detector inside the Chrome container **(unverified)**. The fallback is a small Python container with the same library.
* **Crop.** The photo area is about 1200 by 690 pixels and the band covers its bottom 106 pixels. The crop is the window that contains all faces and keeps them above the band. Without faces, the crop is centred and shifted slightly up.
* **Portrait photos** are used when all faces fit in the window and skipped otherwise. The preview page lists skipped photos with the reason.
* **Choice.** Random, and every photo is shown once before any photo repeats.
* The preview page has a "never show this photo" button.
* The image supports HEIC.
* Not built now: a rule that skips photos with small faces, a link to an iCloud shared album, a choice by season or year.

Faces are the hardest subject for six inks, because skin tones are mixed from red, yellow, white and black dots. Milestone 1 therefore tests with freely licensed photos of people from the internet.

## 10. Widgets

Each widget is one class with one method. It receives the moment and the snapshot data. It returns nothing, or a score from 0 to 100 plus the values to show.

* **Score ranges.** Urgent is 80 to 100. Relevant is 40 to 79. Filler is below 40.
* **Band.** Weather is always in column one. The three highest scores fill the other columns.
* **Stability.** A widget that was in the previous frame gets 5 extra points.
* **Order.** The columns follow a fixed list, not the score, so a widget does not jump between columns.
* **Fillers.** Sun, moon and daylight always return something at a low score, so the band is never empty.
* **Empty values.** Every widget renders without data. Weather shows a dash. The other widgets disappear. The time travel page and a failed source use the same behaviour.
* **Thresholds** live in `config.yaml`. Scoring logic lives in code with tests.

| Widget | Appears when | Range |
|---|---|---|
| Weer | Always, column one | Pinned |
| Batterij | From battery step 1 (section 14), last column | Pinned |
| Waarschuwing | Code yellow or higher | Urgent |
| Afval (PMD, papier) | The day before collection. Start hour and urgent hour are configurable. Urgent all day by default. | Urgent |
| Regen | Rain in the next 2 hours | Urgent |
| Wind | From 5 Beaufort | Relevant |
| Zonkracht | UV index from 6 (the bound becomes a value in `config.yaml`) | Relevant |
| Morgen | From 17:00 | Relevant |
| Jarig | On the birthday of anyone in the list | Relevant |
| Boodschappen | The item count is between the configured minimum and maximum (start: 1 to 3). Up to three items by name, more as a count. | Relevant |
| Luchtkwaliteit | Bad days only (the bound becomes a value in `config.yaml`) | Relevant |
| Pollen | In season, only when high | Relevant |
| Maan | Higher score at full and new moon | Filler |
| Daglicht | Higher score around the shortest and longest day | Filler |
| Zon | Always | Filler |

**Zonkracht** shows the UV index as a black number. The lenses of the sunglasses icon carry the colour of the usual UV scale: green for 1 to 2, yellow for 3 to 5 (with the black frame of the glasses around it), orange for 6 to 7 (the light orange mix), red for 8 to 10 and violet for 11 and more (the violet mix of red and blue). `WidgetAccent::fromUvIndex()` holds this mapping. The widget appears from 6 today, but the colours cover the whole scale, so a lower bound in `config.yaml` needs no other change. The widget has no sub line.

**Zon** draws a dotted arc over a horizon line, with sunrise and sunset below. `App\Frame\Widgets\SunArc` decides every pixel at the rendered size of 170 by 56: dots of 4 by 4 pixels without corners at even steps along the arc, and a yellow sun with a black ring whose centre lies on the arc at the share of the day that has passed (on the left end of the arc at sunrise, on the top at solar noon, on the right end at sunset). The dots next to the sun leave a small clear ring. Before sunrise and after sunset the widget shows no sun, because a sun on the end of the arc would look like sunrise or sunset itself.

**Luchtkwaliteit** colours the body of the mask icon by the European Air Quality Index of Open-Meteo: green up to 20 (good), yellow up to 60 (fair and moderate), orange up to 80 (poor), red up to 100 (very poor) and violet above (extremely poor). The outline and the two inner lines stay black. `WidgetAccent::fromAirQualityIndex()` holds the mapping. The widget appears on bad days only, and that bound also becomes a value in `config.yaml`.

**Pollen** colours the filled flower head of its icon by the level the widget names: laag green, matig yellow, hoog orange, zeer hoog red (`WidgetAccent::fromPollenLevel()`). The thresholds per plant come with the real pollen data in milestone 6.

**Afval**, **Jarig** and **Batterij** have no sub line: the title and the value say enough.

The grocery range exists for a reason. A long list means the shopping trip is already planned. One to three items means things that were not found in the shop, and that is when the frame should remind the family.

No calendar based widgets exist, with birthdays as the only exception. This rule from the brief stands.

## 11. Date cards

* The server picks **one card per day** at the first render of the day and keeps it. Weather cards use the forecast of that morning for the whole day.
* **Rule types:** fixed date, date range, "nth weekday of the month", days relative to Easter, a list of dates per year, a family birthday, a weather condition. Easter and the clock change are calculated.
* **Precedence.** Every card has a priority number. The default numbers follow one rule: a family birthday wins, then one day cards, then periods, then weather, then the plain card. One exception: a holiday beats "Uur verzetten". Easter and the clock change both fall on 28 March 2027, and Easter wins.
* **Personal dates** (wedding day, family birthdays) live in `config.yaml`. A birthday has a family flag. Only family members get the birthday date card.

Changes to the rules in the brief:

| Card | Rule |
|---|---|
| Sinterklaas | 6 December only |
| Christmas steps | Start on 7 December, as in the brief |
| Ronde van Vlaanderen | First Sunday of April, override per year in `config.yaml` |
| Parijs Roubaix | One week after the Ronde, override per year in `config.yaml` |
| Moederdag | The second Sunday of May and 15 August |
| Eerste schooldag | The first weekday on or after 1 September |
| Carnaval | Calculated from Easter, override in `config.yaml` |

Weather thresholds live in `config.yaml`. Start values: snow or frost when snow is forecast or the maximum stays under 0 degrees, rain from 5 mm in the day (three levels, below), warm above 25 degrees, autumn wind from 6 Beaufort between September and November.

Rain has three cards, chosen by the amount forecast for the day (start values): `regendag-licht` from 5 to 10 mm, `regendag` from 10 to 20 mm, `regendag-zwaar` from 20 mm. They are black cards with rain only: the same four drops in a loose zigzag down the right column, with air between them. The level shows in the size of the drops, not in their number. Light rain has small white drops (14 pixels high), rain bigger white drops (24 pixels), heavy rain the biggest drops (36 pixels) in solid blue with a white edge and a small white shine, so the blue reads on black. A small blue drop would disappear on black, so the two lighter levels stay white.

### Layout and drawings

* **One height.** Every card is 192 pixels high, ordinary or special, so the card never changes the height of the band. A widget that needs more makes the whole band taller, the card included.
* **Ordinary day.** A black card with the weekday, the day number at 112 pixels and the month, centred.
* **Special day.** The same black card (red for 1 mei and Valentijn, the flag for 21 juli) with the text on the left at the same sizes (month 24 pixels) and one drawing on the right. The drawing never comes closer than 6 pixels to the text, nor to a card edge unless it runs off that edge on purpose (snow on the ground, a hill, the flag, the brim of the 1 mei helmet). Each drawing names the days and months it can fall on, and keeps clear of the widest weekday, day number and month among them (`App\Frame\DateCards\CardText` holds the measured text boxes). A wide number such as 28 leaves a narrow, tall space; 1 mei leaves almost the whole card.
* **Christmas** grows one tree on the right: a small tree from 7 December, a larger one, full size, the first baubles, all baubles, the star, then lights and presents on kerstavond and snow from 25 to 30 December. The tree is light green (a mix of yellow and green) with solid green shadows under the tiers and white snow on the branch tips, because solid green hardly shows on black.
* **How drawings are made.** Each drawing is a PHP class in `App\Frame\DateCards\Drawings` that paints a canvas of 196 by 196 pixels with circles, polygons, lines and hand placed pixels. A pixel belongs to a shape when its centre lies inside it, so every pixel is decided in PHP and nothing is left to anti aliasing. Paints are the six inks or mixes from `inks.mixes`. The ink theme gets the six inks pixel by pixel (a mix becomes its tile), the screen theme gets flat colours (a mix shows its target colour). The output is the same for the same input, and tests check that for every drawing, together with the distance to the text.
* **Review.** `/preview/date-cards` shows every card; `php artisan render-date-cards` renders it and writes the review sheet.

## 12. Preview and testing without hardware

* **Frame page.** Shows a frame in screen colours and in simulated ink colours, next to the design image where one exists.
* **Time travel page.** Pick a date and an hour and see the frame. For the past, the stored snapshot is replayed, so the page shows exactly what the panel showed. For the future, the calendar is real and sources without data show empty values.
* **Year page.** Shows the date card for every day of a year.
* **Scenarios.** Named sets of fake data. The six design frames are the first six. Others cover heavy rain, heat, a warning, a low battery and a short grocery list.
* **Device log and battery page.** Requests, errors, voltage, awake time and predicted days left.
* **Device simulator.** A console command sends the same request as the firmware, checks the headers and the 960,000 bytes, and turns the frame back into a picture.
* **Tests** cover frame packing, the schedule and sleep time, widget scoring, date card precedence, calendar layout (bars, overflow, event rules) and the contract.
* **GitHub Actions** runs the server tests and compiles both firmware programs on every change.

## 13. Firmware

Ruben has never written firmware, so this section explains the terms.

* **Deep sleep** switches off the processor and the radio. Every wake starts the program again from the top. Only a small memory area stays powered, the **RTC memory**. The firmware keeps the ETag, the Wi-Fi access point and channel, and the result of the previous wake there. Disconnecting the battery clears it, which only costs one full download.
* **PSRAM** is extra memory on the board. The 960,000 byte frame does not fit in normal memory, so it goes there.
* **Brownout** means the voltage dropped so far that the chip restarted. A weak battery under the load of the radio or a repaint causes it.

Decisions:

* The firmware stays thin: wake, measure the battery, connect, fetch, switch the radio off, paint, sleep.
* **The starter must be fixed.** The library starts with `display.begin<Board_XIAO_ePaper_EE02, Config_Seeed_ePaper_13inch3_Colorful_T133A01>()`. The starter passes a product value to a constructor that does not exist.
* The PlatformIO platform version and the library version are pinned, so a build today and a build next year give the same result.
* A 16 MB flash layout with room for two copies of the firmware is set from the start. This prepares updates over Wi-Fi.
* **Wi-Fi name, password and server address** are constants in `secrets.h`. The NAS has a fixed address and the network has a 2.4 GHz band, which is the only band the chip supports.
* **Updates** go over USB at first: connect the frame to the Mac and run one command. Updates over Wi-Fi are a later milestone.
* **Failures.** When Wi-Fi or the server fails, the device keeps the old picture, sleeps one hour and tries again. There is no retry logic and no error screen. The device reports the failure in the headers of its next request.
* **Button.** A press wakes the device and asks for a new frame. The internal pull-up resistor of the chip does not stay active in deep sleep on its own. The firmware must keep it active, or the board must have its own resistor **(unverified)**.
* **Pins.** The battery pin (GPIO1), its divider (1 to 2) and the button pin (GPIO2) come from community projects **(unverified)**. If the divider is always connected it drains the battery slowly, and that is checked too.
* **Test pattern program.** A second small program shows six colour bars, a corner marker and a bit order check. It settles the colour codes, the orientation and the pins before the real firmware runs.

## 14. Battery

### Budget **(unverified)**

* The planned battery is 3000 mAh. It is not bought yet. About 2500 mAh of that is usable, which gives about 28 mAh per day over 90 days.
* 17 repaints per day at 1 to 1.5 mAh each is 17 to 25 mAh per day.
* Sleep current comes on top: 100 microampere costs 2.4 mAh per day, 1 milliampere costs 24 mAh per day.
* Hourly refresh reaches three months only if a repaint costs under about 1.3 mAh and the board sleeps under about 200 microampere.

When buying the battery: pick a cell with a protection circuit, check the connector type and the polarity against Seeed's documentation **(unverified)**, and take the largest capacity that fits behind the frame. A bigger cell is the cheapest way to reach three months.

### How we find out early

1. **Sleep current with the multimeter (day 1).** The meter goes in line with the battery while the device sleeps. The meter must be bridged or set to a high range while the device is awake, because the radio draws hundreds of milliampere and a sensitive range would make the device restart.
2. **Test 1, sleep (3 days).** The device sleeps and wakes a few times per day. The voltage drop confirms the multimeter reading.
3. **Test 2, repaint cost (3 days).** The device repaints every 5 minutes. That is about 850 repaints, the same as seven weeks of normal use.
4. **Decision.** With both numbers we choose between the three month target and the interval. Ruben has not decided which one gives way.
5. **Test 3, real use.** The normal schedule, followed on the battery page.

Savings we keep ready, in order of effort: a fixed network address for the device, a two hour interval in the middle of the day, fewer photo changes so that quiet hours end in a 304.

### Low battery in three steps

1. **About two weeks before empty.** The server predicts the days left from the voltage history. The "Batterij" widget appears and Ruben gets a notification.
2. **At a low voltage.** The server sends one last frame with a large "Opladen" notice and a sleep time of 24 hours. The panel then shows why it stopped.
3. **Hard cutoff in the firmware.** Below a slightly lower voltage the device never repaints, also when the server cannot be reached. A repaint that loses power halfway leaves a damaged picture until the next repaint, and a cell that is drained too far can be damaged for good.

The voltages are set in `config.yaml` and in the firmware after the battery is chosen.

## 15. Notifications and monitoring

* The server sends a notification through Home Assistant in two cases: the device has not called in for three hours during the day, or the battery reaches step 1.
* Nothing monitors the server itself. Ruben notices when the NAS is down.

## 16. Docker and deployment

* The NAS is a Synology DS920+ with 8 GB of memory and an Intel processor. It runs headless Chrome without trouble.
* One compose file with three services: the web server, the scheduler (both from the same Laravel image) and Chrome. There is no queue. The scheduled commands do the work directly.
* The Laravel image contains Node for Browsershot but not Chrome. Browsershot connects to the Chrome container.
* SQLite and all other state live on the data disk (section 8).
* GitHub Actions builds the image and pushes it to the GitHub container registry. The NAS pulls it with `docker compose pull`. The repository is private, so the NAS needs a read token for the registry.

## 17. Unverified items and where they are resolved

| Item | Resolved in |
|---|---|
| The design on six inks, including faces | Milestone 1 |
| Starting palette values | Milestone 1, corrected in milestone 9 |
| The firmware compiles against the real library | Milestone 2 |
| Chrome runs well on the NAS | Milestone 3 |
| CalDAV shows the shared calendars | Milestone 4 |
| Buienradar endpoint, MeteoAlarm feed | Milestone 6 |
| Home Assistant entities for Bring! and garbage | Milestone 7 |
| MediaPipe runs in headless Chrome | Milestone 8 |
| Colour codes, bit order, orientation | Milestone 9 |
| Battery pin, divider, button pin, pull-up in deep sleep | Milestone 9 |
| Battery connector, polarity, protection circuit | Before buying the battery |
| Sleep current and repaint cost | Milestones 9 and 10 |
| Sleep timer drift | Milestone 10 |
| Text size at reading distance | Milestone 9 |
