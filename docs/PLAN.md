# Plan

The milestones run in this order. Each one ends in something Ruben can see or test, and work on the next one starts only after he has seen the result. `docs/ARCHITECTURE.md` explains the decisions behind each step.

Milestones 1 to 8 need no hardware. Milestones 9 to 12 need the board. When the board arrives, milestone 9 moves to the front of the queue, because it settles the largest unknowns.

## Milestone 1: the frame in the browser and in six inks

**Build**

* The monorepo layout, with a new Laravel application in `server/`.
* A compose file for local use with the Chrome container.
* The design ported to Blade views and one stylesheet, with all tokens in one place.
* Six scenarios with fake data that match the six design frames.
* The rendering pipeline: Chrome render, interface layer snapped to inks, photo layer dithered, combine, pack to 4 bits per pixel.
* A starting palette from published Spectra 6 measurements.
* The frame page: design image, screen render and ink preview side by side.
* An options page for every element that cannot be shown as designed (grid lines, weekend tint, past days, grey text, purple, light colours on the black card, rain bars, the broom position).
* Tests for frame packing.

**You see**

* Each of the six frames in the browser, next to its image from `design/png`.
* The same frames in simulated ink colours.
* Freely licensed photos of people, dithered, so we can judge faces.
* The options page, where you choose the ink theme.

## Milestone 2: the contract without the device

**Build**

* `GET /api/frame` with ETag, 304, `X-Sleep-Seconds` and the device log.
* The schedule: slots, timezone, sleep time, the 15 minute rule after a button press.
* The scheduled command that renders 5 minutes before each slot, and the render on request for a button press or an early device.
* The device simulator command.
* The firmware fixed so that it compiles, with pinned versions and the 16 MB flash layout.
* The test pattern program.
* GitHub Actions for the server tests and the firmware compile.
* Tests for the schedule and the contract.

**You see**

* The simulator fetches a frame, reports the headers and writes the frame back as a picture.
* A green build for both firmware programs.
* The device log page with the simulated requests.

## Milestone 3: running on the NAS

**Build**

* The production image and the GitHub Actions build to the container registry.
* The compose file and the example `config.yaml` in `deploy/`.
* The data disk layout, loading and checking of `config.yaml`, and the fallback to the last valid version.
* Storage of frames, previews and snapshots, with cleanup after a few weeks.

**You see**

* The preview pages on the NAS.
* A new frame every hour, still with fake data.
* The simulator on your Mac fetching frames from the NAS.

## Milestone 4: real calendars

**Build**

* The connection to Home Assistant with a long lived access token, and the calendar entities it reads from iCloud, including the shared calendars. Home Assistant expands repeating events. (This replaces the CalDAV plan, `docs/ARCHITECTURE.md` section 2.)
* The calendars, their legend labels and inks in `config.yaml`.
* Event storage and the 15 minute refresh, keeping the last good copy when Home Assistant fails.
* The calendar status on the preview index.
* Event rules by regular expression: hide, short name, icon.
* Birthdays from `config.yaml` and Belgian public holidays.
* Calendar layout: bars over several days in two tracks, three lines per day, "+2" for overflow.
* The time travel page.
* Device frames with the real calendar, legend and a plain date card; the photo and the widgets stay fake.
* Tests for the layout rules and the event rules.

**You see**

* Your real six weeks on the frame.
* Any other week through the time travel page.

## Milestone 5: date cards

**Build** (done)

* The rule engine in `App\Frame\DateCards\DateCardRules`: one rule per card with a unique priority, every card one day except the Christmas steps and New Year (31 December and 1 January), the rule types of `docs/ARCHITECTURE.md` section 11, Easter and the solstices calculated, the clock change from the timezone.
* Every drawing from the catalogue, in the chosen ink theme (done before this milestone; unchanged).
* Personal dates in `config.yaml` (`family: true` on a birthday, `wedding_day`) and the date card changes (`date_cards.off`, `moved`, `forced`, `weather`), with checks that name the problem.
* One card per day, stored at the first device render (`date_cards` table); the time travel page and the year page never store one.
* Device frames and the time travel page show the real date card. The six design scenarios render as before.
* The year page (`/preview/year`), with a weather for every day, one day with each weather, and the rule list.
* Tests for precedence, including 28 March 2027, every day of 2026 to 2035 where cards meet, the Christmas steps, the Easter dates, the solstices, the overrides, a leap day and the stored card. A test checks every rule against the days and months its drawing was made for.

**You see**

* The year page for 2027 with a card on every day.
* Weather cards through the year page and the snow scenario.
* After review: Halloween, Easter and carnival became single days (31 October, Easter Sunday, carnival Sunday), New Year 31 December and 1 January, and Halloween beats the clock change. They use real weather after milestone 6.

## Milestone 6: weather and widgets

The weather comes from Home Assistant, not from Open-Meteo, Buienradar and MeteoAlarm (`docs/ARCHITECTURE.md` section 2).

**Build** (done)

* `php artisan inspect-home-assistant-weather`, which lists what Home Assistant offers for the weather and writes the raw answers to `storage/`. Run against Ruben's Home Assistant: the KMI integration (`irm_kmi` 0.3.4) gives the current weather, the hourly and daily forecast, the rain radar, the warnings and the pollen; Met.no gives the UV index; nothing gives air quality.
* The weather model (`App\Weather`), the source interface with a fake source and the Home Assistant source, which keeps every assumption about the answers in one class. The last good answer stays in use for 3 hours.
* Sun, moon and daylight calculated on the server, checked against published values for Brussels.
* A provider per widget, the scores, the stability bonus, the fixed column order and the empty values (`docs/ARCHITECTURE.md` section 10). Afval and Boodschappen wait for milestone 7, Vanavond stays unconnected. Batterij uses a voltage bound as a placeholder for battery step 1 until milestone 10.
* The thresholds as values in `config.yaml` (`widgets`), with the entities (`weather`) and the location (`location`). The pollen levels per plant come from the KMI, so no thresholds per plant are needed.
* Two options for the two hour rain widget: 12 bars of 10 minutes (the default, chosen after review) or 8 bars of 15 minutes.
* After review: pollen takes the KMI colours (laag yellow, matig orange, hoog red, zeer hoog violet).
* The forecast of the day for the date card of the first device render.
* Device frames store the weather and every candidate with its score in their snapshot. The time travel page replays the stored device frame of a moment, and builds other moments without weather.
* The bands page with invented weather situations and the scores of every candidate, and `render-device-frame --weather=<situation>`.
* The weather status on the preview index.
* Tests for scoring, every widget, the Home Assistant answers, the sun and the moon.

**You see**

* Real weather on the frame.
* The bands page: every widget, and the band choosing between them.
* The time travel page replaying a stored device frame with its scores.

**Still open**

* A real KMI warning, to confirm the shape of the warnings (`docs/ARCHITECTURE.md` section 17).
* Air quality: closed in milestone 7, through the OpenWeatherMap integration the owner added to Home Assistant. No Open-Meteo.

## Milestone 7: Home Assistant

**Build** (done, waiting for review)

* `php artisan inspect-home-assistant-household`, which lists the to-do lists (items counted, `-v` prints them), the garbage entities with their next collections and the notify services, and writes the raw answers to `storage/`. Run against Ruben's Home Assistant: the Bring! list is a `todo` entity, the garbage comes from the afvalbeheer integration (RecycleApp) as a calendar and four sensors, and the phones have notify services of the companion app.
* The grocery source (`todo.get_items`) and the "Boodschappen" provider: `groceries.minimum` and `groceries.maximum` decide when it appears, the score falls from 65 at the minimum to 40 at the maximum, up to three items show by name and more as a count. Each name takes exactly one line: a long name shrinks down to 18 pixels, all names share the smallest size, and a name too wide at 18 pixels is cut with an ellipsis. The last good list stays in use for 90 minutes.
* The garbage source (the afvalbeheer calendar, not its sensors) and the "Afval" provider: the day before a collection (80, 90 from 18:00), never on the collection day itself, both values in `config.yaml`, with short Dutch names per waste type, types to ignore, and several types on one day together. The last good answer stays in use for two days.
* Both sources are read before each device render, kept in the cache, shown in a block on the preview index and stored in the snapshot of every device frame, so time travel replays them.
* Notifications through Home Assistant for a device that has been silent for three hours of the schedule's hours and for a low battery (the rule of the Batterij widget, now shared in `App\Device\Battery`), each once until it clears, never outside the schedule's hours and never without `notifications.service`. `php artisan check-notifications` every five minutes, `php artisan send-test-notification` for a test. Built but not switched on: the owner does not want notifications for now, so `notifications.service` stays unset on the NAS and is commented out in both example configurations.
* Air quality and wind gusts from the OpenWeatherMap integration (`weather.air_quality_entity`, `weather.air_quality_scale`, `weather.gust_entity`), which closes the open air quality item of milestone 6.
* Five invented situations on the bands page (a long list, a short list, a collection tomorrow, two collections on one day, a list with a collection and rain), with examples of both widgets and the Afval score through a day.
* Tests for both providers, both sources with the real shapes, the notification rules, the commands, the configuration and the preview pages.

**Changed after the first review**

* Long grocery names shrink before they are cut ("Verrassingsl…" on the real frame), still one line per item. A version that let a long name take the free lines was built and dropped for this simpler rule. The Chrome of the frame has no Dutch hyphenation, so breaking at a syllable is no option. The bands page shows the cases.
* Afval shows only before the collection day, not on the morning itself: `garbage.today_until_hour` is gone, and a `config.yaml` that still has it gets the unknown key message.
* Both example configurations leave `notifications.service` commented out, so a fresh install sends nothing.
* The compose services are `ink-web`, `ink-scheduler` and `chrome`, as on the NAS, and `deploy/README.md` uses those names in every command.

**You see**

* Your Bring! list and the next collection on the frame.
* No notifications: they are built but off until `notifications.service` is set.

## Milestone 8: photos

The photos come from iCloud shared albums with a public link (`docs/ARCHITECTURE.md` section 9). The server keeps a local copy in `photos/` on the data disk; Ruben does not manage that folder by hand.

**Done (first round: the album and the sync)**

* The web service behind the album's public link, tested against Ruben's real album (7 photos): resolving the link, listing with paging, the renditions, the expiry of the download links, an unknown link. It needs no sign in. It is not official, so it can break when Apple changes it (section 9 lists every assumption).
* The album links in `config.yaml` (`photos.albums`, one link per album), checked for their form without ever repeating a link in a message.
* `php artisan sync-photos`, every night at 04:30: per album, new photos are downloaded, photos that left the album are deleted, a changed photo is downloaded again. A failing, empty or incomplete listing changes nothing. Photos of albums removed from `config.yaml` and files nobody owns are deleted only when `config.yaml` is valid and every album in it was read.
* The largest upright JPEG iCloud serves is stored: 2048 pixels on the long side for iPhone photos (their originals are HEIC, which GD cannot read), the original for an upright camera JPEG. No HEIC support is needed in the image.
* Per photo the album, its id, the fingerprint of the original (the same picture in two albums shows once), the file, the size, when it was taken and when it was first seen.
* The device frames step through the synced photos by the hour, as they did through the sample photos; without synced photos they keep the sample photos (replaced by the random choice of the second round).
* The Photos block on the preview index: each album by name, its photos, last sync and last error.

**Done (second round: faces, crop, choice)**

* MediaPipe in the Chrome container works: the full range face detector, served by the app from the npm package and a model file in the repository, run on the whole photo and on tiles. 11 of the 13 faces in the 7 real photos were found, at 0.6 to 0.9 seconds per photo on the Mac; no Python container is needed.
* Stored face positions per photo (relative boxes, with the detector version), searched after the sync for new photos and by `php artisan detect-faces` (`--all` for every photo).
* The crop rule and the portrait rule (`App\Photos\Crop\PhotoCropper`): the largest window of the photo area's shape, placed so every main face sits above the band with headroom; no zoom. Skipped: faces that do not fit together, a face larger than the area, a photo that would be enlarged more than 1.25 times. 6 of the 7 real photos are used.
* Random choice without repeats, stored per slot, and the "never show this photo" button with its undo.
* The photo page `/preview/photos`.

**Still to do**

* A photo added to and a photo removed from the real album, seen by the next sync (needs Ruben: add a photo to the album, remove another, run `php artisan sync-photos` and check the summary, the Photos block and the photo page).
* Face detection on the NAS: the time per photo of the first `sync-photos` or `detect-faces` there.

**You see**

* A photo page with every photo, its faces and its crop (done).
* A photo added to the album shows up on the frame after the next sync, and a removed photo is gone.
* Your own photos on the hourly frames, with the faces in view (done).

## Milestone 9: first days with the board

The first firmware on the board is the open source Tesserae firmware, not ours (`docs/TESSERAE.md`, `docs/ARCHITECTURE.md` section 13). Our firmware and our test pattern stay ready as the fallback.

**Flash the Tesserae firmware**

* **Which file.** Release v1.71.0, target `seeed-ee02`. The GitHub release only holds the update descriptor (`descriptor-seeed_ee02.json`); the flashable image lives at their browser flasher: `https://tesserae.ink/firmware/seeed-ee02/v1.71.0.factory.bin`, 1,654,768 bytes, SHA 256 `751d134e487e271712fae5e1c03a7fab28ee3ab5925c431ccdd6dc89d1b1809f`. It is one image for offset `0x0` (bootloader, partition table, update slot data and the app at `0x20000`). Check the hash before flashing.
* **How.** Either the browser flasher at `tesserae.ink/flash` in Chrome (WebSerial, pick the Seeed EE02 and v1.71.0), or esptool from the Mac with the downloaded file: `esptool --chip esp32s3 --port <port> --baud 460800 write-flash --flash-size detect 0x0 v1.71.0.factory.bin`. The EE02 has native USB (`/dev/cu.usbmodem*`, no driver): when the port keeps disappearing, hold BOOT, unplug, plug in again while holding BOOT, then release. Pin the version: do not take a newer release without reading its changelog first.
* **Set up** through the Wi-Fi page of the board, as `docs/TESSERAE.md` section 6 lists: mode **Local**, server `http://<NAS IP address>:8380`, pairing code empty, no relay.
* **Approve** the device: it shows as waiting at the top of `/preview/device-log`; run `php artisan approve-device <id>` in the `ink-web` container. The device pairs within a minute, gets a `204` while its first frame renders, and paints a minute later.

**Check and measure**

* The first frame: colours, orientation (portrait, the header at the top, left and right not swapped) and sharp text. A wrong colour means a wrong palette translation; compare with the picture of the frame on the log page.
* Show a colour chart, photograph it and correct the palette.
* The three keys: Key1 (`refresh`, GPIO2) must give a new frame about 90 seconds later (a `204`, one extra wake, then the paint). Key2 and Key3 are a guess in their board file; check that each one wakes the board and shows up as a `button` in the frame row of the log.
* The battery: compare `battery_mv` in the status rows of the log with a multimeter on the cell. Their reading on the EE02 is marked "to verify" in their own board file.
* The sleep: the log shows the `next_poll_s` of each status post and the time until the next frame request. Check the wake lands on the slot (plus about one paint time).
* Measure the sleep current with the multimeter. On USB power from the Mac the firmware never sleeps and wakes every 10 seconds; use the battery or a plain USB charger for every measurement.
* The log rows per wake: one `frame` and one `status`, and a `download` that does not appear in the log but shows as a painted frame. No other host: watch the router or a DNS log for anything but the NAS.
* Judge the text size and the ink theme on the real panel. Adjust where needed, with options shown first.

**Fall back to our firmware** when their firmware cannot be made to work (it fails to paint, the battery reading cannot be trusted, it contacts other hosts, or a protocol change breaks it). Flash the test pattern first to settle the colour codes, the bit order, the orientation, the battery pin, the divider and the button, then our real firmware. Both flash over USB with PlatformIO, which writes our own partition table over theirs.

**You see**

* The frame on the refrigerator, refreshing from the NAS.
* The measured sleep current, which tells us at once whether three months is possible.

## Milestone 10: the battery target

**Build and measure**

* Test 1 (sleep, 3 days) and test 2 (repaint every 5 minutes, 3 days).
* The battery page with voltage, awake time, drift and predicted days left.
* The three low battery steps, with voltages for the chosen battery. The cutoff needs two values: stop below the cutoff and resume only above a higher value, because a resting battery recovers a little.

**You see**

* The cost per repaint and the cost per day of sleep.
* A prediction for the hourly schedule.
* The decision between the three month target and the interval, made with real numbers.

## Milestone 11: real use and tuning

**Build**

* Changes from two weeks of daily use: thresholds, scores, short names, the palette.
* The energy savings from the architecture document, if milestone 10 shows they are needed.

**You see**

* A frame the family uses, and a battery prediction that holds.

## Milestone 12: updates over Wi-Fi

**Build**

* The server offers a firmware file and tells the device when a newer version exists.
* The device installs it in the second firmware slot and returns to the old version when the new one cannot reach the server.

**You see**

* A new firmware version on the frame without a USB cable.

## Later, not planned

* The "Vanavond" widget, when the menu app exists.
* A rule that skips photos with small faces.
* A setup page on the device for Wi-Fi.
* A second forecast source for when Home Assistant is down.
* A five week calendar variant.
* The ideas from the brief that were never designed: cycling weather, solar yield, indoor temperature, photo caption, guest Wi-Fi code.
