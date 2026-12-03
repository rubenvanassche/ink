# Family frame: project brief

A battery-powered e-ink display for the home. It shows a large photo, a band of small "widgets", a six-week family calendar and a tiny footer. A server on the NAS renders the complete picture; the device only fetches and shows it.

Everything marked **(unverified)** is an assumption that still has to be checked against real hardware or real data.

## 1. Hardware

- Board: Seeed XIAO ePaper Display Board EE02 (XIAO ESP32-S3 Plus: 16 MB flash, 8 MB octal PSRAM).
- Panel: 13.3" E Ink Spectra 6, 1200×1600, model T133A01, used in portrait.
- Six inks: white, black, red, yellow, blue, green. Every other colour must be dithered.
- A full refresh takes roughly 20 to 30 seconds. Partial refresh is not usefully faster on Spectra 6 and was dropped.
- Battery: about 3000 mAh. **Hard requirement: recharge at most once every 3 months.**
- Pins from community projects **(unverified)**: battery ADC on GPIO1 behind an assumed 1:2 divider, first user key on GPIO2 (assumed active-low).
- The board arrives in a few weeks; the server comes first.

## 2. Decisions already made

- No clock on the display and no partial refresh.
- The server renders the whole frame. The firmware is thin: wake, fetch, paint, sleep.
- The server owns the schedule. The device has no clock; it sleeps for the number of seconds the server returns.
- Refresh every 1 to 2 hours between about 07:00 and 23:00, nothing at night.
- An unchanged frame is skipped through ETag / 304, so no repaint and almost no energy.
- Server: Laravel in Docker on the NAS. Firmware: C++ with PlatformIO, Arduino core and Seeed_GFX2. One monorepo.
- Ruben is an experienced Laravel/PHP developer and has never written firmware.

## 3. Energy budget **(unverified estimates)**

- One wake with Wi-Fi and a repaint: roughly 1 to 1.5 mAh.
- 9 cycles a day ≈ 13 to 15 mAh/day; 17 cycles a day ≈ 25 mAh/day.
- 3000 mAh over 90 days allows about 33 mAh/day before self-discharge and sleep current. Measure real consumption for a week before trusting any of this.

## 4. Device ↔ server contract

Request: `GET <FRAME_URL>` over plain HTTP on the LAN, with headers

- `If-None-Match`: ETag of the frame now on the panel, if any
- `X-Battery-Mv`: battery voltage in millivolts
- `X-Wake-Reason`: `timer`, `button` or `power`
- `X-Firmware`: firmware version

Response:

- `200` with a body of **exactly 960,000 bytes**, no gzip, no chunked encoding (`Content-Length` required), or `304` with no body
- `ETag`: opaque id of the frame
- `X-Sleep-Seconds`: how long to sleep before the next check

Frame body: 1200×1600, row by row from the top, 4 bits per pixel, two pixels per byte, **left pixel in the high nibble**. Nibble codes from Seeed_GFX2 `pushImage4BPP` **(verify with a test pattern first)**:

| Ink | Code |
|---|---|
| white | 0x0 |
| black | 0xF |
| red | 0x6 |
| yellow | 0xB |
| blue | 0xD |
| green | 0x2 |

The firmware keeps the ETag, the access point BSSID and the Wi-Fi channel in RTC memory for a fast reconnect.

## 5. Firmware starter (`firmware/`)

`src/main.cpp`, `platformio.ini`, `include/secrets.example.h`. Flow: wake → read battery → allocate 960 kB in PSRAM → fast Wi-Fi connect with a full scan as fallback → conditional GET → radio off → `pushImage4BPP` → refresh → panel sleep → deep sleep (timer wake, plus the button).

**It has only been syntax-checked. It has never been compiled against the real libraries or run on hardware.** Wi-Fi credentials and the URL are compile-time constants in `secrets.h` for now.

## 6. Layout (the "L1" design)

Portrait, 1200×1600, top to bottom:

1. **Photo**, full width, a little over a third of the height.
2. **Band**: one date card (200 px wide) plus four widget columns of 210 px. The band overlaps the bottom of the photo.
3. **Calendar**: weekday header and 6 rows × 7 days, starting on the Monday of the current week.
4. **Footer**, very small: calendar legend with round bullets on the left, "Bijgewerkt wo 2 dec · 10:00" on the right.

All text on the display is Dutch.

### Tokens (screen colours, see section 10)

- Paper `#F4F2ED`, ink `#1F1D1A`, grid lines `#CFC9BD`, weekend tint `#ECE8DF`, past day numbers `#A6A096`.
- Fonts: Fraunces 600 for numbers and values, Nunito Sans 600/800 for the rest. Both are OFL and included in `design/assets/fonts`.
- Widget: paper background, 2 px ink border, radius 12 px, no shadow. Date card: ink background, white text.
- Decoration colours on the black date card: yellow `#E7B928`, red `#D9534A`, blue `#6FA0E8`, green `#5FAE6E`.

### Calendar

| Calendar | Shared with | Colour |
|---|---|---|
| Lanteernhof | Ruben and Ella | black `#1C1C1C` |
| Ruben | | blue `#2D4F9E` |
| Ella | | red `#B8372D` |
| Flo | daughter | green `#2F6B40` |
| Tweelingenstraat | Ruben's parents | purple `#9A45D6` |
| Birthdays | | grey, see below |

- An event is one line of text with a 5 px colour stripe on the left. At most three per day.
- All-day events spanning several days run through as one continuous coloured bar with rounded ends (two bar tracks).
- Birthdays are not events: a small cake icon and the first name next to the day number, in grey `#6B665E`.
- Public holidays are bold text without a stripe.
- Today: only the day number in a small black rounded rectangle. No cell tint.
- The first of a month is labelled "1 jan".
- The cleaning lady's days ("poets" in the calendar) are not shown as an event but as a small broom icon at the top right of the day cell. Do this with a server-side map from event title to icon.
- Garbage collection (PMD, Papier & karton; collected Tuesday morning) is not in the grid either. It becomes a widget on Monday.
- Known problem: long titles are cut off ("Ouderschapsve…"). A short name per recurring event would fix the worst cases.
- Known problem: the broom icon sits at the far right of its cell and reads as belonging to the next day.

## 7. Date card

The card shows weekday, day number and month. Most days it is plain. On some days a small drawing appears in a 46 px strip along the bottom edge, and the day number shrinks from 112 px to 86 px. Two cards differ: 1 May is red with a hard hat, and 21 July is a full-height Belgian tricolour with the text coloured per band (white on black and red, black on yellow).

Precedence when several apply: family days, then fixed days, then periods, then weather, then plain. The rules below are proposals. Sinterklaas keeps the card until 6 December; the Christmas steps start on 7 December; New Year takes over on 31 December. Race dates should come from a maintained list, not from the "first Sunday" rule.

| Group | Card | Example date | Rule (proposal) |
|---|---|---|---|
| Weather | Gewone dag | Dinsdag 12 januari | de meeste dagen |
| Weather | Sneeuw of vorst | Donderdag 14 januari | alleen als het echt zo is |
| Weather | Regendag | Dinsdag 9 maart | bij veel regen |
| Weather | Warme dag | Maandag 21 juni | boven 25° |
| Weather | Herfstwind | Vrijdag 8 oktober | winderige herfstdag |
| Day / period | Nieuwjaar | Vrijdag 1 januari | 31 dec tot 2 jan |
| Day / period | Driekoningen | Woensdag 6 januari | 6 januari |
| Day / period | Valentijn | Zondag 14 februari | 14 februari |
| Day / period | Carnaval | Dinsdag 9 februari | krokusvakantie |
| Day / period | Pasen | Zondag 28 maart | goede vrijdag tot paasmaandag |
| Day / period | 1 mei | Zaterdag 1 mei | Dag van de Arbeid |
| Day / period | Moederdag | Zondag 9 mei | mei, of 15 aug in Antwerpen |
| Day / period | Nationale feestdag | Woensdag 21 juli | 21 juli |
| Day / period | Eerste schooldag | Woensdag 1 september | 1 september |
| Day / period | Uur verzetten | Zondag 31 oktober | winter- en zomeruur |
| Day / period | Halloween | Zaterdag 30 oktober | 25 tot 31 oktober |
| Day / period | Wapenstilstand | Donderdag 11 november | klaprozen, 11 november |
| Day / period | Sinterklaas | Zondag 6 december | van de intocht tot 6 dec |
| Day / period | Verjaardag in huis | Zaterdag 12 juni | voorbeeld, alleen het gezin |
| Christmas | Stap 1 | Maandag 7 december | vanaf 7 dec: de eerste boom |
| Christmas | Stap 2 | Donderdag 10 december | vanaf 10 dec: een tweede |
| Christmas | Stap 3 | Zondag 13 december | vanaf 13 dec: drie bomen |
| Christmas | Stap 4 | Woensdag 16 december | vanaf 16 dec: een heel bos |
| Christmas | Stap 5 | Zaterdag 19 december | vanaf 19 dec: eerste ballen |
| Christmas | Stap 6 | Dinsdag 22 december | vanaf 22 dec: alle ballen en de ster |
| Christmas | Stap 7 | Vrijdag 25 december | 24 tot 30 dec: sneeuw erbij |
| Fun | Pi-dag | Zondag 14 maart | 14 maart |
| Fun | 1 april | Donderdag 1 april | aprilvis |
| Fun | Ronde van Vlaanderen | Zondag 4 april | eerste zondag van april |
| Fun | Parijs-Roubaix | Zondag 11 april | een week later: kasseien |
| Fun | 4 mei | Dinsdag 4 mei | may the fourth |
| Fun | Vaderdag | Zondag 13 juni | tweede zondag van juni |
| Fun | Langste dag | Maandag 21 juni | rond 21 juni |
| Fun | Vrijdag de 13e | Vrijdag 13 augustus | elke keer |
| Fun | Trouwdag | Zaterdag 11 september | 11 september |
| Fun | Kortste dag | Dinsdag 21 december | rond 21 dec, wint van kerst |

All drawings exist as inline SVG in `design/boards/catalogus_datumkaarten-en-widgets.html`.

## 8. Widgets

Each widget is a provider that returns nothing, or a score plus the data to show. The band shows the four highest scores. Intended behaviour:

- The score depends on the day, the time of day and the widget's own facts (is it raining, is the air bad, how long is the shopping list).
- A provider with nothing useful to say returns nothing, so quiet days fall back to filler such as sun and moon.
- Pinned outside the ranking: weather always takes the first column; battery always appears below 10% and never otherwise.
- A small bonus for whatever was shown in the previous refresh, so near-equal widgets do not swap every hour.
- **No calendar-derived widgets**: no countdowns and no "tomorrow: …". Birthdays are the exception.

| Widget | Appears when (proposal) |
|---|---|
| Weer | altijd, eerste plaats |
| Regen | bij regen in de volgende 9 uur |
| Morgen | vanaf 17 u |
| Aandoen | 's ochtends tot 9 u |
| Wind | vanaf 5 Bft |
| Waarschuwing | KMI code geel of hoger |
| Zonkracht | uv-index vanaf 6 |
| Vanavond | als er een menu is ingevuld |
| Zon | vult op als er plaats is |
| Maan | bij volle of nieuwe maan |
| Daglicht | rond de kortste en langste dag |
| Afval, PMD | maandag |
| Afval, papier | maandag |
| Jarig | op de dag zelf |
| Luchtkwaliteit | alleen op slechte dagen |
| Pollen | in het seizoen, alleen bij hoog |
| Boodschappen, veel | vanaf 4 items: het aantal |
| Boodschappen, weinig | 1 tot 3 items: bij naam |
| Batterij | alleen onder 10% |

Boodschappen reads a Bring! list: with four or more items it shows the count, with one to three it lists the names (those are probably the things that were not found in the shop). The riddle and fun-fact widgets were dropped. Trigger rules and sample values are proposals.

Ideas discussed but not designed: cycling weather for the school run, solar yield, indoor/outdoor temperature and open-window warning from Home Assistant, photo caption, guest Wi-Fi QR code.

## 9. Server pipeline (intended)

1. Collect data: calendar feeds (ICS), weather (Open-Meteo, or KMI through Home Assistant), photo folder on the NAS, Bring!, later air quality and pollen. Cache everything.
2. Render the frame as HTML at 1200×1600 and screenshot it with headless Chrome.
3. Convert to the six inks. Text, lines and UI should land on pure inks; only the photo area should be dithered, using a measured palette rather than ideal RGB values.
4. Pack to the 4 bpp format, compute an ETag from the bytes, serve it with the sleep time for the next slot.
5. Offer the same result as a PNG for debugging.

## 10. Open questions and known risks

- **The design uses screen colours that are not inks.** Paper tone, weekend tint, grid lines, grey birthdays, dimmed past days, and the purple, dark blue, dark red and dark green of the calendars will all be dithered. Small grey text will probably look ragged. No dithered preview has been made yet; this is the first thing to test.
- Which dithering algorithm and which measured palette to use.
- Text size at viewing distance: six weeks with three events per day is small. Five weeks may be better.
- Pin assignments, the battery divider, the colour codes and the panel orientation are unverified.
- Battery consumption is estimated, not measured.
- How the photo is chosen and cropped (portrait panel, landscape photo area).
- Which calendar each event in the sample data belongs to was guessed from a screenshot.
- Wi-Fi provisioning is compile-time only.

## 11. What is in this folder

- `design/boards/*.html`: seven standalone pages. Six are complete frames for different dates and hours; one is the catalogue of every date card and widget. Open them in a browser. They are the visual source of truth for markup and CSS.
- `design/png/*.png`: the same seven, rendered in headless Chrome. The frames are exactly 1200×1600.
- `design/assets/`: the two fonts and six sample photos (Kodak test images, free to use; replace with family photos).
- `firmware/`: the firmware starter described in section 5.
- `docs/PROMPT.md`: the kickoff prompt.

In the six frames, only 24 December uses the family's real calendar. All other events and birthdays, and every weather, sun and moon value, are invented samples.
