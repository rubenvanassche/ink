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

* A CalDAV test against your iCloud account, including the shared calendars. If it fails, public ICS links.
* Event storage, repeating events, the 15 minute refresh.
* Event rules by regular expression: hide, short name, icon.
* Birthdays from `config.yaml` and Belgian public holidays.
* Calendar layout: bars over several days in two tracks, three lines per day, "+2" for overflow.
* The time travel page.
* Tests for the layout rules and the event rules.

**You see**

* Your real six weeks on the frame.
* Any other week through the time travel page.

## Milestone 5: date cards

**Build**

* The rule engine with all rule types and priority numbers.
* Every drawing from the catalogue, in the chosen ink theme.
* One card per day, stored at the first render.
* The year page.
* Tests for precedence, including 28 March 2027.

**You see**

* The year page for 2027 with a card on every day.
* Weather cards through the scenarios. They use real weather after milestone 6.

## Milestone 6: weather and widgets

**Build**

* Tests of the Buienradar endpoint and the MeteoAlarm feed.
* Open-Meteo forecast, air quality and pollen. Sun, moon and daylight calculations.
* The widget interface, all widgets that need no Home Assistant, scoring, the stability bonus, fixed column order and empty values.
* Options for the two hour rain widget.
* The lower bounds of the "Zonkracht" widget (UV index 6 today) and the "Luchtkwaliteit" widget (bad days today) as values in `config.yaml`, and the pollen thresholds per plant. The icon colours already cover the whole scales.
* Replay of stored snapshots in the time travel page.
* Tests for scoring.

**You see**

* Real weather on the frame.
* Scenarios that show each widget, and the band choosing between them.

## Milestone 7: Home Assistant

**Build**

* The connection with an access token and a lookup of the entities.
* The "Boodschappen" widget with its minimum and maximum.
* The "Afval" widgets from the collection dates.
* Notifications for a silent device and for the battery.

**You see**

* Your Bring! list and the next collection on the frame.
* A test notification on your phone.

## Milestone 8: photos

**Build**

* A test of MediaPipe in the Chrome container. If it fails, a small Python container.
* The folder scan, HEIC support and stored face positions.
* The crop rule, the portrait rule and the list of skipped photos.
* Random choice without repeats and the "never show this photo" button.

**You see**

* A photo page with every photo, its faces and its crop.
* Your own photos on the hourly frames.

## Milestone 9: first days with the board

**Build and measure**

* Flash the test pattern. Settle the colour codes, the bit order, the orientation, the battery pin, the divider and the button.
* Measure the sleep current with the multimeter.
* Flash the real firmware and show the first real frame.
* Show a colour chart, photograph it and correct the palette.
* Judge the text size and the ink theme on the real panel. Adjust where needed, with options shown first.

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
* Photos from an iCloud shared album.
* A rule that skips photos with small faces.
* A setup page on the device for Wi-Fi.
* Buienradar or KMI as a second forecast source.
* A five week calendar variant.
* The ideas from the brief that were never designed: cycling weather, solar yield, indoor temperature, photo caption, guest Wi-Fi code.
