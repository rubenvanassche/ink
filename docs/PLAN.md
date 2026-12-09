# Plan

Milestones 1 to 8 are built and need no hardware. Milestones 9 to 12 need the board, which runs the Tesserae firmware. `docs/ARCHITECTURE.md` explains how the system works and why.

In December 2026 the code was simplified. The design tools of milestones 1 to 7 (the options page, the catalogue, the icon, date card, year and bands pages, the faces page, the colour chart, the other photo tunings), the notifications, our own device contract, our own firmware and the device simulator were removed. Everything removed lives on in the git tag `before-simplification`.

## Built (milestones 1 to 8)

* **The frame** (1): the design ported to Blade and one stylesheet with an ink theme; the pipeline from a data snapshot through Chrome to six inks and a packed `frame.bin`; the photo dithering the owner chose (`careful`).
* **Running on the NAS** (2, 3): the slot schedule, renders 5 minutes ahead, a render after the answer for a button press or an early device, the device log, the Docker image built by GitHub Actions, the compose file, the data folder with `config.yaml`, its checks and the fallback to the last valid version, and the nightly cleanup.
* **Calendars** (4): the calendar entities of Home Assistant, refreshed every 15 minutes; event rules; birthdays from `config.yaml`; Belgian public holidays; bars over several days, three lines per day, "+2"; the time travel page.
* **Date cards** (5): every card of the design, one stored card per day, the order of the cards in `Decoration`, personal dates and `date_cards.off` in `config.yaml`.
* **Weather and widgets** (6): KMI, Met.no and OpenWeatherMap through Home Assistant; sun, moon and daylight calculated; a provider per widget with scores, the stability bonus and the reason a widget is missing.
* **Home Assistant** (7): the Bring! list (Boodschappen) and the garbage calendar (Afval); air quality and gusts.
* **Contacts** (7): the birthdays of two lists in the iCloud contacts of one or two accounts.
* **Photos** (8): iCloud shared albums synced nightly, faces found with MediaPipe in the Chrome container, the crop and portrait rule, a shuffled choice without repeats, the photo page with "never show".

**Still open from these milestones**

* A photo added to and a photo removed from the real album, seen by the next `sync-photos`.
* Face detection on the NAS: the time per photo of the first `sync-photos` there.
* A real KMI warning, to confirm the shape of the warnings.

## Milestone 9: first days with the board

Before the board arrives, walk through a wake against the NAS with the curl lines of `docs/TESSERAE.md` section 12.

**Flash the Tesserae firmware**

* **Which file.** Release v1.71.0, target `seeed-ee02`. The GitHub release only holds the update descriptor (`descriptor-seeed_ee02.json`); the flashable image lives at their browser flasher: `https://tesserae.ink/firmware/seeed-ee02/v1.71.0.factory.bin`, 1,654,768 bytes, SHA 256 `751d134e487e271712fae5e1c03a7fab28ee3ab5925c431ccdd6dc89d1b1809f`. It is one image for offset `0x0` (bootloader, partition table, update slot data and the app at `0x20000`). Check the hash before flashing.
* **How.** Either the browser flasher at `tesserae.ink/flash` in Chrome (WebSerial, pick the Seeed EE02 and v1.71.0), or esptool from the Mac with the downloaded file: `esptool --chip esp32s3 --port <port> --baud 460800 write-flash --flash-size detect 0x0 v1.71.0.factory.bin`. The EE02 has native USB (`/dev/cu.usbmodem*`, no driver): when the port keeps disappearing, hold BOOT, unplug, plug in again while holding BOOT, then release. Pin the version: do not take a newer release without reading its changelog first.
* **Set up** through the Wi-Fi page of the board, as `docs/TESSERAE.md` section 6 lists: mode **Local**, server `http://<NAS IP address>:8380`, pairing code empty, no relay.
* **Pairing** needs nothing: the device pairs on its first wake, shows up on `/preview/device-log`, gets a `204` while its first frame renders, and paints a minute later.

**Check and measure**

* The first frame: colours, orientation (portrait, the header at the top, left and right not swapped) and sharp text. A wrong colour means a wrong palette translation; compare with the picture of the frame on the log page.
* Show the six inks on the panel with `php artisan show-ink-bars` in the `ink-web` container (white, black, red, yellow, blue and green from left to right, at the next wake), photograph them, correct the palette in `config/inks.php` and run `php artisan ink-mixes` for the mix levels.
* The three keys: Key1 (`refresh`, GPIO2) must give a new frame about 90 seconds later (a `204`, one extra wake, then the paint). Key2 and Key3 are a guess in their board file; check that each one wakes the board and shows up as a `button` in the frame row of the log.
* The battery: compare `battery_mv` in the status rows of the log with a multimeter on the cell. Their reading on the EE02 is marked "to verify" in their own board file.
* The sleep: the log shows the sleep given in each status post and the time of the next frame request. Check the wake lands on the slot (plus about one paint time).
* Measure the sleep current with the multimeter. On USB power from the Mac the firmware never sleeps and wakes every 10 seconds; use the battery or a plain USB charger for every measurement.
* The log rows per wake: one `frame` and one `status`, and a `download` that does not appear in the log but shows as a painted frame. No other host: watch the router or a DNS log for anything but the NAS.
* Judge the text size, the ink theme and the photos (shadows, the red of faces) on the real panel. Adjust where needed.

**If their firmware cannot be made to work** (it fails to paint, the battery reading cannot be trusted, it contacts other hosts, or a protocol change breaks it), our own firmware, its test pattern and our own contract are in the git tag `before-simplification`. Bringing them back means restoring `firmware/` and the `GET /api/frame` endpoint from that tag.

**You see**

* The frame on the refrigerator, refreshing from the NAS.
* The measured sleep current, which tells us at once whether three months is possible.

## Milestone 10: the battery target

* Test 1 (sleep, 3 days) and test 2 (repaint every 5 minutes, 3 days).
* The voltages of the Batterij widget for the chosen battery (`battery` in `config/frame.php`). The cutoff itself is fixed in the Tesserae firmware (3300 mV, resume at 3450 mV).

**You see** the cost per repaint and per day of sleep, a prediction for the hourly schedule, and the decision between the three month target and the interval, made with real numbers.

## Milestone 11: real use and tuning

* Changes from two weeks of daily use: thresholds, scores, short names, the rain amounts of the rain cards, the palette.
* The energy savings of `docs/ARCHITECTURE.md` section 13, if milestone 10 shows they are needed.

**You see** a frame the family uses, and a battery prediction that holds.

## Milestone 12: updates over Wi-Fi

Dropped. The Tesserae firmware only installs their own signed releases, and our server never offers one (`docs/TESSERAE.md` section 6). A new release goes on over USB, after reading its changelog.

## Later, not planned

* The "Vanavond" widget, when the menu app exists.
* A rule that skips photos with small faces.
* A second forecast source for when Home Assistant is down.
* A five week calendar variant.
* The ideas from the brief that were never designed: cycling weather, solar yield, indoor temperature, photo caption, guest Wi-Fi code.
