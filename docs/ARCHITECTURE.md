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
| "Regen" shows 9 hours | "Regen" shows 2 hours from the KMI rain radar | Two hours is enough because the frame refreshes hourly. |
| Sinterklaas card from the arrival until 6 December | 6 December only | No yearly date list is needed. |
| Mother's Day in May or on 15 August | Both dates | Ruben's choice. |
| Race dates from a maintained list | First Sunday of April, Parijs Roubaix one week later, with an override per year | The rule is right most years. The override covers the exceptions. |
| Precedence by group | A priority number per card | The groups left out the fun cards and the Christmas steps. |
| Birthdays as a calendar | A list in `config.yaml` | The frame shows names like "Oma", which no calendar or contact list holds. |
| The contacts cannot be reached, so birthdays are typed into a list | The birthdays of two lists in the iCloud contacts ("Ink" for the cake, "Ink Gezin" for the people in the house), read over CardDAV with an app-specific password per account, next to the list in `config.yaml` | A read only test showed that iCloud's CardDAV server answers with basic authentication and a filter on `BDAY`, so the birthdays stay where the family already keeps them, and a second account (the partner's) is two lines in `.env`. The cost: an app-specific password gives full access to the iCloud account and cannot be limited to reading contacts, it lives in the environment of the NAS, a revoked password stops the sync (the last copy stays), and the names are first names unless `config.yaml` gives a label. |
| Garbage shown on Monday | The day before the collection day that Home Assistant reports, rising in the evening, never on the collection day itself (the owner wants to see what goes out the evening before); both values are in `config.yaml` | A moved collection after a public holiday then works too. |
| Calendar feeds as ICS links | The calendar entities of Home Assistant, read over its REST API (milestone 4). This replaces the earlier plan of CalDAV with an app-specific password and ICS links as fallback | One integration and one token instead of two. Home Assistant already handles iCloud, the shared calendars and repeating events. The cost: the calendar depends on Home Assistant, we get no calendar colours (they are set in `config.yaml`), and we only get what its API returns. |
| Weather from Open-Meteo, rain from Buienradar, warnings from MeteoAlarm | All weather from Home Assistant, through the community integration `irm_kmi` (KMI) and, for the UV index, the Met.no integration (milestone 6) | One source and one token, as for the calendars. KMI is the best forecast for Belgium, its warnings are the code geel, oranje and rood of the warning widget, its pollen levels and its rain radar come with it, and Home Assistant already knows the home location. The cost: the weather depends on Home Assistant and on a community integration that can change its entities and answers with any update (the source keeps every assumption in one class, section 7). Air quality came later through the same route: the owner added the OpenWeatherMap integration to Home Assistant (milestone 7), and its index feeds the "Lucht" widget. |
| Firmware starter | Rewritten in milestone 2 (section 13) | It compiles, but it sends only four of the headers, sleeps other times after a failure and reads the battery without switching the divider on. |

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
| `X-Failed-Wakes` | Number of wakes with `wifi_failed`, `http_failed` or `paint_failed` since the last wake with `ok`, `unchanged` or `low_battery`. A `low_battery` wake is not failed, because the server answered |

The device cannot know the length of the current wake while it is still awake, so it reports the previous one. Laravel writes every request to a device log (table `device_requests`). That log is the error log and the source for the battery page.

Header values the server reads:

* Numbers are plain integers in decimal (`X-Rssi` is negative, for example `-67`).
* `X-Wake-Reason` and `X-Prev-Result` take the values in the table. Case does not matter.
* `X-Reset-Reason` is a short lowercase word. The firmware sends `poweron`, `external`, `software`, `panic`, `watchdog`, `deepsleep`, `brownout` or `other`. The log marks every value that contains `brownout`.
* A header that is missing, too long (over 100 characters), not printable ASCII, not a number where a number is expected, out of range or not one of the known values is stored as null. The request is served as normal. A request without `X-Wake-Reason` counts as a timer wake.
* `X-Device-Id` separates devices in the log. The time since the previous request is counted per device id.

### Response

* `200` with a body of exactly 960,000 bytes, `Content-Type: application/octet-stream` and `Content-Length: 960000`. The server never compresses and never uses chunked encoding: it sends the frame as one fixed length body, which the PHP server, Laravel and a proxy pass on unchanged.
* `304` with no body when `If-None-Match` matches.
* `503` with an empty body when no frame can be produced (rendering failed, or a stored frame has the wrong length). It carries `X-Sleep-Seconds: 3600` and no `ETag`, so the device sleeps one hour, as after any other failure.
* `ETag`: the xxh128 hash of the 960,000 frame bytes, 32 lowercase hexadecimal characters in double quotes, so always 34 characters, for example `"3c4ccd1ea7a01c2276c7a389ce13957a"`. The firmware stores the header value exactly as received, quotes included, and sends it back unchanged in `If-None-Match`. The server also accepts the value without quotes and with a `W/` prefix. The same bytes always give the same ETag, also after a new render.
* `X-Sleep-Seconds`: how long to sleep, a whole number of seconds, on every response (`200`, `304` and `503`). The server never sends a value outside 60 seconds to 24 hours, and the firmware limits it to that range as well.
* No cookies. The endpoint lives in the `api` route group of Laravel, so no session starts.

The server answers at once when the frame of the slot was rendered ahead of time. A frame rendered on request (a button press, or a device that comes before the scheduled render) takes about 4 seconds on the development Mac, longer while a new photo is dithered for the first time. The firmware waits up to 60 seconds for the first byte of the answer (`HTTP_RESPONSE_TIMEOUT_MS` in `firmware/src/frame/config.h`). Once the body starts, a pause of more than 5 seconds counts as a broken download (`HTTP_BODY_STALL_MS`). The render time on the NAS is measured in milestone 3.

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

### The Tesserae protocol

The server also speaks the device API of the open source Tesserae firmware, so that firmware can run on our board without changes. `docs/TESSERAE.md` describes what it sends and expects (v1.71.0) and how we answer. In short:

* It pairs once: the device announces itself on `POST /api/v1/device/discover`, the owner runs `php artisan approve-device <id>`, and the next discover hands out a token. Only the SHA 256 hash of the token is stored. There are no pairing codes and no user accounts.
* A wake is `GET /api/v1/device/<id>/frame` (JSON with a download address), the download of the frame and `POST /api/v1/device/<id>/status`. The status answer carries the sleep time (`next_poll_s`).
* The frame is our stored `frame.bin`, translated byte by byte to their palette codes on every request. Same layout, other codes (`docs/TESSERAE.md` section 4).
* The frame request times out after 10 seconds, so the server never renders inside it. A frame that does not exist yet (a button press, an early device) gets a `204`, is rendered after the answer, and the status answer asks the device to come back in 60 seconds.
* The schedule and sleep rules of section 5 decide every value, including the 24 hours below the battery cutoff (from `battery_mv` in the status post) and the 15 minute rule after a button press.
* The answers never offer an update and never switch on their features that would keep the radio on.

Both protocols write to the same device log, with a `protocol` and an `endpoint` column. Reported fields that mean the same as a header of our contract use the same column; the rest goes into a JSON column.

## 5. Schedule and sleep time

* `config.yaml` holds the timezone, the first hour, the last hour and the interval. The start values are `Europe/Brussels`, 07:00, 23:00 and one hour, which gives 17 slots a day. `config.yaml` fills `config('frame.schedule')` (section 8), and the built in defaults in `config/frame.php` apply when it has no valid version. `App\Device\SlotSchedule` reads them and holds all schedule rules.
* Slots are wall clock times in the configured timezone, so summer and winter time need no special handling: the night before summer time is 7 hours long, the night after it 9 hours. A wall clock time that does not exist (02:00 on the night summer time starts, only relevant for a schedule that runs at night) moves forward and is used once.
* `php artisan render-device-frame` renders the frame for a slot 5 minutes before that slot. The Laravel scheduler starts it every minute. The command renders only when the next slot starts within 5 minutes and its frame does not exist yet, so a missed minute is caught up by the next one and the interval can change without a new cron line.
* A request up to 5 minutes before a slot belongs to that slot. A device whose timer runs a little fast then gets the new frame, instead of the old frame and a second wake a few minutes later.
* `X-Sleep-Seconds` is the number of seconds from the request to the slot after the one it was served. The server calculates it on every request, so timing errors do not add up. After the last slot of the day it is the time until the first slot of the next day. The device paints after the answer, so it wakes that much later than the slot; that delay does not add up either.
* The device has no clock. Its sleep timer can be off by up to a few percent, probably under 1 percent. We build no correction. The device log stores the sleep it asked for and the time since the previous request of the same device, and the log page shows the difference (drift) for every timer wake, so the real drift is known after one week.
* A device that arrives before its frame is ready gets a frame that is rendered at that moment. The scheduled command and such a request share a lock per frame, so the second one waits and then finds the frame ready.
* A button press always renders at that moment, at night too. It shows the current date, the current hour and a new photo. The sleep time afterwards runs until the next slot.
* If the next slot is less than 15 minutes away after a button press, the server skips that slot, so the panel does not repaint twice in a row.
* `power` wakes are served like timer wakes.
* A request whose `X-Battery-Mv` is below the battery cutoff (and at or above the plausible minimum, section 14) gets `X-Sleep-Seconds: 86400`, the longest sleep the firmware accepts, on every answer (`200`, `304` and `503`) and whatever the wake reason. Below the cutoff the device still connects on every wake without painting, so this keeps a nearly empty battery from spending its charge on hourly Wi-Fi connects. The server decides from the voltage of the request itself, so the first wake below the cutoff already sleeps 24 hours and the first wake after charging follows the schedule again. A missing or malformed voltage means the normal schedule. The rest of the answer stays the same.

`App\Frame\Actions\GatherFrameDataAction` gathers everything a frame shows. Since milestone 4 the calendar, the legend and the footer are real, since milestone 5 the date card (section 11), since milestone 6 the weather and the widgets (section 10), since milestone 8 the photo: `App\Photos\Actions\ChooseFramePhotoAction` draws it without repeats and stores the draw per slot, so a slot rendered again shows the same photo (section 9). A button press draws another photo. The footer always shows the moment of the slot or of the button press.

## 6. Rendering pipeline

1. **Snapshot.** The server collects all input for one frame (events, weather, widget values, chosen photo, date card) into one data object and stores it as JSON. Rendering reads only the snapshot. This makes every frame repeatable and makes replay possible.
2. **Interface layer.** Browsershot asks a separate Chrome container to render the Blade view at 1200 by 1600 with a transparent background. Chrome loads the page and the fonts from the application over the compose network. Chrome is needed because the design relies on grid layout, `clip-path` and variable fonts.
3. **Snap to inks.** Every pixel of the interface layer goes to the nearest ink without dithering. Half transparent edge pixels become fully visible or fully transparent. Text edges lose their smoothing, which is correct for this panel.
4. **Photo layer.** The photo is decoded and cropped to the rectangle of the crop rule (section 9), then every colour gets a target colour the inks can mix and the photo is dithered to one ink per pixel. See "Photo dithering" below.
5. **Combine and pack.** The interface layer goes on top of the photo layer. The result is packed to 4 bits per pixel and hashed for the ETag.
6. **Store.** The data disk gets the packed frame, a PNG in simulated ink colours, a PNG in screen colours and the snapshot. Device frames (milestone 2) store only `frame.bin`, `ink-adapted.png` for the device log, the intermediate `interface.png`, `render.json` and (since milestone 4) `snapshot.json`, the data Chrome rendered through `/snapshots/<folder>`, in a folder per local day: `frames/device/2026-12-04/1500/` for a slot and `frames/device/2026-12-04/153112-button/` for a button press. Cleanup can remove old frames a whole day folder at a time.

The dithering is written in plain PHP. A frame may take a few seconds because it is rendered ahead of time.

The catalogue page has no fixed height. Chrome takes a full page screenshot of it, and the preview sizes its viewer from the rendered picture, so new cards and widgets never fall off the bottom. For that screenshot Chrome first makes its window as tall as the page: the mix tiles are fixed backgrounds, so they sit on whole pixels from the page origin, and Chrome does not paint fixed backgrounds below the window.

Three things keep rendering fast. The dithered photo layer is cached on the frames disk (`photo-cache/`), keyed by a hash of the photo contents, the target size, the crop rectangle, the faces, the palette and the dither settings of the photo tuning and the dither code, so only a changed input dithers again. A caller asks only for the files it needs: the device endpoint needs only `frame.bin` and the adapted ink picture for the device log, the options page only the adapted ink pictures, and skipping the screen render saves a Chrome call. `php artisan render-frames` renders 6 items at the same time, each in its own process. When several renders share Chrome, a transparent screenshot now and then comes back with a white background, so the server takes a transparent screenshot again when it has no transparent pixel.

### Photo dithering

`DitherPhotoAction` works in plain PHP and is deterministic. The settings live in `config/inks.php` under `dither`. The steps below are the plain dithering; since December 2026 every render uses the photo tuning `careful` on top of it (see "Photo tunings" below).

1. **Tone.** Oklab lightness goes through a gentle S curve (`contrast`) and a mid tone lift (`midtone_lift`, the lightness added at 2/3, less towards black and white). The lift exists for skin: medium skin at the photo's own lightness can only be mixed with dark dots (black, or green as the palette's only mid grey). Lifted, white, red and yellow ink mix it. Colours that already use most of the chroma the inks reach at their hue (`lift_full_below_cusp_share`, `lift_none_above_cusp_share`) are not lifted, because a lighter red or green is only a paler one.
2. **Gamut.** Chroma is scaled by `saturation` and added to the panel's own grey (black and white ink, slightly blue). When the inks cannot mix the result, it moves in a straight line at constant hue towards a grey at the lightness of the cusp, the most colourful mix at that hue. The cusp is searched on the real gamut once per degree of hue. Mixes of yellow and green ink are much darker than both inks, so the cusp of yellow green lies near the lightness of the green ink; an estimate between the two inks put it far too light and turned light greens grey.
3. **Target table.** Tone and gamut are computed on a 33 by 33 by 33 grid of sRGB colours and interpolated in between.
4. **Ink set.** Per grid point, `OpposedInkRule` leaves out every coloured ink whose hue lies more than `opposite_hue_angle` from the target's hue, when the other inks can still mix the target. Without it skin was half red and half green dots (they cancel into a muddy brown, which reads as grain) and meadows had red dots. Black and white always stay; near greys (`opposed_ink_minimum_chroma`) may use every ink.
5. **Error diffusion.** Serpentine Stucki in linear light relative to the white ink. Each pixel takes the nearest ink of its ink set in Oklab (`chroma_weight`), and the error goes to the neighbours. The target plus the carried error stays within the range of the inks. Letting it run further mixes flat dark greens more exactly from green, black and yellow, but puts the black dots in rows across smooth backgrounds.

Limits of the panel that tuning cannot fix: the green ink is a grey green (Oklab chroma 0.06), so greens stay muted unless their hue moves to yellow, which we do not do. Skin is a mix of red, yellow and white dots and looks redder up close than from a distance.

### Photo tunings

The ink theme option `photo_tuning` (`config/frame.php`) has three values. **`careful` is the default** since December 2026: the owner chose it after comparing the sheets of the real photos. `plain` is the dithering from before the tunings and `stronger` a step further than `careful`; both stay selectable to compare. Device frames, the preview frames, the photo page, the sample photos and the time travel page all use the default without a parameter. The ink options page shows the three values on the scenario frames, and `/preview/photos?photo_tuning=plain` (or `stronger`) shows every album photo with another value. A tuning is a set of values in `config/inks.php` under `dither_tunings` that replace values of `dither`; every new value is off in `dither`, so `plain` is byte for byte the dithering from before. A call without a tuning gets the default.

What a new default changes on the data disk:

* **Dither cache.** The key holds the resolved settings of the tuning (and the faces and the hash of the dither code), so a photo dithered with another tuning has another key and is never served for the new default. Entries nobody uses any more are deleted by `prune-data-disk` after `storage.keep_weeks`, as before.
* **Stored device frames** keep the picture they were rendered with: the device endpoint renders a slot only when its `frame.bin` is missing. A frame rendered again (`render-device-frame --fresh`, a new slot) uses the new default.
* **Preview renders** (the scenario frames, the time travel page, the sample photos) record their tuning in `render.json`. A stored render is reused only when its tuning is the one asked for; a render from before the tunings counts as `plain`. So after a change of the default the time travel page renders a stored moment again, a replayed device frame included: it shows that frame's data with the new tuning, not the stored device picture. The cropped photos of the photo page (`photo-crops/`) are named after the dither cache key, so a new default gives new pictures; the old folders stay, because `prune-data-disk` leaves preview renders alone.

The dithering now receives the faces the crop kept (relative boxes, turned into pixels of the dithered picture). They are only used to leave skin out of the white balance; a photo without faces works the same way.

The options, in pipeline order:

* **White balance** (`white_balance`, `white_balance_max_shift`, `white_balance_keeps_skin`, class `WhiteBalance`). The light, nearly grey parts of the photo outside the faces (Oklab lightness 0.5 to 0.97, chroma below 0.06, not of skin hue) are averaged. Only the warm or cold part of that average counts (hue 80 degrees and its opposite), because a green or purple tint is more often the scene (a meadow, an arcade) than the light. The cone responses are scaled (von Kries) so that this cast loses the given share, at most the given chroma. With `white_balance_keeps_skin` colours of skin hue keep their colour. Why: the mid tone lift turns a cream wall under a lamp (Oklab lightness 0.72) into lightness 0.93 with the same chroma, which reads as clearly yellow dots on white.
* **Shadow chroma** (`shadow_chroma`): colour fades out between two Oklab lightness values of the photo. Dark clothes and shadows then become black instead of black with red, blue and green dots.
* **Hue from the panel grey** (`opposed_hue_from_grey`): the opposed ink rule measures a colour's hue from the panel grey at its lightness instead of from Oklab neutral. The black ink is bluish (Oklab chroma 0.034), so near black every colour counted as blue or as grey and could use every ink.
* **Sharpening** (`sharpen`, `sharpen_blur_passes`): an unsharp mask on the sRGB values before the dots.
* **Less error in dark areas** (`error_kept`, `full_error_between`): a wanted colour darker than the first value passes on only part of its error (as Atkinson dithering does), so a lone light dot in near black that only the carried error asked for does not appear. Mid tones and skin keep the full error, because losing error there shifts the colour.

`careful`: shadow chroma from 0.15 to 0.40, hue from the panel grey, 70 percent of the error below lightness 0.55, white balance 40 percent (at most 0.02). `stronger`: shadow chroma from 0.2 to 0.5, 60 percent of the error, white balance 70 percent (at most 0.03), sharpening 0.6 over three blur passes.

**Measured** in December 2026 on the 12 album photos and 11 sample photos (crops of 1200 by 690, palette adapted to white, noise in Oklab times 100 after a blur that models the eye at 1 metre). On the album photos, current, careful, stronger:

| measure | plain | careful | stronger |
|---|---|---|---|
| coloured ink dots in dark areas (percent) | 14.5 | 6.2 | 5.0 |
| lightness noise in dark areas | 1.71 | 1.41 | 1.55 |
| colour noise in dark areas | 1.06 | 0.85 | 0.78 |
| lightness noise, whole photo | 1.62 | 1.60 | 1.71 |
| detail kept (1 is the source) | 0.87 | 0.90 | 0.93 |
| skin lightness noise | 1.58 | 1.59 | 1.66 |
| skin hue shift (degrees) | minus 3.8 | minus 4.5 | minus 4.9 |
| colour cast of grey areas (Oklab chroma) | 0.012 | 0.008 | 0.006 |

On the sample photos the dark areas improve the same way (16.2 to 6.6 percent coloured dots), skin noise rises a little (1.62 to 1.67, mostly the small face in the meadow photo). Conversion time on a Mac: about 0.1 seconds more for `careful` (5 percent) and 0.5 seconds more for `stronger` (20 percent, the sharpening).

Tried and dropped: a darker toe for the shadows (more noise, more black dots in faces), exposure from the faces (phones already expose for faces; it changed faces little and added noise elsewhere), passing on less error everywhere (skin shifted 2 to 4 degrees towards red), a downscale in linear light with Lanczos instead of GD's resampling (no measurable difference), a lower saturation (slightly less noise, weaker colour).

What depends on the palette and may change when it is measured on the panel: the hue rule from the panel grey (it exists because the black ink is bluish), the lightness values of `full_error_between` (relative to the black ink at 0.35) and how much colour the shadows can show at all. What does not: the white balance, the shadow chroma, the sharpening and the error share are about the photo and the noise, not about the inks.

Only the real panel can decide **(unverified)**: whether plain black shadows look better than the faint texture `careful` takes out of them (a ceiling, a dark tree, cabinet edges), whether `stronger` is worth its extra noise and time on the NAS, whether the reds in faces look as strong on the panel as in the preview, and whether the hue rule from the panel grey still helps once the black ink is measured. A screen preview has more contrast and brighter colours than the panel.

Known fault, not fixed: on a dark face in shadow, `careful` draws contour lines of green dots and flat black patches. It showed on test photos nobody tuned for, not on the family's own photos so far. A comparison on 9 December 2026 with four conversion libraries (epdoptimize, epaper-image-convert, OpenDisplay epaper-dithering and cleishm/epaper-image) kept our own conversion. Only cleishm/epaper-image came close: it has less grain and no such contours, but greyer skin and more coloured dots in dark areas. If photos disappoint on the real panel, compare with that library there before tuning further.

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

The warning triangle takes the colour of the KMI code: yellow, red, and code oranje as the light orange mix (a fixed 4 by 4 tile of red and yellow, config `inks.mixes`), so it differs clearly from code rood. One colour means one severity on the whole frame: UV and air quality colour their icon with green, yellow, orange, red and violet from mild to extreme, and the warnings use the same yellow, orange and red for code geel, oranje and rood (section 10). Pollen is the exception, by the owner's choice: it takes the colours the KMI gives its levels (laag yellow, matig orange, hoog red, zeer hoog violet), one step warmer than UV and air quality for the same word, so the frame matches the KMI site. The text stays black. The rain bars are blue, the low bars the light blue mix. Garbage widgets stay black. A mix only works for filled shapes of about 4 pixels or wider, never for text or thin lines, so the calendar colours stay pure inks. These values live in `frame.css`; an earlier `scheme` option to switch them is gone.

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
| Calendars | The calendar entities of Home Assistant (which reads iCloud and the shared calendars), over its REST API with a long lived access token. Checked against Home Assistant 2026.12.1. | Every 15 minutes | Keep the last good copy, show the error on the preview index |
| Public holidays | `spatie/holidays` for Belgium | Calculated | Not applicable |
| Birthdays | List in `config.yaml`, plus the members of two lists in the iCloud contacts of every account in the environment, over CardDAV. Checked against iCloud in December 2026. | `config.yaml` on change, the contacts every night at 04:00 (`sync-contacts`) | Keep the last good copy per account, show the error on the preview index |
| Current weather, hourly and daily forecast, wind | The weather entity of the KMI integration (`irm_kmi`) in Home Assistant. Checked against Home Assistant 2026.12.1 and `irm_kmi` 0.3.4. | Before each device render, at most once in 5 minutes | Use the copy while it is under 3 hours old (`weather.max_age_minutes`), then Weer shows empty values and the other weather widgets disappear |
| UV index | The hourly forecast of the Met.no weather entity in Home Assistant (KMI gives no UV index in its forecast, and its UV sensor is empty in December) | With the forecast | Widget disappears |
| Pollen | The pollen sensors of `irm_kmi`, one per plant | With the forecast | Widget disappears |
| Rain in the next 2 hours | The rain radar of `irm_kmi` (`irm_kmi.get_forecasts_radar`), steps of 10 minutes for about 3.5 hours | With the forecast | Widget disappears |
| Weather warnings | The warning binary sensor of `irm_kmi` **(unverified: no warning was active when it was checked)** | With the forecast | Widget disappears |
| Air quality | The air quality index sensor of the OpenWeatherMap integration in Home Assistant (mode `air_pollution`, `weather.air_quality_entity`). Checked against Home Assistant 2026.12.1 | With the forecast | Widget disappears |
| Wind gusts now | The gust sensor of the OpenWeatherMap integration (mode `current`, `weather.gust_entity`) | With the forecast | No gust line |
| Sun, moon, daylight | Calculated on the server from `location` in `config.yaml` | Calculated | Not applicable |
| Groceries (Bring!) | The to-do entity of the Bring! integration in Home Assistant, through `todo.get_items`. Checked against Home Assistant 2026.12.1 | Before each device render, at most once in 5 minutes | Use the copy while it is under 90 minutes old (`groceries.max_age_minutes`), then the widget disappears |
| Garbage collection | The calendar of the afvalbeheer integration (RecycleApp) in Home Assistant. Checked against Home Assistant 2026.12.1 | Before a device render, at most once an hour | Use the copy while it is under two days old (`garbage.max_age_minutes`), then the widget disappears |
| Photos | iCloud shared albums, through their public links in `config.yaml` (`photos.albums`), mirrored to `photos/` on the data disk (section 9). Checked against one real album in December 2026. | Every night at 04:30 (`sync-photos`) | Keep the local copy of that album, show the error on the preview index |

* The server reads Home Assistant through its REST API with a long lived access token. `HOME_ASSISTANT_URL` and `HOME_ASSISTANT_TOKEN` are environment variables, read in `config/services.php`; they are never in `config.yaml`. `App\HomeAssistant\HomeAssistantClient` holds the connection (timeouts, one try per request, clear errors for an address that cannot be reached, a refused token and an unknown entity), and groceries, garbage and notifications reuse it. `App\HomeAssistant\HomeAssistantCalendars` holds every assumption about the calendar endpoints: `GET /api/calendars` lists the entities, `GET /api/calendars/<entity>?start=&end=` gives the events that overlap a range, repeating events already expanded, with `start` and `end` as `dateTime` or as `date` (the end date of an all day event is the day after its last day). Checked against Home Assistant 2026.12.1: timed events come with the offset of the Home Assistant time zone; every key is present and null when unknown; an occurrence of a repeating event shares the `uid` of its series and has a `recurrence_id` (`rrule` stays null); integrations other than CalDAV may send no `uid` and events that end when they start; an unknown entity gives HTTP 400 with an empty body; a range of 27 weeks is answered in full, in up to about 6 seconds for a busy calendar, so a request may take 30 seconds (`HOME_ASSISTANT_TIMEOUT`).
* `php artisan list-home-assistant-calendars` lists the calendar entities with their names, to copy into `config.yaml`.
* `config.yaml` lists the calendars (entity, legend label, ink), so the legend and the colours come from there. An item may give one entity or a list of entities: they share its label, ink and legend entry (one entry in the legend). An entity may appear only once in the whole list, labels are unique and may not start with `calendar.`. Two items may share an ink. The refresh, the status block (one row per entity, labelled with its legend entry) and `list-home-assistant-calendars` (the legend entry an entity feeds) work per entity.
* `php artisan refresh-calendars` runs every 15 minutes. It asks each calendar for the range from the Monday of last week to 26 weeks after the Monday of this week. Six weeks are on the frame; the week before keeps last week right for a while, and the rest lets the time travel page show the six weeks of any moment in the next 20 weeks.
* Events are stored in SQLite (`calendars`, `calendar_events`). An all day event keeps its dates without a time zone, a timed event its two moments in UTC. A refresh deletes the stored events of that calendar that touch the range and inserts the new answer, both in one transaction, so a reader never sees an empty calendar. An event is identified by its `uid` (or its title when there is none), its `recurrence_id`, its start and its end: the same event twice in one answer is stored once, every occurrence of a repeating event apart. Events before the range stay as they were last stored.
* When Home Assistant fails, the stored events stay and the calendar keeps the time and the message of the error. The preview index shows per calendar the stored events, the last successful refresh and the last error (in red while it is newer than the last success).
* Public holidays come from `spatie/holidays` for Belgium, the ten official ones, as bold lines without a stripe. Three names are shortened as in the design: "Dag vd Arbeid", "Nat. feestdag" and "Hemelvaart". Days such as "2e kerstdag" or "Driekoningen" in the design came from a calendar; add such a calendar to show them.
* Birthdays come from `config.yaml` (`name`, `date` as `1950-01-20` or `01-20`) and from the iCloud contacts (below), and show with the small cake next to the day number, several names joined with a comma. A birthday on 29 February shows on 28 February in other years.

### Birthdays from the iCloud contacts

* Every account is an Apple ID and an app-specific password in the environment: `ICLOUD_1_USERNAME` and `ICLOUD_1_APP_PASSWORD`, then `ICLOUD_2_...`, up to 9, read in `config/services.php` into a list of accounts (so `config:cache` works). A number without values is no account. Neither value is ever in `config.yaml`, a log line, the database (the Apple ID only as a hash, to notice that a number now points to another account) or a page.
* `config.yaml` names two lists (groups in the Contacts app) under `contacts:`: `list` (shown with the cake) and `family_list` (the people who live in the house: the cake and the "Verjaardag in huis" date card; they do not need to be in `list` too). Each account has its own lists with these names.
* `App\Contacts\CardDavClient` holds the connection: basic authentication, one try per request, the multistatus XML, and a clear message per failure. It only sends the password over HTTPS to hosts under `icloud.com`, also when an answer points elsewhere. `App\Contacts\ICloudContacts` holds every assumption about the server, `App\Contacts\VCard` every assumption about the cards.
* Measured on the owner's account: `PROPFIND https://contacts.icloud.com/` gives the principal on the same host, the principal gives the address book home as an absolute URL on a partition host (`https://pNN-contacts.icloud.com:443/<dsid>/carddavhome/`), and the home holds one address book (`.../card/`) with a `getctag`. The partition differs per account and may change, so the home is stored and discovery runs again once when it answers 401, 403 or 404. A missing and a wrong password both give 401 with an empty body, so the message says that the app-specific password was refused and may have been revoked. The address book only advertises `sync-collection` and `addressbook-multiget`, but an `addressbook-query` `REPORT` works and a filter on a property works: `prop-filter name="BDAY"` returns the 81 of 205 cards with a birthday (88 KB, under a second) and a text match of `group` on `X-ADDRESSBOOKSERVER-KIND` returns the 4 lists (7 KB). Asking for part of a card is ignored: whole cards come back.
* A list is a card with `X-ADDRESSBOOKSERVER-KIND:group`, its name in `FN` and one `X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:<UID>` line per member, where the UID is the `UID` of the member's card (checked: all 50 member lines of the two lists match a card). Lists are found by name without regard to case; two lists with the same name count as one.
* All cards were vCard 3.0. Birthdays came as `BDAY:1980-05-17`, `BDAY;VALUE=date:1980-05-17` and `BDAY;X-APPLE-OMIT-YEAR=1604:1604-05-17`; some cards have the year 1604 without the parameter, so 1604 always means no year. The forms `19800517`, `--05-17`, `--0517` and a date with a time are read as well, though they were not seen. A birthday in any other form is skipped with a log line that gives its shape with the digits replaced (`BDAY:nn/nn/nnnn`), never the date or the name, and the count shows on the preview index. Folded lines and escaped characters (`\,`, `\;`, `\\`, `\n`) are handled. A company card (`X-ABSHOWAS:COMPANY`) keeps its whole name.
* `php artisan sync-contacts` runs every night at 04:00 local time, per account. It asks for the home with the ctag (one request); when the ctag and the list names are those of the last stored sync, it stops there. Otherwise it asks for the lists and for the cards with a birthday (two more requests) and replaces the stored birthdays of that account in one transaction. A first sync, or one after a move to another partition, adds two discovery requests. No request is retried beyond the one rediscovery. It prints per account the contacts with a birthday, the members of each list and how many of them have a birthday, and the birthdays stored; `-v` adds the names. Accounts that left the environment are forgotten.
* Only what the frame needs is stored (`contact_accounts`, `contact_birthdays`): a SHA-256 hash of the UID, the first name and the full name (for the label rules), month, day, optional year, the family flag and the account. Phone numbers, addresses, mail, photos, notes and the cards themselves are never written anywhere. Contacts outside the two lists are not stored.
* When iCloud fails, the stored birthdays of that account stay and the account keeps the time and the message of the error; the other accounts go on. When neither list exists in an account, that is a failure too (a renamed list must not empty the frame); when one of the two is missing, the other is stored and the missing one shows as a problem.
* `App\Calendar\Actions\GatherBirthdaysAction` merges `birthdays` of `config.yaml` with the stored contacts of the accounts in the environment, and the calendar, the Jarig widget and the date card read only its list. The label of a contact is its first name (the given name of `N`, else the first word of `FN`), or the label of `contacts.labels` for its full name (`contact`, without regard to case; two contacts with that full name both get it). When contacts with different full names share a first name and a birthday and neither has a label, each shows with its full name. Then birthdays with the same label (trimmed, without regard to case) on the same month and day are one person, whether they come from two accounts, two cards or a card and `config.yaml`: `config.yaml` gives the label first, then the accounts by number; the first known year is kept, and family wins. Two different people with the same full name and the same birthday cannot be told apart and show once.
* The invented situations of the band preview use only their own birthdays, never the contacts.

### Weather

* `App\Weather\WeatherReport` is the weather model: the weather now, the forecast per hour and per day, the rain radar, the warnings, the pollen levels and the air quality index, in degrees Celsius, km/h and mm, with conditions as our own icons (`App\Frame\Icons\WeatherCondition`, which maps the conditions of Home Assistant and the WMO codes in one place). A part the source does not have is null, which is not the same as no rain or no warnings. The widgets and the date card only read this model.
* A source implements `App\Weather\WeatherSource`. `App\HomeAssistant\HomeAssistantWeather` is the real one and holds every assumption about the answers of Home Assistant: the state and attributes of the weather entity, `weather.get_forecasts` (daily and hourly) and `irm_kmi.get_forecasts_radar`, both called as `POST /api/services/<domain>/<service>?return_response`, whose answer is `{"changed_states": [], "service_response": {"<entity>": {"forecast": [...]}}}`, the `warnings` attribute of the warning sensor, the states of the pollen sensors and the air quality and gust sensors of OpenWeatherMap. The units come from the entity's attributes and are converted. KMI gives the date of a day as `2026-12-09`, Met.no as a moment in UTC; both become a local date. `App\Weather\FakeWeatherSource` answers with a fixed report for tests and the band preview. A second real source would fit behind the same interface, but none is needed: air quality and gusts come from the OpenWeatherMap sensors through the same class.
* The weather entity must answer; when a rain, warning, UV or pollen entity fails, only that part stays unknown and the report keeps the problem, which the preview index shows.
* `App\Weather\Actions\GatherWeatherAction` asks the source before each device render, at most once in 5 minutes (a few button presses in a row ask once), and keeps the last good answer in the cache (`weather:report`) with the last error (`weather:error`). The time travel page never asks. With 17 slots a day that is about 17 refreshes of 14 small requests each (with seven pollen sensors) over the internet to Home Assistant.
* KMI's and Met.no's forecasts have no wind gusts. The OpenWeatherMap integration (mode `current`) has a gust sensor with the gust now, in km/h; OpenWeatherMap leaves the gust out of most answers, and the sensor is then `unknown` (it was on 9 December 2026). `weather.gust_entity` names it (or a weather entity with `wind_gust_speed`). The Wind widget shows the strongest wind now or in the next 6 hours, so a gust now only shows when that strongest wind is the wind now: under a stronger wind forecast for later it would tell about another moment.
* Air quality comes from the index sensor of the OpenWeatherMap integration (mode `air_pollution`, `weather.air_quality_entity`): `device_class: aqi`, no unit, the state OpenWeatherMap's index from 1 (good) to 5 (very poor) as a number (`"1"`). `App\Weather\Enums\AirQualityScale` converts it in one place to the European Air Quality Index the widget uses: 1 is 10 (Goed), 2 is 30 (Redelijk), 3 is 50 (Matig), 4 is 70 (Slecht), 5 is 90 (Zeer slecht), the middle of the European band with the same word. `weather.air_quality_scale` names the scale of the sensor (`openweathermap`, the default, or `european`); another integration with another scale is a new case there. A state that is not one of the steps (`unknown`, `unavailable`) means no air quality and no widget.
* KMI's daily minimum is the minimum of the coming night, so Weer widens the day's range with the temperature now.
* `php artisan inspect-home-assistant-weather` lists everything relevant in Home Assistant (the location and time zone from `/api/config`, the weather entities with their forecasts, and every entity of a weather integration or with a weather, pollen, UV, rain, air quality, sun or moon name or device class), with the integration that made each entity (asked through `POST /api/template`). It writes every raw answer to `storage/app/home-assistant/` and never prints the token. Run it after an update of Home Assistant or of `irm_kmi` and compare.

### Groceries

* `App\HomeAssistant\HomeAssistantGroceries` holds every assumption about the list: `POST /api/services/todo/get_items?return_response` with `entity_id` and `status: [needs_action]` answers `{"changed_states": [], "service_response": {"<entity>": {"items": [...]}}}`, each item with `uid`, `summary` (the name), `status` (`needs_action` or `completed`) and sometimes `description` (Bring! puts its specification there, often empty; the frame ignores it). The items come in the order of the list. Only open items count; an empty name is skipped. The state of the entity is the number of open items. CalDAV lists answer the same way.
* `App\Groceries\Actions\GatherGroceriesAction` asks before each device render, at most once in 5 minutes, and keeps the last good list in the cache (`groceries:list`) with the last error (`groceries:error`). A list older than `groceries.max_age_minutes` (90) counts as none: it survives one failed hourly render, while a list of several hours old could show things that were bought long ago. A list of another entity than `groceries.entity` counts as none too.

### Garbage

* The source is the calendar, not the sensors. The afvalbeheer integration (with its RecycleApp collector) makes both: `calendar.<name>` with one all day event per waste type and collection day (the type is the title: `GFT`, `Restafval`, `PMD`, `Papier`; three types on one day are three events), and a sensor per type whose state is the next date as text (`Tuesday, 15 Dec`), with `Sort_date` and `Days_until` as attributes. The calendar needs one entity and one request for every type and every coming date, and every garbage integration of Home Assistant offers one.
* `App\HomeAssistant\HomeAssistantGarbage` reads it through `HomeAssistantCalendars` (above) from today for 15 days. A title is split on commas, because other integrations join types in one event. A timed event counts for the local day it starts on. The same type twice on one day counts once.
* `App\Garbage\Actions\GatherGarbageAction` asks before a device render, at most once an hour (the dates change a few times a year), and keeps the last good answer (`garbage:schedule`, `garbage:error`) for `garbage.max_age_minutes` (2880, two days): it holds two weeks of dates, so it stays right unless a collection moves meanwhile.
* The name on the frame comes from `garbage.names` in `config.yaml`, then from the built in names (`restafval`, `huisvuil`, `pmd`, `papier`, `papier en karton`, `papier & karton`, `papier-karton`, `gft`, `groente-, fruit- en tuinafval`, `glas`, `grofvuil`, `snoeiafval`), compared without regard to case; a type without a name shows as Home Assistant names it. `garbage.ignore` lists types that never show. GFT and Restafval go out every week at the owner's house, so his local configuration ignores them and only PMD and paper show, as in the catalogue.
* The garbage events stay hidden from the calendars through an event rule, because garbage is a widget.
* `php artisan inspect-home-assistant-household` lists the to-do lists with their items counted (`-v` prints them), every garbage entity with its attributes and the events of the next 21 days, and the notify services. It writes the raw answers to `storage/app/home-assistant/` and only reads.

### Event rules

`config.yaml` holds a list of rules (`event_rules`) that match event titles by regular expression. Each rule can do one of three things:

* hide the event (garbage collection, which is a widget): `hide: true`,
* give it a short name ("Ouderschapsverlof"): `name: ...`,
* turn it into an icon in the day cell ("poets" becomes the broom): `icon: broom`. The broom is the only icon the day cell can show.

A rule with `calendar` applies only to the events of that calendar: an entity id (it starts with `calendar.`) for that entity, or a label of `calendars` for all of its entities. A name that is not under `calendars` is a config error. Rules without it apply to every calendar.

The rules apply in order and the first match wins. A pattern matches anywhere in the title and ignores case, unless it starts with `(?-i)`. A pattern that does not compile is a config error with the reason from PCRE. The rules apply when the frame is built, not when events are stored, so a changed rule shows on the next render. They do not apply to public holidays.

### Calendar layout rules

* All-day events first, then by start time. No hours are shown.
* A day shows at most three lines. With more events it shows two events and "+2".
* All-day events of several days run as one bar across the days, in two bar tracks.
* School holidays are normal events in a family calendar.
* A day has room for three lines, and a bar or an empty bar track counts as a line. When the lines do not fit, the day shows one line less and "+N", the number of lines it does not show.
* Bars get their track per week row: the bar that starts first gets the first track, then the longest. A bar that crosses a row boundary keeps flat ends there, continues on the next row and repeats its label at the start of that row. When a bar in the second track continues after the first track ends, the first track stays empty, so the bar keeps its line. A third bar that overlaps two others on a row becomes an ordinary line on each of its days in that row.
* All other entries are lines: holidays first, then all day events, then timed events by start time, ties in the calendar order of `config.yaml`. A timed event shows on every day it touches; one that ends at midnight does not touch the next day.
* Days are local days in the timezone of the schedule, so the clock changes and the turn of the year need no special handling. Titles are never shortened in PHP; the stylesheet cuts them with an ellipsis. Emoji are left out of titles (after the event rules), because the frame fonts cannot draw them; a title that is only emoji keeps them.
* The same event is shown once. Two entries are the same event when their titles match after the event rules and the removal of emoji, trimmed and without regard to case. Hidden events never count; holidays and icons stay as they are. For one title the entries are taken in this order: all day before timed, longer before shorter, then the legend order of `config.yaml`, then the start. An entry is left out when every day it touches is already covered by an entry taken before it. So the same title twice on one day shows once in the colour of the calendar that comes first in `config.yaml`, an all day event covers a timed one with the same title on its day, and a bar covers a one day event with the same title inside it.
* After that, all day events of one legend entry with the same title on days that directly follow each other (or overlap) join into one entry, which is drawn as one bar. Leave entered day by day becomes one bar this way. A day in between, a weekend included, gives two bars. Deduplication runs first, so the same days in two calendars also join into one bar. A joined bar is like any other bar: tracks, week rows and the third bar rule apply.
* A bar label may run over every day of the bar in its week row, and is cut with an ellipsis only at the end of the bar in that row. A bar that continues on the next row repeats its label there, as the design does. The label is fixed positioned, so the day cells that clip their content do not cut it, and it sits above the cells it runs over; the solid bar keeps the weekend dot pattern away from the text.
* `App\Calendar\Actions\LayOutCalendarAction` holds the layout rules, `CombineCalendarEntriesAction` the deduplication and the joining, and `BuildCalendarAction` feeds them the stored events, the holidays and the birthdays.
* Six weeks stay, starting on the Monday of the current week. The frame is read from close by. A five week variant is only built if the real panel shows that the text is too small.

## 8. The data disk and `config.yaml`

One mounted folder holds everything that must survive a new image. One environment variable, `FAMILIEFRAME_DATA_PATH`, points to it (`/data` in the container). Without it, local development and the tests use `server/storage/app/data`, so nothing needs setting up. The application derives every path from that one variable: `config/database.php` the SQLite file, `config/filesystems.php` the `frames` disk, `App\DataDisk\DataDisk` the other paths. `DB_DATABASE` still overrides the database file; only the tests use it, for their in memory database.

* `config.yaml`: timezone, schedule, location, calendars and colours, event rules, birthdays (with the family flag), the names of the two contact lists and the contact labels, the wedding day, date card overrides and weather thresholds, the weather entities, widget thresholds, battery thresholds, the grocery list and the garbage calendar, the notify service, storage time, and the links of the shared photo albums.
* `config.last-valid.yaml`: a copy of the last `config.yaml` that passed the checks, written by the server.
* `database.sqlite`: events, the birthdays of the contacts, source caches, the device log, the date card of every day (section 11), photo data (the photos, their faces, the "never show" flags and the photo of every device frame), and the cache with the frame locks (shared by the web server and the scheduler).
* `photos/`: the local copy of the iCloud shared albums (section 9), one folder per album named by a hash of its link, kept in sync by `sync-photos`. Nobody manages this folder by hand: a file the sync did not put there is deleted by the next sync that reads every album. Before the first sync the frame shows the sample photos in `server/resources/scenarios/photos/`.
* `frames/`: rendered frames, previews and snapshots, the cache of dithered photos (`photo-cache/`) and the cropped photos of the photo page (`photo-crops/`).

`php artisan prepare-data-disk` creates what is missing: the folders, the SQLite file, the tables (it runs the migrations) and `config.yaml` (a copy of `server/resources/config.example.yaml`). It changes nothing that exists, prints every step and runs at every start of the container. `deploy/config.example.yaml` is the documented copy of the example; a test keeps both files equal.

Passwords and tokens are not in `config.yaml`. They go in the environment of the compose file.

### Loading and checking `config.yaml`

* PHP starts fresh for every request and every command. A global middleware and a listener on the start of every command read the file each time, so an edit on the NAS applies to the next request and to the next run of the scheduler, without a restart. The file is small, so reading it costs about a millisecond.
* Milestone 3 knows `timezone`, `schedule.first_hour`, `schedule.last_hour`, `schedule.interval_minutes`, `battery.cutoff_mv`, `battery.plausible_min_mv` and `storage.keep_weeks`. Milestone 4 adds three lists: `calendars` (each with `entity` (one id or a list), `label` and `colour`), `event_rules` (`match` plus one of `hide`, `name` or `icon`, and optionally `calendar`) and `birthdays` (`name` and `date`). Milestone 5 adds `family` to a birthday (true for someone who lives in the house), `wedding_day` (a date, or empty) and the group `date_cards`: `off` (a list of card names), `moved` (`card` and `date`, for the races and carnival Sunday), `forced` (`card` and `date`) and `weather` (`frost_below_degrees`, `light_rain_mm`, `rain_mm`, `heavy_rain_mm`, `hot_above_degrees`, `autumn_wind_beaufort`). Milestone 6 adds `location` (`latitude`, `longitude`; the centre of Brussels by default), the group `weather` (`entity`, `rain_entity`, `warning_entity`, `uv_entity`, `pollen` as a list of `plant` and `entity`, `max_age_minutes`), the group `widgets` (`wind.from_beaufort`, `uv_index.from_index`, `air_quality.from_index`, `pollen.from_level`, `tomorrow.from_hour`, `rain.minimum_mm_per_hour`, `rain.bar_minutes`) and `battery.widget_below_mv` and `battery.full_mv`. Milestone 7 adds `weather.air_quality_entity`, `weather.air_quality_scale` and `weather.gust_entity`, the group `groceries` (`entity`, `minimum`, `maximum`, `max_age_minutes`), the group `garbage` (`entity`, `days_before`, `evening_from_hour`, `ignore` as a list of waste types, `names` as a map from a waste type of Home Assistant to the name on the frame, `max_age_minutes`) and the group `notifications` (`service`, `silent_after_minutes`). The contacts add the group `contacts`: `list` and `family_list` (list names, or empty for none; they must differ) and `labels` (a list of `contact`, a full name that appears once, and `label`, at most 40 characters). Milestone 8 adds `photos.albums`: a plain list of shared album links (`https://photos.icloud.com/shared/album/<code>`). An old style link, a link of another site and the same album twice are errors, and no message repeats a link, because the messages show on every preview page. Without the key, or with an empty list, there is no sync and no error. Every key is optional: a key that is left out keeps its built in default from `config/frame.php` (an empty list for the lists).
* `App\DataDisk\ConfigFileSchema` lists every key with the configuration value it fills and its rules (Laravel validation rules). A new key needs a line there, a default in `config/frame.php` and a line in the example.
* A list item is checked key by key, and a message names its position ("colour of item 2 in calendars"). A calendar needs an entity id that starts with `calendar.`, appears once and has an ink the frame can draw: `black`, `blue`, `red`, `green` or `yellow` (the design's purple, drawn yellow with a black edge). An unknown key inside an item is an error with a suggestion, like at the top level. An unquoted date in YAML is read as the text in the file.
* Weather: an entity id must have the right domain (`weather.` for `entity`, `rain_entity`; `binary_sensor.` for `warning_entity`; `weather.` or `sensor.` for `uv_entity`; `sensor.` for a pollen sensor), a plant is one of `els`, `es`, `berk`, `gras`, `hazelaar`, `bijvoet` and `eik` and appears once, a pollen level is `laag`, `matig`, `hoog` or `zeer hoog`, `bar_minutes` is 10 or 15, and `battery.full_mv` is higher than the cutoff. `groceries.entity` starts with `todo.`, `garbage.entity` with `calendar.`, `notifications.service` with `notify.`, `weather.air_quality_entity` with `sensor.` and `weather.gust_entity` with `sensor.` or `weather.`; `groceries.maximum` is at least `groceries.minimum`. A group of groups (`widgets`) is known like any other group, so a typo in it still gets a suggestion.
* Date cards: a card name must be one of the 38 cards (with a suggestion for a typo), only the two races and carnival can be moved, a moved or forced date must fit the days and months the drawing of its card was made for, a card is moved once per year, one card is forced per date, and the rain amounts rise from light to heavy.
* The checks: whole numbers must be whole numbers (`"7"` in quotes is text), hours between 0 and 23, `last_hour` later than `first_hour`, an interval between 5 and 1440 minutes, a real timezone, the plausible minimum lower than the cutoff, between 1 and 52 weeks of storage. A key the schema does not know is an error, with the known keys of its group and the nearest match ("Did you mean first_hour?"), so a typo is never ignored. A file that is not YAML gives the parser error with its line. All errors are shown together.
* A valid file becomes the active configuration and is copied to `config.last-valid.yaml` when it differs from the copy.
* When the file has an error or is missing, the server uses `config.last-valid.yaml` and every preview page shows a red banner with the errors and the time of that version. When there never was a valid version (or the copy no longer passes the checks after an update), the built in defaults apply and the banner says so.

### Storage and cleanup

Device frames are stored per local day, `frames/device/2026-12-04/1500/` for a slot and `frames/device/2026-12-04/151234-button/` for a button press, each with `frame.bin`, the ink preview `ink-adapted.png`, `interface.png` and `render.json`.

`php artisan prune-data-disk` runs every night at 03:30 in the timezone of `config.yaml`. The scheduler container runs in UTC, so the scheduler checks the local time each minute instead of a fixed UTC time. It deletes, from before the start of the day `storage.keep_weeks` weeks ago (4 by default):

* the folders of whole days under `frames/device/`, with the frames, their previews and render details;
* the rows of the device log;
* dithered photos in `frames/photo-cache/` that were not used since then (a cache hit touches the file).

It keeps the preview renders of the scenarios, the catalogue and the other design pages, because they are not device data. It only deletes inside the frames disk and never follows a symbolic link. It prints every folder and file it deletes, and `--dry-run` lists them without deleting.

### Status

The preview index shows the state of the deployment: the version (`FAMILIEFRAME_VERSION`, set by the image to the commit; "development" without it), the data folder, whether `config.yaml` is valid, the active schedule and timezone, the battery cutoff, the number of stored device frames, the size of the frames folder and the time of the last device request. A database without tables shows as an error in that block instead of breaking the page. Below it, the calendars block shows whether `HOME_ASSISTANT_URL` and `HOME_ASSISTANT_TOKEN` are set (never the token) and per calendar of `config.yaml` the stored events, the last successful refresh with its range and the last error. After the weather block (which also shows the air quality index and the gust now of the last answer), the groceries block shows the to-do entity, the last answer as a number of open items (never the items) and the last error; the garbage block the calendar entity, the ignored types, the collections of the last answer by day with their names on the frame and the last error; the notifications block whether notifications are on, what holds now and the last alert of each condition. Then the contacts block shows the two list names, and per iCloud account of the environment (never the Apple ID or a name) the stored birthdays, what the last change found (contacts with a birthday, members of each list and how many have a birthday, unreadable birthdays, a missing list), the last successful sync, the last stored change and the last error (in red while it is newer than the last success). A missing variable of an account and an environment without accounts are said there too. The photos block follows (section 9).

## 9. Photos

* The photos come from iCloud shared albums with a public link (a "Public Website" in the Photos app). `config.yaml` lists the links under `photos.albums`, one per album. Anyone with a link can see every photo of the album without a login, so the links live only in `config.yaml` on the NAS: never in a repository, a log line, the database or a page. The database and the folder names only hold a hash of the code in the link (`App\Photos\AlbumLink::key()`), and the preview index shows an album by its name. The albums should hold only photos the family is fine with in that sense.
* **The service.** `App\Photos\ICloudSharedAlbum` reads an album the way its web page does, through CloudKit web services of the container `com.apple.photos.cloud`, without a sign in. It is not an official Apple API: Apple can change it at any time, and the sync then fails until the code follows, while the frame keeps showing the local copy. Measured against the owner's album in December 2026 (one album of 7 photos):
  * The link has the form `https://photos.icloud.com/shared/album/<code>`. The old form (`www.icloud.com/sharedalbum/#B0...` with the `sharedstreams` endpoints) is another service; `config.yaml` refuses it with a message.
  * `POST https://ckdatabasews.icloud.com/database/1/com.apple.photos.cloud/production/public/records/resolve` with `{"shortGUIDs":[{"value":"<code>"}]}` gives the album name (`share.fields["cloudkit.title"]`), its zone, the partition host (`https://pNN-ckdatabasews.icloud.com`) and an anonymous token valid for 20 minutes (`anonymousPublicAccess`). An unknown code answers HTTP 200 with `serverErrorCode: NOT_FOUND` in the result; the message then says the album may be deleted, its public website turned off, or the link mistyped. How a link that was turned off looks was not seen **(unverified)**; it is expected to answer the same.
  * `POST <partition>/database/1/com.apple.photos.cloud/production/shared/records/query?publicAccessAuthToken=<token>` with the record type `CPLAssetAndMasterByAddedDate` lists the album: per photo a `CPLAsset` and the `CPLMaster` it points to (`masterRef`). `startRank` counts photos, `resultsLimit` counts records (two per photo, at least 2), and `continuationMarker` is set while more follow. `HyperionIndexCountLookup` gives the number of items in one small request.
  * The service needs `Content-Type: text/plain` on these requests (HTTP 401 `AUTHENTICATION_FAILED` without it) and nothing else: no cookie, origin or special user agent. The reader sends a generic browser user agent and nothing that identifies the owner.
  * The record name of a `CPLAsset` (a UUID) is the stable identifier of a photo in its album. The record name of a `CPLMaster` is the checksum of the original file (`resOriginalFingerprint`), so the same picture in two albums has the same value. That second album could not be checked with one real album **(unverified)**.
  * A master has the original (`resOriginalRes`: HEIC from an iPhone, 5712 x 4284 or 4032 x 3024; or a JPEG from a camera, 6000 x 4000) and two JPEGs iCloud made: `resJPEGMedRes` (2048 pixels on the long side, already turned upright) and `resJPEGThumbRes` (480). The web page also knows `resJPEGFullRes` (an edited photo) and scaled renditions on request (`dynamic_*ScaledTemplate`), but the anonymous listing does not give the scaled ones. A `downloadURL` on `cvws.icloud-content.com` holds `${f}` for a file name and expires about 15 minutes after the listing (`e=`).
  * A video has `dataClassType` 2 on its master and a `duration` on its asset, as the web page checks it; the album had no video **(unverified)**. A live photo is a photo with an extra video (`resOriginalVidComplRes`), which is ignored.
  * Nothing cheap tells that nothing changed except a full listing: the query and the count give a `syncToken`, and `changes/zone` with that token answers an empty list when nothing changed. The sync does not use it, because a full listing of a family album is one or two requests a day.
* **Which file.** The sync stores the largest upright JPEG the server can read without new software: the edit of an edited photo (`resJPEGFull` on the asset, **unverified**), else the original when it is a JPEG with EXIF orientation 1 (the dithering does not read EXIF orientation), else `resJPEGFull` of the master, else the medium JPEG of 2048 pixels. An iPhone photo therefore arrives as a JPEG of 2048 x 1536, which covers the photo area of 1200 pixels wide with room to crop. GD in the image cannot read HEIC, so no HEIC is ever downloaded and the image needs no HEIC support. Using the HEIC originals would need ImageMagick with libheif (or libvips) in the image and a conversion step; that is only worth it when 2048 pixels turn out too small.
* **Sync.** `php artisan sync-photos` runs every night at 04:30 local time. Each album syncs on its own (`App\Photos\Actions\SyncAlbumAction`): new photos are downloaded to `photos/<key>/<asset id>.jpg`, a photo whose file changed (another checksum, such as after an edit) is downloaded again, a photo that left the album is deleted with its row, and the rest stays. A download is complete or not at all (written next to the photo, checked for size and JPEG, then moved). It prints a line before every download and deletion and a summary per album. A full sync of the 7 photos took about 7 seconds and 14 MB; a sync without changes about 4 seconds (three requests).
* **Safety.** A listing that fails, that holds nothing, or that lists fewer items than the count, changes nothing: an empty answer counts as a failure, never as an empty album. To stop showing an album, remove it from `photos.albums`. A failing album keeps its photos and does not stop the others. A download that fails keeps the earlier copy of that photo and is tried again the next night.
* **Cleanup.** After the albums, `App\Photos\Actions\SyncPhotosAction` deletes the photos of albums that are no longer in `config.yaml`, and every file in `photos/` that no album owns (a file put there by hand, a leftover of a cut download). The sync owns the folder completely. The cleanup only runs when `config.yaml` itself is valid and every album in it was read in this run. So a mistyped link (that album fails to resolve), a broken `config.yaml` (the last valid copy applies) or an iCloud outage never deletes anything. Until the cleanup runs, the frame already ignores albums that left `config.yaml`. Removing the last album from a valid `config.yaml` deletes all photos.
* **Stored data.** `photo_albums` holds per album the key, the name, the skipped videos, and the last sync, change and error. `photos` holds per photo the album, the asset id, the fingerprint, the file, the rendition and its checksum, the size in pixels and bytes, when it was taken (`assetDate`) and when a sync first found it. Dithered photos in `frames/photo-cache/` are keyed by the content of the file, not by the photo, so a deleted photo needs no cleanup there: `prune-data-disk` deletes cache entries that were not used for `storage.keep_weeks`.
* **On the frame.** `App\Photos\FramePhotos` gives the photos of the albums in `config.yaml` whose file exists, in the order they were taken, the same fingerprint once; without any it gives the sample photos of `server/resources/scenarios/photos/`, as before. A photo is named `album/<key>/<file>` in `FrameData`; the screen theme loads it from `/album-photos/`, which serves only files inside `photos/`.
* **Status.** The Photos block of the preview index lists each album of `config.yaml` by name (or "Album 2" before its first sync) with its photos, skipped videos, last successful sync, last change and last error (red while newer than the last success), and the number of photos of removed albums that wait for the cleanup. Never a link.
* The photos show people, not landscapes.

### Face detection

* **Where.** The MediaPipe face detector (`@mediapipe/tasks-vision` 1.2.3, the full range BlazeFace model) runs in the Chrome container, on the CPU through WebAssembly. Chrome opens `/face-detection` of the app, which loads the script and the runtime from the npm package (`server/node_modules`, installed when the image is built, about 30 MB) and the model from `server/resources/face-detection/blaze_face_full_range.tflite` (1 MB, Apache 2.0, from Google's model storage), all through `/face-detection/files/`, which serves only those files. The photos go from the app to the Chrome container and nowhere else. No content delivery network, no cloud service, no new container.
* **How.** The full range model alone finds faces down to about 4% of the photo. It runs on the whole photo (scaled to 2048 pixels on the long side) and on overlapping square tiles of 60% and 35% of the short side, so faces further away are found too. Hits that overlap are one face: the score weighted mean of their boxes, with the best score. Faces with a score of at least 0.5 are kept. The short range model was tried and dropped: it missed small faces and gave false hits at 0.3 to 0.45.
* **Measured** in December 2026 on the 7 photos of the owner's album and the 14 sample photos, on a Mac (Apple silicon) with the Chrome container of the repository: 0.6 to 0.9 seconds per photo (1.5 for one sample), plus about a second per batch to load the model. The NAS (Celeron J4125) is expected to be several times slower **(unverified)**; that is fine for a nightly job. Of the 13 faces in the 7 real photos 11 were found: a child in profile and an adult in a hat looking sideways were found thanks to the tiles; a woman with a hat looking down and a toddler, both small, in a photo of three people walking towards the camera were missed. False hits: 4 tiny boxes on a lit pinball machine and 1 in a bookcase, all far below the 3% rule of the crop. In the samples: all 24 faces of the group photo that look at the camera, the three hikers, the four people in the restaurant (one covering her face), and every portrait; a few tiny false hits in two landscape photos.
* **Stored** in `photo_faces`, one row per photo by its frame name: the faces as boxes relative to the photo (0 to 1) with their score, the size of the photo, the time per photo, an error, when it ran, which detector (`App\Photos\Faces\ChromeFaceDetector::version()`: package version, model and settings) and the size and modification time of the file (a photo downloaded again after an edit gets searched again).
* **When.** `sync-photos` searches the new photos right after the sync. `php artisan detect-faces` searches every photo without faces of its current file and of the current detector, or whose last search failed, in batches of four per page; `--all` searches every photo again. A new detector version therefore searches everything again at the next run. A detector that cannot run (Chrome down) never fails the sync: those photos wait for the next run.
* **Never in a render.** A render only reads `photo_faces`. A photo without faces is cropped as a photo without faces; a database without the table counts as no faces.

### Crop and portrait rule

`App\Photos\Crop\PhotoCropper` takes the photo size, the faces and the photo area and returns the crop rectangle in pixels of the photo, with the faces kept, left out and ignored, and a reason when the photo is skipped. `App\Photos\Crop\FramePhotoCrops` feeds it the size and the stored faces.

* **The photo area** is 1200 pixels wide and 684 to 705 pixels high (it follows the band and the calendar); the band covers its bottom 106 pixels. A render crops at the height it measured. The choice and the photo page judge a photo at 1200 by 690.
* **No zoom.** The crop is always the largest window of the area's shape that fits in the photo: the full width of a portrait photo (1536 by 883 of a 1536 by 2048 photo), the full height of a wide one. The photos are only a little larger than the area, so zooming in would mean upscaling. The rule only chooses where the window sits.
* **Faces.** Faces smaller than 3% of the photo's short side do not count (people far away, and the false hits seen). The main faces are those of at least 40% of the area of the largest face. Each gets a head box: the face box widened by 20% on each side, with 60% of its height added above for hair and 25% below for the chin. The window holds every head box above the band, with 40% of the free height above the faces and 60% below. When the head boxes do not fit, the bare face boxes are tried. Smaller faces join when they still fit; the others are left out.
* **Without faces** (none found, or not searched yet) the window is centred and sits at 35% of the free height from the top, a little above the middle.
* **Skipped photos.** A photo is skipped when its main faces do not fit together above the band (two people far apart in a portrait photo), when its face is larger than the area (a close up), or when the window is narrower than the area divided by 1.25 (the photo would be enlarged too much). A portrait photo is therefore used when all its main faces fit in the window and skipped otherwise, as planned; a landscape photo follows the same rule. Section 9 named no other treatment (such as a blurred background beside the photo), and none was built. On the 7 real photos one is skipped: a woman and a child on the ground, too far apart vertically for a window of 883 of 2048 pixels.
* The rectangle goes into the dithering and into the key of the dither cache; the mid tone lift and the dithering stay as they are. The screen theme places the photo with the same crop (stretched by at most a few percent, because it uses the nominal height). `render.json` holds the crop of every render.

### Choice

* `App\Photos\Actions\ChooseFramePhotoAction` is the only place that decides the photo. The photos are the usable ones: not hidden, not skipped. When no album photo is usable, the usable sample photos; when none of those either, every sample photo.
* **Without repeats.** A device frame draws: a round shows every usable photo once in a random order, then the next round starts, never with the photo shown last. The draw is stored per slot (`photo_showings`: the slot or button moment, the photo, its key and the round), so the same slot rendered again shows the same photo; it is seeded by the slot, so the same history gives the same draw. A photo added during a round joins that round, a removed or hidden photo drops out, and a slot whose stored photo became unusable draws again. A button press is a draw of its own and never the photo of the slot frame before it when there is another one. Rows are never pruned (about 6,000 a year).
* The time travel page never stores a draw: it shows the photo a device frame showed in that slot, or else steps through the usable photos by the hour.
* **Never show this photo.** The photo page has a button per photo; it stores the key of the photo in `hidden_photos` (the fingerprint of the original for an album photo), so the flag survives a sync, a new download after an edit and the same picture in another album. The photo stays in the album and on the photo page, with a button to show it again.

### Photo page

`/preview/photos` lists every photo the frame chooses from: the photo with its faces (kept, left out, too small) and its crop, the part under the band, the crop as it goes to the frame dithered at 1200 by 690, whether it is usable, skipped (and why) or never shown, its faces and when they were searched, the crop rectangle, when a device frame last showed it, and the button. A summary at the top lists the skipped and hidden photos and the photos not searched yet.

* Not built now: a choice by season or year.

Faces are the hardest subject for six inks, because skin tones are mixed from red, yellow, white and black dots. Milestone 1 therefore tests with freely licensed photos of people from the internet.

## 10. Widgets

Each widget is one class in `App\Frame\Widgets\Providers` with one method. It receives the local moment, the weather (null when there is none or it is too old), the last battery voltage, the shopping list and the garbage collections (null when there are none or they are too old), and returns nothing, or a score from 0 to 100 plus the values to show. `App\Frame\Actions\GatherWidgetCandidatesAction` asks every provider; `App\Frame\Actions\ChooseBandAction` picks the band.

* **Score ranges.** Urgent is 80 to 100. Relevant is 40 to 79. Filler is below 40.
* **Band.** Four columns. Weer is always in column one. Batterij takes the last column when it applies. The highest totals fill the other columns.
* **Stability.** A widget that the previous device frame showed gets 5 extra points (not the pinned ones). The previous frame is the latest stored device frame before this one, a slot or a button press, on the same local day or the day before; its snapshot lists which widgets it showed. A widget that scores more than 5 points above a shown one takes its place; one that scores up to 5 points more does not.
* **Ties.** Among equal totals the widget that was shown wins, then the one earlier in the column order.
* **Order.** The columns follow a fixed list, not the score, so a widget does not jump between columns: Weer, Waarschuwing, Regen, Wind, Afval, Morgen, Zonkracht, Jarig, Boodschappen, Vanavond, Lucht, Pollen, Zon, Maan, Daglicht, Batterij (`App\Frame\Widgets\WidgetKind`). The six design scenarios follow the same order.
* **Fillers.** Zon, Maan and Daglicht always return something at a low score, so the band is never empty.
* **Empty values.** Weer renders without data: a dash for the temperature, "min. – · max. –" and the cloud icon. The other weather widgets disappear. The time travel page and a failed source use the same behaviour, so a frame without weather shows Weer, Zon, Maan and Daglicht (and Jarig on a birthday).
* **Thresholds** live in `config.yaml` (`widgets`, section 8). Scoring logic lives in code with tests.
* **Snapshot.** A device frame stores every candidate with its score, its bonus and whether it was shown, and the weather, the shopping list and the garbage collections it read, in its `snapshot.json`. The time travel page replays them and says when each was fetched (the list as a count).

| Widget | Appears when | Score |
|---|---|---|
| Weer | Always, column one | Pinned |
| Batterij | Below `battery.widget_below_mv` (3500 mV), last column. A placeholder for battery step 1 (section 14) until milestone 10. `App\Device\Battery` holds the rule, shared with the battery notification (section 15) | Pinned |
| Waarschuwing | A KMI warning, code geel or higher, that holds now or starts within 24 hours. The most severe one, the earliest among equals | Geel 95, oranje 98, rood 100 |
| Afval | The next collection day, from `garbage.days_before` (1) days before it. Never on the collection day itself | 80 the day before, 90 from `garbage.evening_from_hour` (18:00) that day; 60 on earlier days when `days_before` is more than 1 |
| Regen | At least `widgets.rain.minimum_mm_per_hour` (0.1) on the radar in the next 2 hours. Only when the radar covers the whole 2 hours | 80, plus 3 per mm per hour of the heaviest step, at most 89 |
| Wind | The strongest wind now or in the next 6 hours from `widgets.wind.from_beaufort` (5) | 50 at the bound, plus 6 per Beaufort above it, at most 79 |
| Morgen | From `widgets.tomorrow.from_hour` (17:00) | 45, or 60 when tomorrow has rain from the light rain amount, heat, frost, snow or wind from the wind bound |
| Zonkracht | The highest UV index of the rest of today from `widgets.uv_index.from_index` (6) | 50 at the bound, plus 5 per step above it, at most 79 |
| Jarig | On the birthday of anyone in the list | 70 |
| Boodschappen | From `groceries.minimum` (1) to `groceries.maximum` (15) open items | 65 at the minimum falling in a straight line to 40 at the maximum, rounded |
| Vanavond | Never: not connected | |
| Lucht | European Air Quality Index from `widgets.air_quality.from_index` (61, "slecht"); from OpenWeatherMap that is its index 4 and 5 | 50 at the bound, plus 1 per 2 index points, at most 79 |
| Pollen | A plant of `weather.pollen` at `widgets.pollen.from_level` (hoog) or higher | Laag 40, matig 45, hoog 55, zeer hoog 65 |
| Maan | Always | Full and new moon 35, a quarter 20, otherwise 10 |
| Daglicht | Always | 15, plus 2 for every day closer than 10 days to a solstice (35 on the day) |
| Zon | Always | 25 |

A warning always outranks rain: the highest rain score plus the bonus (94) stays under code geel (95).

The texts, in Dutch as in the catalogue:

* **Weer**: the temperature now (`8°`, frost as `−2°`), the icon of the condition now (the night icon while the sun is down) and "min. 3° · max. 10°" for today.
* **Waarschuwing**: title "Opgelet", the code ("Code oranje") and when: "wind vanaf 16 u", "wind morgen vanaf 6 u", "wind tot 22 u", "wind tot morgen 4 u", or only "wind" without an end. The types: wind, regen, sneeuw of ijzel, onweer, mist, koude, hitte, stormtij.
* **Regen**: the start and the end of the rain inside the 2 hours ("15:30 – 16:40", kept on one line, so the fit rule shrinks it), the bars and the scale from the moment of the frame to 2 hours later ("15 u", "17 u"). Each bar shows the heaviest radar step it overlaps. A dry bar is the lowest bar of the design (5 pixels); rain grows on a log scale to 32 pixels at 10 mm per hour, and from 2 mm per hour a bar is a high (solid blue) bar. **Options**: `widgets.rain.bar_minutes` gives 12 bars of 10 minutes (the step of the KMI radar, the default, the owner's choice) or 8 bars of 15 minutes (as designed). Twelve bars cannot fill the 172 pixels of the widget in whole pixels with the gap of 4, so they are 10 pixels wide and centred (164 pixels), and the scale below takes the same width, so its labels line up with the first and the last bar; a low bar of 10 pixels is wide enough for the light blue mix. The fit rule shrinks the time from 29 to between 25 pixels ("20:00 – 22:00", the widest) and 28 pixels ("23:50 – 0:40"); it never breaks. The bands page shows both options and the widest times.
* **Wind**: "5 Bft uit het westen" (eight directions), and "rukwinden 60 km/u" when the source has gusts.
* **Morgen**: tomorrow's maximum and icon, and "droog", "droog en zonnig", "zonnig en heet", "6 mm regen", "2 mm onweer" or "sneeuw".
* **Jarig**: the names, joined with a comma.
* **Afval**: the waste types of the collection day, joined with a comma ("PMD", "PMD, Papier en karton"). No sub line: "vanavond buiten" was removed on the owner's request.
* **Boodschappen**: up to three items by name, one per line, in the order of the list ("weinig" in the catalogue; the widget has three lines). Four or more items show as a count, "12 op de lijst" ("veel"). A name never wraps and never breaks inside a word, and free lines stay empty. A name too wide at 24 pixels shrinks one pixel at a time, down to 18 pixels (the floor of the fit rule for widget values), and all names of the widget take the smallest size that was needed, so the list reads as one list (`fitNames` in `components/frame/page.blade.php`, measured in the Chrome that renders, so the same names give the same result every time). A name too wide at 18 pixels is cut with an ellipsis by `text-overflow` (`.wv2.lines` in `frame.css`). Most Dutch compound words up to about 19 letters ("Zonnebloempitten") fit whole that way. The Chrome of the frame (headless shell 159) has no hyphenation dictionary: `hyphens: auto` with `lang="nl"` breaks nothing, so breaking at a syllable was never an option without a dictionary on the server. A name at 18 pixels survives the ink snap with whole strokes (the ink theme draws `.wv2` at optical size 9).
* **Lucht**: Goed, Redelijk, Matig, Slecht, Zeer slecht or Extreem slecht.
* **Pollen**: "Gras: hoog", or "Berk, gras: hoog" when several plants share the highest level.
* **Maan**: the phase (Nieuwe maan, Wassende maan, Eerste kwartier, Volle maan, Afnemende maan, Laatste kwartier); "wassende maan" or "afnemende maan" under a quarter, "heldere nacht" under a full moon when the forecast from 21:00 to midnight is clear.
* **Daglicht**: "8 u 13" and "2 min korter dan gisteren", "1 min langer dan gisteren" or "even lang als gisteren".
* **Batterij**: a percentage on a straight line from the cutoff (0%) to `battery.full_mv` (100%). A lithium cell does not follow a straight line, so this is a rough value until milestone 10.

### Sun, moon and daylight

`App\Astronomy\Sun` calculates sunrise and sunset with the algorithm of the NOAA solar calculator (the upper edge of the sun on the horizon with refraction, a zenith of 90.833 degrees) for `location` in `config.yaml`, in local time, so the clock changes need nothing. `App\Astronomy\Moon` calculates the moments of the four main phases with Meeus, chapter 49, without the small planetary terms; a main phase names the local day it falls on, the days between are waxing or waning. Against timeanddate.com for Brussels, sunrise and sunset agree to the minute on the solstices, the equinoxes and the clock change days, the day length to 8 seconds, and every main phase of 2027 to 93 seconds (the reference rounds to the minute). No package is needed.

**Zonkracht** shows the UV index as a black number. The lenses of the sunglasses icon carry the colour of the usual UV scale: green for 1 to 2, yellow for 3 to 5 (with the black frame of the glasses around it), orange for 6 to 7 (the light orange mix), red for 8 to 10 and violet for 11 and more (the violet mix of red and blue). `WidgetAccent::fromUvIndex()` holds this mapping. The widget appears from `widgets.uv_index.from_index` (6), and the colours cover the whole scale, so a lower bound needs no other change. The widget has no sub line.

**Zon** draws a dotted arc over a horizon line, with sunrise and sunset below. `App\Frame\Widgets\SunArc` decides every pixel at the rendered size of 170 by 56: dots of 4 by 4 pixels without corners at even steps along the arc, and a yellow sun with a black ring whose centre lies on the arc at the share of the day that has passed (on the left end of the arc at sunrise, on the top at solar noon, on the right end at sunset). The dots next to the sun leave a small clear ring. Before sunrise and after sunset the widget shows no sun, because a sun on the end of the arc would look like sunrise or sunset itself.

**Luchtkwaliteit** colours the body of the mask icon by the European Air Quality Index: green up to 20 (good), yellow up to 60 (fair and moderate), orange up to 80 (poor), red up to 100 (very poor) and violet above (extremely poor). The outline and the two inner lines stay black. `WidgetAccent::fromAirQualityIndex()` holds the mapping. The widget appears on bad days only, from `widgets.air_quality.from_index` (61). The index comes from the OpenWeatherMap integration in Home Assistant (section 7): its 4 becomes 70 (Slecht, orange), its 5 becomes 90 (Zeer slecht, red), so OpenWeatherMap never reaches violet.

**Pollen** colours the filled flower head of its icon in the colours the KMI gives the level: laag yellow (with the black outline of the flower head around it), matig orange (the light orange mix), hoog red, zeer hoog violet (the violet mix) (`WidgetAccent::fromPollenLevel()`). That is one step warmer than Zonkracht and Lucht for the same word, the exception to the shared severity colours (section 6), so the frame matches what the KMI site shows. The KMI gives a level per plant as a colour of its own scale, not as grains per cubic metre, so there are no thresholds per plant: KMI yellow is laag, orange matig, red hoog and purple zeer hoog; green (none), `active` (the season runs without a level) and `none` name no level. The plants to watch are the ones listed under `weather.pollen`.

**Afval**, **Jarig** and **Batterij** have no sub line: the title and the value say enough.

The grocery range exists for a reason. A long list means the shopping trip is already planned. One to three items means things that were not found in the shop, and that is when the frame should remind the family. So both bounds decide whether Boodschappen appears, and the score falls from the minimum to the maximum: two items score 63, twelve score 45 (with the defaults), and a list longer than the maximum does not appear at all. A short list beats Pollen and Morgen on an ordinary evening; a long list still beats the fillers on a quiet day. Completed items never count, an empty list and a failing source mean no widget.

Afval scores urgent, so it nearly always gets a column the day before a collection. The score rises in the evening, when the bins go out. On the collection day itself Afval does not show: the bins are out by then, and the next collection day counts. Days are counted on dates, so the clock change needs nothing. Several types on one day show together.

No calendar based widgets exist, with birthdays as the only exception. This rule from the brief stands.

## 11. Date cards

* The server picks **one card per day** at the first device render of the day and keeps it (table `date_cards`, `App\Frame\Actions\KeepDateCardAction`). Every later render of that day, a button press included, shows the stored card, so the card does not change during the day when the forecast or `config.yaml` changes. Weather cards use the forecast of that first render for the whole day. A change to `config.yaml` shows on the device from the next day on.
* The time travel page shows the stored card of a day when a device frame stored one, and otherwise what the rules give. The year page always shows what the rules give. Neither ever stores a card. Stored cards are a few bytes per day and are not pruned.
* **Rule types** (`App\Frame\DateCards\Rules`): a fixed date, a date range (also over New Year), days relative to Easter, the nth weekday of a month, the first weekday on or after a date, a weekday on a day of the month (Friday the 13th), days after another rule, the day the clock moves (from the timezone), the day of a solstice (calculated, Meeus chapter 27), a personal date from `config.yaml`, a date moved per year in `config.yaml`, a forced date and a weather condition. Easter is calculated with the anonymous Gregorian algorithm, so no PHP extension is needed.
* **One place.** `App\Frame\DateCards\DateCardRules` lists every card with its rule and its priority. `ChooseDateCardAction` takes the rules that apply on a local day; the highest priority wins, no rule means the ordinary card. Every priority is unique, so a tie cannot happen. Tests check that every card has exactly one rule, that the priorities follow the order below, and that every rule only falls on day numbers and months its drawing was made for (every day of 2024 to 2040, with and without each weather).
* **One day per card.** Every card covers one day, except the Christmas steps (7 to 30 December, the only cards that last several days). The one exception the owner made: New Year shows on 31 December and on 1 January. Halloween is 31 October, Easter is Easter Sunday and carnival is carnival Sunday.
* **Precedence.** The default numbers follow one rule: a family birthday wins, then the wedding day, then one day cards, then the Christmas steps, then weather, then the plain card. Among the one day cards a race beats Easter Sunday, and Easter Sunday and Halloween beat "Uur verzetten": Easter and the clock change both fall on 28 March 2027 and Easter wins, Halloween and the clock change both fall on 31 October 2027 and Halloween wins.
* **Personal dates** live in `config.yaml`: `family: true` on a birthday marks someone who lives in the house (only they get the birthday card, everyone in the list gets the cake in the calendar), and `wedding_day` gives the Trouwdag card. A date on 29 February falls on 28 February in other years, as in the calendar.
* **Overrides** in `config.yaml` (`date_cards`, section 8): `off` switches cards off, `moved` gives the real date of a race or of carnival Sunday in one year, `forced` shows a card on a date whatever else applies (priority 1000). A moved or forced date must fit the drawing of its card, because the drawing keeps clear only of the text of its own days and months; the check names the days the drawing allows.

| Card | Name | When | Priority |
|---|---|---|---|
| Forced card | any | `date_cards.forced` in `config.yaml` | 1000 |
| Verjaardag in huis | `verjaardag-in-huis` | a birthday with `family: true` | 100 |
| Trouwdag | `trouwdag` | `wedding_day` | 95 |
| Kerstavond | `kerstavond` | 24 December | 91 |
| Sinterklaas | `sinterklaas` | 6 December | 90 |
| Nieuwjaar | `nieuwjaar` | 31 December and 1 January | 89 |
| Driekoningen | `driekoningen` | 6 January | 88 |
| Valentijn | `valentijn` | 14 February | 87 |
| 1 mei | `1-mei` | 1 May | 86 |
| 21 juli | `21-juli` | 21 July | 85 |
| Wapenstilstand | `wapenstilstand` | 11 November | 84 |
| Moederdag | `moederdag` | the second Sunday of May, and 15 August | 83 |
| Vaderdag | `vaderdag` | the second Sunday of June | 82 |
| Eerste schooldag | `eerste-schooldag` | the first weekday on or after 1 September | 81 |
| Ronde van Vlaanderen | `ronde-van-vlaanderen` | the first Sunday of April, movable per year | 80 |
| Parijs-Roubaix | `parijs-roubaix` | one week after the Ronde (also after a moved Ronde), movable per year | 79 |
| Pasen | `pasen` | Easter Sunday | 78 |
| Carnaval | `carnaval` | carnival Sunday, the Sunday before Ash Wednesday (49 days before Easter), movable per year | 77 |
| Halloween | `halloween` | 31 October | 76 |
| Kortste dag | `kortste-dag` | the local day of the December solstice (21 or 22 December) | 75 |
| Langste dag | `langste-dag` | the local day of the June solstice (20 or 21 June) | 74 |
| Pi-dag | `pi-dag` | 14 March | 73 |
| 1 april | `1-april` | 1 April | 72 |
| 4 mei | `4-mei` | 4 May | 71 |
| Vrijdag de 13e | `vrijdag-de-13e` | every Friday the 13th | 70 |
| Uur verzetten | `uur-verzetten` | the day the clock moves in the timezone of the schedule | 69 |
| Kerst stap 7 | `kerst-stap-7` | 25 to 30 December | 47 |
| Kerst stap 6 | `kerst-stap-6` | 22 and 23 December | 46 |
| Kerst stap 5 | `kerst-stap-5` | 19 to 21 December | 45 |
| Kerst stap 4 | `kerst-stap-4` | 16 to 18 December | 44 |
| Kerst stap 3 | `kerst-stap-3` | 13 to 15 December | 43 |
| Kerst stap 2 | `kerst-stap-2` | 10 to 12 December | 42 |
| Kerst stap 1 | `kerst-stap-1` | 7 to 9 December | 41 |
| Sneeuw of vorst | `sneeuw-of-vorst` | snow forecast, or a maximum below 0 degrees, November to March | 26 |
| Zware regen | `regendag-zwaar` | from 20 mm of rain in the day | 25 |
| Regendag | `regendag` | from 10 to 20 mm | 24 |
| Lichte regen | `regendag-licht` | from 5 to 10 mm | 23 |
| Herfstwind | `herfstwind` | wind from 6 Beaufort, September to November | 22 |
| Warme dag | `warme-dag` | a maximum above 25 degrees, May to September | 21 |
| Gewone dag | `gewone-dag` | every other day | 0 |

The weather cards only apply in the months their drawings were made for. In the years 2026 to 2035 the calendar cards meet on 21 days. The Ronde van Vlaanderen falls on Easter Sunday in 2026 and 2029 and wins, as Parijs-Roubaix does on Easter Sunday 2031 and 2034. On 1 April 2029 and 2035 the Ronde also beats "1 april". Easter beats Uur verzetten in 2027, 2032 and 2035, Halloween beats it in 2027 and 2032, and the shortest day beats the Christmas tree every year.

The drawings still declare the wider dates they were made for (Halloween 25 to 31 October, New Year 31 December to 2 January, Easter and carnival any day of their months). A wider declaration is always safe, and the drawings were not touched.

Since milestone 6 the first device render of a day gives the rules the forecast of that day from the weather model (section 7), and `date_cards` keeps it with the card. `WeatherReport::dayWeather()` turns the day's forecast into `DayWeatherData`: maximum temperature, rain in mm, snow in cm, wind in Beaufort (from the day's mean wind). KMI gives no snow amount, so a day with snow or sleet as its condition counts as 1 cm. Without weather (no answer, or older than 3 hours) the day gets no weather card. The scenarios, the year page and the tests supply a forecast themselves. The thresholds live in `config.yaml` (`date_cards.weather`) with the start values above. The rain amounts are a proposal until real forecasts have been seen; KMI gives the day's rain in whole mm.

Rain has three cards, chosen by the amount forecast for the day: `regendag-licht`, `regendag` and `regendag-zwaar`. They are black cards with rain only: the same four drops in a loose zigzag down the right column, with air between them. The level shows in the size of the drops, not in their number. Light rain has small white drops (14 pixels high), rain bigger white drops (24 pixels), heavy rain the biggest drops (36 pixels) in solid blue with a white edge and a small white shine, so the blue reads on black. A small blue drop would disappear on black, so the two lighter levels stay white.

### Layout and drawings

* **One height.** Every card is 192 pixels high, ordinary or special, so the card never changes the height of the band. A widget that needs more makes the whole band taller, the card included.
* **Ordinary day.** A black card with the weekday, the day number at 112 pixels and the month, centred.
* **Special day.** The same black card (red for 1 mei and Valentijn, the flag for 21 juli) with the text on the left at the same sizes (month 24 pixels) and one drawing on the right. The drawing never comes closer than 6 pixels to the text, nor to a card edge unless it runs off that edge on purpose (snow on the ground, a hill, the flag, the brim of the 1 mei helmet). Each drawing names the days and months it can fall on, and keeps clear of the widest weekday, day number and month among them (`App\Frame\DateCards\CardText` holds the measured text boxes). A wide number such as 28 leaves a narrow, tall space; 1 mei leaves almost the whole card.
* **Christmas** grows one tree on the right: a small tree from 7 December, a larger one, full size, the first baubles, all baubles, the star, then lights and presents on kerstavond and snow from 25 to 30 December. The tree is light green (a mix of yellow and green) with solid green shadows under the tiers and white snow on the branch tips, because solid green hardly shows on black.
* **How drawings are made.** Each drawing is a PHP class in `App\Frame\DateCards\Drawings` that paints a canvas of 196 by 196 pixels with circles, polygons, lines and hand placed pixels. A pixel belongs to a shape when its centre lies inside it, so every pixel is decided in PHP and nothing is left to anti aliasing. Paints are the six inks or mixes from `inks.mixes`. The ink theme gets the six inks pixel by pixel (a mix becomes its tile), the screen theme gets flat colours (a mix shows its target colour). The output is the same for the same input, and tests check that for every drawing, together with the distance to the text.
* **Review.** `/preview/date-cards` shows every card; `php artisan render-date-cards` renders it and writes the review sheet. `/preview/year` shows the card of every day of a year (section 12).

## 12. Preview and testing without hardware

* **Frame page.** Shows a frame in screen colours and in simulated ink colours, next to the design image where one exists.
* **Time travel page.** The frame of any moment, and why its band holds what it holds (`/preview/time-travel?date=2026-12-08&time=15:00`; `time` takes seconds for a button press, and the older `hour` still works). The moments it steps through are the slots of the schedule and the stored device frames between them (button presses); `App\Preview\TimeTravel\TimeTravelTimeline` lists them. The arrow keys step to the previous and the next moment, Shift with an arrow to the previous or the next moment where the picture changes: another day or date card, another widget in the band, another photo (only between two device frames, since the photo of a built moment changes every hour), or the switch between a replayed and a built frame. A week grid shows every slot of the week: where a device frame starts, where the panel still showed an earlier one, where the page builds the frame, the moments after now, the button presses and the changes. It renders nothing: a replayed moment reads the snapshot of its device frame, and a built moment depends on its day only, so one gathering of candidates per day is enough. A date and time field jumps anywhere, also at night. For a moment that a stored device frame covered (the latest slot or button press at or before it, on that day or the day before), the page replays the snapshot of that frame, so it shows exactly what the panel showed: calendar, date card, weather and widgets. A moment after now only replays the frame of exactly that slot, when it was rendered ahead. Otherwise the page builds the frame: the calendar of that moment from the stored events, the holidays and the birthdays, the date card a device frame stored for that day or else the card the rules give without weather (it never stores a card itself), no weather (Weer shows empty values, and only Zon, Maan, Daglicht and Jarig appear) and the photo the hour gives. The picture renders through its own address (`/preview/time-travel/frame`), so the page and its explanations show at once and the picture follows when Chrome is done; a picture already rendered for the same data is linked directly. On a wide window the frame stands on the left, scaled to fit under the moment bar (at most half size, 600 by 800 points), with the band and the other widgets in a column on the right; "Real size 1:1" and the real size mode switch to one column with the 1:1 viewer, and a narrow window always shows one column. The scaled frame shows a half size copy on a screen of one pixel per point (every 2 by 2 pixels averaged in linear light by `App\Preview\TimeTravel\WriteHalfSizePreviewAction`, made on the first request for it), because a browser that scales a dithered picture itself makes the dots shimmer and turn darker; on a screen of two pixels per point the full picture lands pixel for pixel. The page draws the band at 1:1 in the ink theme with its canonical inks swapped for the colours of the "Ink (adapted)" picture (`App\Preview\TimeTravel\AdaptInkColoursAction`, from the measured palette adapted to white), so it matches the frame next to it, with the reason for each column (pinned, or the score, the stability bonus and the place), and then every other widget of the catalogue (`App\Preview\TimeTravel\ExplainWidgetsAction`): first the candidates that lost on score, drawn as the frame would draw them, closest to the lowest total in the band first, with the points they missed, a tie or the stability bonus that kept another widget in; then the widgets whose provider had nothing, as an empty shell with the reason (below its threshold, outside its hours, nothing to report, no data, a missing source, not connected), read from the same input the providers read and the thresholds of `config.yaml` as they are now. A device frame stored before the scores were kept shows its band without reasons. It never asks Home Assistant: when the six weeks run past the stored range, or start before the range of the last refresh, the page says so above the frame. Each render keeps its data in `snapshot.json` next to it and is reused while that data stays the same.
* **Bands page.** `/preview/bands` shows how the band chooses its widgets, for invented weather situations (`App\Frame\Widgets\BandSituations`): a heat wave with a high UV index and a code geel, a storm with code oranje, heavy rain soon, a calm winter day at full moon (with the stability bonus of a previous frame), pollen season the evening before a hot day, bad air quality, a birthday with a low battery and wind, a long shopping list, a short one, a collection tomorrow evening, two collections on one day, and a short list with a collection tomorrow and rain. Together they show every widget that has a provider. Each band is the frame's own date card and widgets at 1:1, in the ink theme, drawn by the browser, with the score, bonus and total of every candidate next to it. Below them the page shows the rain widget with bars of 10 and of 15 minutes, the rain widget for light rain, a shower, a downpour and the widest times, the pollen widget at its four levels, Boodschappen at several lengths of the list (long compound words, a long phrase, two and three items with a long name, and the count), Afval with one, two and three types and an unknown type, and the score of Afval for one collection from the weekend before to the collection day itself, when it no longer shows. `php artisan render-device-frame <slot> --weather=<situation>` renders a real device frame with the weather of a situation, for a test; it leaves the stored weather as it was. The shopping list and the garbage still come from Home Assistant then.
* **Year page.** `/preview/year` shows the date card of every day of a year as real cards in the ink theme, in a grid per month at half size, or at 1:1. Each day shows its date, the card and its priority; ordinary days are grey. "Special days only" lists the other days at 1:1 with the rule name, the priority and the cards each one beat. Weather cannot be known for a year, so the year shows no weather cards, but one weather can be applied to every day, and a click on a day shows what that day gets with each weather. Below the year the page lists every rule with its priority. The cards are the frame's own Blade component in an inner page (`/date-card-year`), rendered by the browser: the drawings are pixel data from PHP and need no Chrome render on the server. A whole year takes about 0.6 seconds on the server (about 50 milliseconds for the rules, the rest for the drawings, which are made once per card and request). It stores nothing.
* **Scenarios.** Named sets of fake data. The six design frames are the first six; they keep their own fake widgets and render as before. A scenario may carry the forecast it stands for (`weather`), and a test checks that the rules give each of the six the card it shows. The weather situations of the bands page cover heavy rain, heat, a warning, a storm, pollen, bad air and a low battery; the grocery and garbage situations cover a long and a short list, a collection tomorrow and two collections on one day.
* **Device log and battery page.** Requests, errors, voltage, awake time and predicted days left. The log page (`/preview/device-log`) exists since milestone 2. It lists every request newest first, marks rows that need attention in red (a `503`, a failed previous wake, a previous wake below the battery cutoff, a brownout reset, failed wakes above zero), says why a sleep is 24 hours (with the voltage of that request) or one hour and links to the picture of the frame served. The battery page comes in milestone 10.
* **Tesserae simulator.** `php artisan simulate-device --tesserae` behaves like the Tesserae firmware for one wake (pairing when needed, frame request, download, status post), checks every answer against `docs/TESSERAE.md` and writes the frame back as a picture with their palette codes, so a wrong translation shows as wrong colours.
* **Device simulator.** `php artisan simulate-device` sends the same request and headers as the firmware, remembers the ETag and the result of the previous wake between runs like the RTC memory of the device (`--forget` clears them), checks the status, the headers and the 960,000 bytes, and turns the frame back into a picture. It exits with a failure when the answer breaks the contract or when the server has no frame, so it also works as a check.
* **Tests** cover frame packing, the schedule and sleep time, widget scoring, date card precedence, calendar layout (bars, overflow, event rules) and the contract.
* **GitHub Actions** runs the server tests and compiles both firmware programs on every change.

## 13. Firmware

Ruben has never written firmware, so this section explains the terms.

**First choice for the first days with the board: the Tesserae firmware.** The open source firmware of `dmellok/tesserae-device-firmware` (AGPL 3.0, ESP-IDF) lists our exact board and panel as verified on real hardware, and works the way ours does: deep sleep, a pull over plain HTTP, an ETag, a raw frame of 960,000 bytes. It also has a Wi-Fi setup page and a low battery screen. Ours compiles but has never run on hardware. So their firmware is flashed first (milestone 9), and our server answers it (section 4, `docs/TESSERAE.md`). Our firmware below stays unchanged as the fallback, together with our own contract.

What that choice costs, from reading their code:

* Two requests on an unchanged wake and three on a wake that paints, against one for our firmware. Each is a new connection; on the home network that is well under a second of radio time per wake.
* A button press shows its frame about 90 seconds later, after one extra short wake, because their frame request gives up after 10 seconds and a render takes longer.
* Their own low battery gate (3300 mV, resume at 3450 mV) replaces step 3 of section 14 and cannot be changed without building their firmware ourselves.
* Updates over Wi-Fi only come from their signed releases on their host (milestone 12 cannot offer our own builds to it), and only when our server offers one, which it never does.
* It releases very often (114 tags in five months). We pin v1.71.0 and only move on after reading the changelog.
* Their board file marks the EE02 battery reading and two of the three keys as unverified.

The rest of this section describes our own firmware.

* **Deep sleep** switches off the processor and the radio. Every wake starts the program again from the top. Only a small memory area stays powered, the **RTC memory**. The firmware keeps the ETag, the Wi-Fi access point and channel, and the result of the previous wake there. Disconnecting the battery clears it, which only costs one full download.
* **PSRAM** is extra memory on the board. The 960,000 byte frame does not fit in normal memory, so it goes there. The display library keeps its own copy of the picture there too.
* **Brownout** means the voltage dropped so far that the chip restarted. A weak battery under the load of the radio or a repaint causes it.
* A **partition table** divides the flash memory into named areas, such as the two firmware slots.

`firmware/README.md` explains the files, the build and every decision below in more detail.

Decisions:

* The firmware stays thin: wake, measure the battery, connect, fetch, switch the radio off, paint, sleep.
* **The starter is replaced.** It did compile: the library has both `Seeed_GFX display(Seeed_Product::Seeed_ePaper_13INCH3_C)` with `display.begin()` and `display.begin<Board_XIAO_ePaper_EE02, Config_Seeed_ePaper_13inch3_Colorful_T133A01>()`, which build the same board, driver and panel. The new firmware uses the second form. The starter's real problems were the missing contract headers, other sleep times and the battery switch described under **Pins**.
* **Painting.** The library keeps the picture in a buffer with exactly the contract format (4 bits per pixel, left pixel in the high bits, rows from the top, `TFT_EPD_*` codes). The firmware copies the frame into that buffer as it is and checks first that size, rotation and colour mode still match. The driver translates the six codes to the panel's own codes and turns any other value into white.
* **Pinned versions.** Platform pioarduino 55.03.313 (Arduino core 3.3.13, ESP-IDF 5.5.6) at its git commit, board `seeed_xiao_esp32_s3_plus`, Seeed_GFX2 at commit `024f8a5`, PlatformIO Core 6.2.0, Docker image `python:3.12.16-bookworm`. pioarduino because only it has a board definition for the XIAO ESP32-S3 Plus and pins every package exactly. Seeed_GFX2 at a commit because its only tag is older than the board header Seeed's 13.3 inch examples use.
* A 16 MB flash layout with room for two copies of the firmware is set from the start (Espressif's default 16 MB layout without the file system). This prepares updates over Wi-Fi.
* **Low battery.** Below a cutoff voltage the firmware still sends its request but does not download or paint, and reports `low_battery`. The voltage is a placeholder until the battery is chosen. A reading below 2500 mV counts as broken and never blocks painting.
* **Wi-Fi name, password and server address** are constants in `secrets.h`. The NAS has a fixed address and the network has a 2.4 GHz band, which is the only band the chip supports.
* **Updates** go over USB at first: connect the frame to the Mac and run one command. Updates over Wi-Fi are a later milestone.
* **Failures.** When Wi-Fi or the server fails, the device keeps the old picture, sleeps and tries again. It follows `X-Sleep-Seconds` whenever an answer carried it (a `503` carries one hour), and sleeps one hour when there was no answer. There is no retry logic and no error screen. The device reports the failure in the headers of its next request.
* **Waiting for the server.** The device waits up to 60 seconds for the first byte of the answer, because a render on request (button press, early device) can take 20 to 40 seconds on the NAS. The radio stays on meanwhile, which costs about as much as a repaint, but only on those rare wakes. Inside the body a pause of 5 seconds counts as a broken download.
* **Button.** A press wakes the device and asks for a new frame. The internal pull-up resistor of the chip does not stay active in deep sleep on its own. Seeed's EE02 schematic shows a 10K pull-up on the board (R36), which is enough on its own. The firmware still keeps the internal pull-up on through the RTC part of the chip as a backup, at a cost of a few microampere, until the board confirms the resistor **(unverified)**. A button that is held when the device goes to sleep does not arm the button wake, so a stuck button cannot wake the device over and over.
* **Pins.** The battery pin (GPIO1), its divider (1 to 2) and the button pin (GPIO2) come from community projects, and Seeed's EE02 schematic V1.0 shows the same **(unverified on the board)**. The schematic adds one thing the community projects miss: the divider sits behind a load switch on GPIO6 (net `ADC_EN`) with a pull-down resistor. The firmware switches it on only while it reads, so the divider does not drain the battery, and without GPIO6 the reading would be near 0 mV. The other two buttons are on GPIO3 and GPIO5. The panel supply sits behind a second load switch on GPIO43, which the library drives and which is off in deep sleep. All of these values live in `firmware/include/hardware.h`.
* **Test pattern program.** A second small program shows six colour bars, a corner marker and a bit order check, with the same paint code as the real firmware. It prints the battery reading and the three buttons on the serial port and tests the button wake. It settles the colour codes, the orientation and the pins before the real firmware runs.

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

1. **About two weeks before empty.** The server predicts the days left from the voltage history. The "Batterij" widget appears and Ruben gets a notification. Until milestone 10 both use one placeholder rule in `App\Device\Battery`: below `battery.widget_below_mv` (3500 mV). The notification adds a rough number of days: a straight line through the plausible voltages of the last 14 days (at least 2 days of history), down to `battery.cutoff_mv`.
2. **At a low voltage.** The server sends one last frame with a large "Opladen" notice and a sleep time of 24 hours. The panel then shows why it stopped.
3. **Hard cutoff in the firmware.** Below a slightly lower voltage the device never repaints, also when the server cannot be reached. A repaint that loses power halfway leaves a damaged picture until the next repaint, and a cell that is drained too far can be damaged for good. The device still sends its request, so the server logs the voltage, but it skips the download and reports `low_battery` with its next request. The server sees the same voltage and answers with 24 hours of sleep (section 5). The device log marks the `low_battery` report in red; it does not count as a failed wake. A reading under the plausible minimum (2500 mV) counts as broken in both the firmware and the server, so a wrong pin never stops painting.

The server reads the cutoff and the plausible minimum from `config.yaml` (`battery.cutoff_mv`, `battery.plausible_min_mv`, section 8), with the defaults in `config/frame.php`. They must equal `BATTERY_CUTOFF_MV` and `BATTERY_PLAUSIBLE_MIN_MV` in `firmware/include/hardware.h`. Both cutoffs (3300 mV) are placeholders until milestone 10 measures the battery.

The cutoff needs two values: the device stops below the cutoff and resumes only above a higher value, because a resting battery recovers a little and would otherwise paint, drop below the cutoff and stop again. Milestone 10 sets the real voltages.

The voltages are set in `config.yaml` and in the firmware after the battery is chosen.

## 15. Notifications and monitoring

* The server sends a notification through Home Assistant in two cases: the device has not called in for three hours during the day, or the battery reaches step 1.
* `notifications.service` in `config.yaml` names the notify service, such as `notify.mobile_app_<phone>` of the Home Assistant app. Without it nothing is checked, stored or sent. Notifications are off by default: both example configurations leave the line commented out, because a fresh install would otherwise send to a service that does not exist every five minutes. The owner keeps them off for now. The simulator's requests are device requests too, so a development machine never sets it; only the NAS does. `App\HomeAssistant\HomeAssistantNotifier` calls `POST /api/services/notify/<name>` with `title` and `message`.
* `php artisan check-notifications` runs every five minutes (`App\Alerts\Actions\CheckAlertsAction`, the conditions in `App\Alerts\AlertConditions`). Each condition notifies once: the first check that sees it stores an alert (table `alerts`) and sends it, later checks leave it alone, and the first check that sees it clear closes the alert, so the next time it holds notifies again. A send that fails stays open with its error and is tried again at the next check. Without a service the command says what would hold now.
* **Silent device.** Silence counts from the moment the device was told to come back (its last request plus the sleep the server gave it) and only within the schedule's hours (`schedule.first_hour` to `schedule.last_hour`, 07:00 to 23:00). A night and the 24 hours of sleep below the battery cutoff are therefore no silence. The condition holds from `notifications.silent_after_minutes` (180) of such silence and clears at the next request in the log. A device that never called in (a fresh install) is not silent.
* **Low battery.** The last plausible voltage is below `battery.widget_below_mv`, the rule of the Batterij widget (section 14). It clears only from 100 mV above that bound, so a reading that wavers around it notifies once.
* Nothing is sent outside the schedule's hours; an alert that opens at night is sent at the first hour.
* The texts, with the title "Familieframe":
  * "Het familieframe heeft zich al 3 uur niet gemeld. Het laatste contact was dinsdag 16 maart om 10:00." The hours follow `silent_after_minutes`; a value that is not whole hours shows as minutes.
  * "De batterij van het familieframe is bijna leeg (3495 mV, nog ongeveer 18 dagen). Laad hem binnenkort op." Without enough history the part with the days is left out.
  * `php artisan send-test-notification` sends "Dit is een testbericht van het familieframe. Meldingen werken." through `notifications.service`, or through `--service=notify.<name>` before that is set.
* Nothing monitors the server itself. Ruben notices when the NAS is down.

## 16. Docker and deployment

* The NAS is a Synology DS920+ with 8 GB of memory and an Intel Celeron J4125 (4 cores, x86 64 bit). It runs many other containers, so the memory limits stay modest. Chrome on the NAS is checked in milestone 3 **(unverified until the first deployment)**.
* One compose file (`deploy/docker-compose.yml`) with three services: `ink-web`, `ink-scheduler` (both from the same Laravel image, the second runs `php artisan schedule:work`) and `chrome` (`chromedp/headless-shell`, the same pinned version as local development, `shm_size: 1gb`). There is no queue. The scheduled commands do the work directly. `deploy/README.md` is the guide.
* **Image.** `docker/Dockerfile`, built from the repository root: FrankenPHP in classic mode (every request boots Laravel, as with PHP-FPM), PHP 8.5 with GD, intl and pcntl, the Composer packages without development packages, Node with Puppeteer and no Chrome, and the npm package of the MediaPipe face detector, which the app serves to the Chrome container (section 9). The base images are pinned by tag and digest. The config, route, view and event caches are built when a container starts, because they hold values from its environment. `FAMILIEFRAME_VERSION` is set at build time to the short commit hash and the build date.
* **Why FrankenPHP.** One process serves static files and PHP, so the container needs no process supervisor next to nginx and PHP-FPM. Classic mode keeps the request lifecycle of PHP-FPM; worker mode would keep the app in memory between requests, and the app was never checked for that. The Caddyfile has no `encode` directive, so nothing is compressed, and the frame response carries its own `Content-Length`, so it is never chunked.
* **Concurrency and timeouts.** A render keeps 2 to 3 requests busy at once: the request that waits for Chrome, and Chrome loading the page and the photo from `ink-web`. `ink-web` runs 12 PHP threads, enough for the 6 parallel renders of `render-frames` and the preview at the same time. The web server allows 10 minutes per response, PHP stops a normal page after 5 minutes, the device endpoint has no PHP limit, and Browsershot waits up to 60 seconds per screenshot.
* **Network.** Only `ink-web` publishes a port (`FAMILIEFRAME_PORT`, 8380 by default). Chrome is reached as `chrome:9222` over the compose network and loads the pages from `http://ink-web:8080`. The `ink-` prefix lets the services sit in a larger compose file next to other services, as on the owner's NAS. Chrome refuses a DevTools request whose `Host` header is a name other than `localhost`, so `App\Frame\Rendering\Chrome` resolves `CHROME_HOST` to an address once per Chrome object and connects to that address. An IP address or `localhost` is used as it is. A name that does not resolve stops the render with an error that names the host.
* **State.** All state lives in the data folder, mounted at `/data` (`FAMILIEFRAME_DATA_PATH`, section 8). The cache store is the database, so `ink-web` and `ink-scheduler` share the frame locks (section 5) through the SQLite file. The containers run as `PUID:PGID`, the owner of the data folder on the NAS, never as root. Logs go to the container output, rotated at 3 files of 10 MB.
* **Data disk at start.** The entrypoint runs `php artisan prepare-data-disk`, which creates the missing folders, the SQLite file, the tables and the example `config.yaml`, and prints what it did (section 8). The example ships inside the image as `server/resources/config.example.yaml`, so no extra copy step is needed. The config cache does not hold `config.yaml`: the app reads it at the start of every request and every command, so an edit on the NAS needs no restart. The scheduler runs `prune-data-disk` every night at 03:30 local time, `sync-contacts` at 04:00 and `sync-photos` at 04:30.
* **Time.** The containers run in UTC. The app converts every moment to the timezone of the schedule, so the container timezone does not matter; the clock of the NAS does.
* **Build.** `.github/workflows/image.yml` builds the image for `linux/amd64` on every change to the server or the image. A push to `main` also pushes it to `ghcr.io/rubenvanassche/ink` with the tags `latest` and the short commit hash. The repository is private, so the package is private and the NAS logs in with a token that has only `read:packages`.

## 17. Unverified items and where they are resolved

| Item | Resolved in |
|---|---|
| The design on six inks, including faces | Milestone 1 |
| Starting palette values | Milestone 1, corrected in milestone 9 |
| The firmware compiles against the real library | Done in milestone 2: both programs compile with the pinned versions |
| Chrome runs well on the NAS | Milestone 3 |
| The answers of Home Assistant's calendar API (all day, timed and repeating events, time zones, an unknown entity, a wide range) and the shared iCloud calendars in Home Assistant | Done in milestone 4, against Home Assistant 2026.12.1 (section 7) |
| Buienradar endpoint, MeteoAlarm feed | No longer used: the weather comes from Home Assistant (section 2) |
| The answers of Home Assistant's weather entity, `weather.get_forecasts`, `irm_kmi.get_forecasts_radar` and the pollen sensors of `irm_kmi` | Done in milestone 6, against Home Assistant 2026.12.1 and `irm_kmi` 0.3.4 (section 7) |
| The `warnings` attribute of the `irm_kmi` warning sensor with a real warning: the keys `slug`, `level`, `starts_at` and `ends_at`, and the level numbers 1 to 3 for geel, oranje and rood | The first KMI warning after milestone 6: run `php artisan inspect-home-assistant-weather` while it is active and compare |
| The UV index of KMI in summer (its UV sensor was empty in December), and whether Met.no's UV index matches KMI's | Spring 2027, with the inspect command |
| The rain amounts of the three rain cards | Milestone 11, once real forecasts are seen (KMI gives the day's rain in whole mm) |
| Air quality for the "Lucht" widget | Done in milestone 7: the index sensor of the OpenWeatherMap integration in Home Assistant, checked against Home Assistant 2026.12.1 (it read 1). A real index of 4 or 5 has not been seen yet |
| A wind gust from the OpenWeatherMap gust sensor | Not seen yet: the sensor was `unknown` on 9 December 2026. Check its unit and value on the first windy day with `inspect-home-assistant-weather` |
| iCloud CardDAV: discovery, the partition host, the `BDAY` filter, the list members as `X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:<UID>`, the birthday forms, 401 for a refused password | Done, against the owner's account in December 2026 (section 7) |
| Whether the ctag of the address book changes when only a list changes (a member added or removed) | The first change of a list after the contacts sync: the next `sync-contacts` must report it. If it says "Nothing changed", compare without the ctag |
| Whether iCloud ever throttles or asks for a second factor on CardDAV with an app-specific password | Watched on the preview index; none was seen with a handful of requests |
| The web service behind a public iCloud shared album: resolving the link, listing with paging, the renditions and their sizes, the expiry of download links, an unknown link | Done in milestone 8, against one real album of 7 photos in December 2026 (section 9) |
| A photo added to and a photo removed from the real album, seen by the next `sync-photos` | The owner, after milestone 8: add a photo, remove one, run `php artisan sync-photos` |
| A video in a real album (skipped as `dataClassType` 2 or a `duration`), an edited photo (`resJPEGFull`), a link whose public website was turned off | The first time the album holds one; the sync summary and the Photos block show it |
| The same picture in two albums has the same master record name | When a second album is added |
| Home Assistant entities for Bring! and garbage | Done in milestone 7, against Home Assistant 2026.12.1 with the Bring! and afvalbeheer (RecycleApp) integrations (section 7) |
| A garbage collection moved after a public holiday, as the afvalbeheer calendar shows it | The first holiday week: check the Garbage block on the preview index |
| A notification reaching the phone through the notify service of the companion app | The owner's first `send-test-notification` on the NAS |
| MediaPipe runs in headless Chrome | Done in milestone 8: the MediaPipe face detector runs in the Chrome container of the repository on a Mac (section 9) |
| Face detection on the NAS: the WebAssembly runtime in the `chrome` service on the Celeron J4125, and its time per photo | The first `sync-photos` or `detect-faces` on the NAS: check the time per photo it prints and the photo page |
| Colour codes, bit order, orientation | Milestone 9 |
| Battery pin, divider, divider switch (GPIO6), button pin, pull-up in deep sleep | Milestone 9. Seeed's schematic already agrees; the board still has to confirm it |
| 16 MB flash and 8 MB octal PSRAM on the board | Milestone 9, the test pattern prints both |
| A refresh finishes within the library's limit of 30 seconds per step | Milestone 9, the test pattern prints the paint time |
| Firmware cutoff voltage for low battery step 3 | Milestone 10, a placeholder until then |
| Battery connector, polarity, protection circuit | Before buying the battery |
| Sleep current and repaint cost | Milestones 9 and 10 |
| Sleep timer drift | Milestone 10 |
| Text size at reading distance | Milestone 9 |
| The Tesserae firmware on our board: first frame, colours after the palette translation, orientation | Milestone 9 |
| Their battery reading on the EE02 (GPIO1 behind GPIO6) and their 3300 mV gate for our cell | Milestones 9 and 10 |
| Their keys: Key2 and Key3 on GPIO3 and GPIO5 | Milestone 9 |
| Their sleep current, paint time and the timing of a wake with three requests | Milestones 9 and 10 |
| A render after the answer (`204`, then 60 seconds) under FrankenPHP on the NAS: the answer must reach the device before the render starts | Milestone 9 |
| No contact with other hosts in Local mode with an `http://` address | Milestone 9, watched on the router |
