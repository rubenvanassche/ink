# The Tesserae firmware and our server

This note describes how the open source Tesserae firmware talks to a server, as far as our frame needs it, and how our server answers it. It is the only device protocol the server speaks. Our own contract (`GET /api/frame`) and our own firmware were removed; they live on in the git tag `before-simplification`. It is written from reading the code, in our own words. No code of theirs is copied into this repository (theirs is AGPL 3.0).

**Read at:** firmware `dmellok/tesserae-device-firmware` tag `v1.71.0` (commit `460ef02`, 7 December 2026), server `dmellok/tesserae` commit `422261a` (the last commit of 7 December 2026, Australian time). References below are `file:line` in the firmware at that tag unless they start with `server/`. Their protocol document is `server/docs/dev/client-protocol.md`. Where it and the firmware disagree, the firmware is what runs on the board, so it wins.

Everything here is from reading. Nothing has run on our board yet (section 11).

## 1. The requests, in order

All requests go to the **Server URL** typed into the setup page (`rest_config.h:24`, at most 159 characters, no trailing slash). Responses with a body are JSON. The firmware ignores unknown fields.

### First setup

1. **Setup page.** With no Wi-Fi settings, the board opens its own access point `Tesserae-Setup`, password `tesserae` (`app_config.h`, `PROVISION_AP_SSID`), and serves a form at `192.168.4.1` (`provisioning.c:941`). The form has three modes: Local, Cloud and Relay (`provisioning.c:278`). Local mode needs the server URL; a bare host gets `http://` in front (`setup_fields.c:56`). The pairing code is optional. The form saves and the board restarts. This path makes **no request to the server**: it does not test the URL.
2. **Probe (Bluetooth setup only).** Only the setup through their Companion phone app tests the URL first: `GET <server>/api/app/v1`, no headers, 10 second timeout. It needs status `200` and a JSON body with `"product": "tesserae"` and `"api": {"name": "companion"}`; anything else stops that setup with "Could not verify that Tesserae server" (`net_rest.c:485`, `ble_setup.c:640`).
3. **Pairing**, on every wake while the board has no token (`main.c:4230`, `main.c:1161`):
   * **Without a pairing code:** `POST /api/v1/device/discover`, no token, 10 second timeout (`main.c:1206`). Body: `device_id` (default `Seeed_EE02_` plus the last three MAC bytes in hex, `rest_config.c:317`; note the capital letters), `kind` (`seeed_ee02`, `boards/seeed_ee02.h`), `panel_w` 1200, `panel_h` 1600, `fw_version`, `mac` (lowercase with colons). No `rotation` on this board (`net_rest.c:667`).
     * `200` with `"registered": true` needs a non empty `device_token`; without one it counts as an error (`net_rest.c:742`). It adopts `device_id` when present and different (`main.c:1209`), and `config.sleep_interval_s` when above 0. Then it continues this same wake with the frame request.
     * `200` with `"registered": false`: the board paints "Approve this device in Tesserae, Settings > Devices." once, and sleeps `retry_after_s` seconds (30 when missing or 0) (`main.c:1222`).
     * `429`: sleeps `Retry-After` or `retry_after_s`, otherwise 60 seconds.
     * Any other status or no answer: "Can't reach the server", the setup page opens again (`main.c:1233`, `main.c:4239`).
   * **With a pairing code:** `POST /api/v1/device/register` with header `X-Pairing-Code` and the same body plus capability blocks (`net_rest.c:746`). `200` or `201` needs `device_token`. `401` or `403` means "Pairing code rejected": sleep one hour and open the setup page (`main.c:1186`).

### One normal wake

1. **Battery gate before Wi-Fi** (section 7).
2. **Frame request** (`net_rest.c:804`, called at `main.c:4283` with a 10 second timeout):
   `GET /api/v1/device/<id>/frame`, header `Authorization: Bearer <token>`, and `If-None-Match: "<etag>"` when it holds one. On a button wake the query `?button=<name>&button_event_id=<n>` is added and the ETag is left out (section 2).
   * `200`: JSON. Only `url` is required (`net_rest.c:898`). `format`, `panel_w` and `panel_h` are read but **not checked**. `button_wake_s` is adopted when present. The new ETag comes from the `ETag` response header, quotes removed (`net_rest.c:276`). A `200` without `ETag` works, but then the next wake sends no `If-None-Match` and repaints every time.
   * `304`: no paint (`main.c:4363`).
   * `204`: no paint; on the first wake after pairing it paints "Connected! Waiting for your first frame" once (`main.c:4672`).
   * `401` or `403`: the token is wiped and the next wake pairs again (`main.c:4387`).
   * Anything else or no answer: keep the old picture, carry on with the status post.
3. **Download** of `url` (relative URLs are joined to the server origin, `main.c:221`): plain `GET`, **no token**, no `If-None-Match`, 30 second timeout (`image_fetcher.c:167`, `image_fetcher.c:291`). It needs a `2xx` and a body of exactly 960,000 bytes (section 4).
4. **Status post** (`net_rest.c:1147`, called at `main.c:4406` with an 8 second timeout), only while it still holds a token:
   `POST /api/v1/device/<id>/status`, bearer token, JSON body with `battery_mv` and `battery_pct` (both left out when no battery is seen, `net_rest.c:1194`), `rssi`, `ip`, `next_sleep_s` (the sleep it currently plans), `sleep_until` (when its clock is plausible), `fw_version`, `panel_w`, `panel_h`, `ota` (`{"schema": 1}` plus the state of the last update attempt), `can_stay_awake`, `tz`, `logs` (`{"schema": 1, "ring_bytes": n}`) and, after a detected failure, `diag` (`id`, `paint_error`, `reset`, `at`) until one post with it gets a `2xx`. `button` and `button_event_id` only when the frame request failed (`net_rest.c:1265`).
   * `200` with a JSON body: `next_poll_s` above 0 becomes the sleep of this wake (`main.c:4420`). `config.sleep_interval_s` above 0 is stored as the default interval (`main.c:4416`). `config.button_wake_s` sets the stay awake window after a button press (`main.c:4425`). `wake_at` aligns the sleep to a clock time. `logs.upload: true` makes it upload its log now. An `ota` key starts an update (section 6). `config.always_on` true would stop deep sleep altogether (`net_rest.c:1369`).
   * `401` or `403`: token wiped.
   * Other answers: nothing changes; the previous sleep value stays.
5. **Log upload**, only when the status answer asked for it, or after an update attempt: `POST /api/v1/device/<id>/log`, bearer token, `Content-Type: text/plain`, 10 second timeout (`net_rest.c:1505`, `log_capture.c:59`). Any `2xx` counts as delivered.
6. Wi-Fi off, paint (about 30 seconds), sleep (`main.c:4608`, `main.c:4635`).

Every response with a `Date` header sets the board clock (`net_rest.c:283`, `net_rest.c:429`). The firmware has no NTP on a plain HTTP server.

### Requests per wake

Two on an unchanged wake (frame, status) and three on a wake that paints (frame, download, status). Each is a new TCP connection. On the home network that is well under a second of radio time, small next to a 30 second paint.

## 2. The button press

The server knows about the press **before** it chooses the frame. On a button wake the firmware adds `?button=<name>&button_event_id=<n>` to the frame request (`net_rest.c:814`, `button_report.c:17`) and drops its ETag in memory so the answer is a `200` and not a `304` (`main.c:4265`). The names on the EE02 are `refresh` (Key1, GPIO2), `left` (Key2) and `right` (Key3) (`boards/seeed_ee02.h`). `button_event_id` counts up per press and survives deep sleep; a retry of the same request repeats it. The status post repeats the press only when the frame request got no `200`, `204` or `304` (`net_rest.c:860`, `net_rest.c:1265`).

So "a button press gets a newly rendered frame" is possible, with one limit: the frame request times out after **10 seconds** and our render takes 5 to 40 seconds. Our server therefore never renders inside the frame request. On a press it answers `204`, renders after the response is sent, and the status answer asks the device to come back in 60 seconds. That wake gets the new frame with a `200` and paints it. The press costs one extra short wake and shows its result about 90 seconds later. The ETag is cleared in memory only, so the follow up wake still sends the old ETag and the new frame is a clear `200`.

After the paint, a button wake stays awake for `button_wake_s` seconds (0 to 60, `rest_config.c:347`) to catch more presses. Our server sends `button_wake_s: 0`, so the device sleeps at once.

Holding Key1 for 3 seconds opens their Bluetooth maintenance mode (`app_config.h`, `BLE_MAINTENANCE_HOLD_S`).

## 3. The sleep time

* The sleep of a wake is `next_poll_s` from the status answer when it is above 0 (`main.c:4420`). Without it the firmware keeps the value it had: `config.sleep_interval_s` of this answer, or the value stored in flash from an earlier wake, or 60 seconds on a new board (`rest_config.c:94`, `app_config.h`, `SLEEP_INTERVAL_S`).
* The bounds are **30 seconds to 7 days** (`app_config.h`, `SLEEP_INTERVAL_MIN_S` and `SLEEP_INTERVAL_MAX_S`). A value outside them does **not** get clamped: the firmware sleeps its default of 60 seconds instead (`main.c:242`). A wrong value from the server therefore drains the battery quickly.
* `wake_at` (an absolute time) replaces the delay when present. Our server does not send it.
* Their server caps `next_poll_s` by a configured interval. That is their server's rule, not the firmware's. Our server decides the value with our own rules.
* While waiting for approval the sleep is `retry_after_s` from the discover answer, with the same bounds.
* The sleep is counted from the moment the device goes to sleep, after the paint. It wakes about one paint time later than the server planned.
* On USB power from a computer the firmware does not sleep at all: it restarts every 10 seconds and makes a full wake each time (`main.c:889`, `DEV_LOOP_INTERVAL_S`). A plain USB charger counts as battery.

## 4. The frame format

* Exactly `1200 × 1600 / 2 = 960,000` bytes, no header, no checksum. The firmware checks only the length and refuses to paint anything else (`image_decoder.c:26`, `epd_driver.c:39`). It does not check the content type, the `format` field or a digest.
* Rows from the top, 600 bytes per row, two pixels per byte, **the left (even) pixel in the high nibble** (`spectra6_t133a01_dual.c:491`). The driver sends bytes 0 to 299 of each row to the left controller and bytes 300 to 599 to the right one.
* **Portrait 1200 × 1600 is the native orientation** (`boards/seeed_ee02.h`, `main.c:4035`). No rotation is needed; our frame has the same shape and order.
* Palette indices (`boards/seeed_ee02.h`, `EPD_COL_*`):

  | Ink | Their code | Our code (Seeed_GFX) |
  |---|---|---|
  | black | `0x0` | `0xF` |
  | white | `0x1` | `0x0` |
  | yellow | `0x2` | `0xB` |
  | red | `0x3` | `0x6` |
  | blue | `0x5` | `0xD` |
  | green | `0x6` | `0x2` |

  Any other nibble is painted black (`spectra6_t133a01_dual.c:310`). Only the codes differ from our contract; the layout is the same.
* Their server uses a content digest as `render_id` and the same value as the ETag (the first 16 hex characters of the SHA 256 of the frame file). The firmware only compares the ETag as text. It treats a 16 character lowercase hex ETag as a digest for its photo album feature, which we do not use (`main.c:4664`).

## 5. Timeouts

| Request | Timeout | Where |
|---|---|---|
| Probe `/api/app/v1` (Bluetooth setup) | 10 s | `ble_setup.c:640` |
| Discover and register | 10 s | `main.c:1169`, `main.c:1206` |
| Frame request | 10 s | `main.c:4283` |
| Download | 30 s | `image_fetcher.c:167` |
| Status post | 8 s | `main.c:4407` |
| Log upload | 10 s | `log_capture.c:59` |

Their protocol says the frame request does not render on demand. Our server must answer within 10 seconds, so a render on request (5 to 40 seconds) can never happen inside the request. Section 2 and section 9 describe how we handle it.

## 6. Updates over Wi-Fi and outside contact

**Updates.** The EE02 build has updates over Wi-Fi switched on (`platformio.ini`, `env:seeed-ee02`, `TESSERAE_OTA_CAPABILITY_ENABLED=1`). An update starts only when the status answer holds an `ota` key (`net_rest.c:1473`). Even `"ota": null` counts as present (it is then rejected and reported). Without the key nothing happens. The descriptor in it must carry an Ed25519 signature of their release key (`ota_verify.c`); the image URL inside it points at their host (`tesserae-ota-signer.dmellok.workers.dev` for v1.71.0). So we cannot offer our own updates to this firmware, and we never send the key. The device still reports `"ota": {"schema": 1}` in every status post; we ignore it.

**Every outbound connection the firmware can make**, and how to keep it off:

| Connection | When | How to keep it off |
|---|---|---|
| Our server (`server_url`): discover, register, frame, status, log | Always | This is the one we want |
| The download `url` from the frame answer | Every paint | Our server always answers with its own address |
| `https://cloud.tesserae.ink` | Only in **Cloud** mode on the setup page, or a Cloud claim over Bluetooth (`setup_fields.h:18`, `setup_fields.c:42`, `net_rest.c:792`) | Choose **Local** mode |
| `https://relay.tesserae.ink` (or another relay URL) | Only in **Relay** mode with a relay pairing code (`relay.h:35`, `main.c:4073`) | Choose **Local** mode and leave the relay fields empty |
| `pool.ntp.org` (SNTP) | Only when the server URL or a relay URL starts with `https://` (`time_ready.c:28`, `time_ready.c:101`, `main.c:4020`) | Use a plain `http://` server URL |
| The update image host from a signed descriptor | Only when the status answer has an `ota` key | Our server never sends it |
| The SSE stream and the native screen requests | Only in always on mode or a native UI build; both go to `server_url` | We never send `always_on`; the EE02 release is not a native build |
| DNS | When the server URL is a name | Use the IP address of the NAS |

Setup itself: the captive portal is served by the board; the browser flasher at `tesserae.ink/flash` and their serial setup run on the computer, not on the board; the Companion app setup goes over Bluetooth and probes `server_url` only. With **Local** mode, an `http://` address and an IP literal, the board talks to nothing but our server and the home router.

**What the owner sets during device setup:**

1. Join the Wi-Fi network `Tesserae-Setup` (password `tesserae`) with a phone or the Mac; the page opens at `http://192.168.4.1`.
2. Enter the home Wi-Fi name and password (2.4 GHz).
3. Choose **Local**. Not Cloud, not Relay.
4. Server URL: `http://<NAS IP address>:8380` (the published port of `ink-web`, `FAMILIEFRAME_PORT`). Plain `http`, an IP address, no trailing slash.
5. Leave **Pairing code** empty. A code does no harm: the server ignores it.
6. Save. The device pairs on its first wake and shows up on `/preview/device-log`.

## 7. Low battery behaviour of the firmware

Before Wi-Fi starts, the firmware reads the battery (`main.c:3639`, `main.c:2333`). Below **3300 mV** (`BATTERY_GOODBYE_MV`) it paints "Battery empty, Recharge me to wake this display" once and sleeps in one hour steps **without connecting**; the buttons still wake it. It resumes above **3450 mV** (`BATTERY_RESUME_MV`) and then forces a full frame. A reading below 2500 mV counts as no battery and never blocks painting; the status post then leaves the battery fields out.

So the server has no low battery rule of its own: below 3300 mV the firmware never reaches the server. The firmware cannot be told to use another voltage without building it ourselves. The server only uses the reported voltage for the Batterij widget.

The EE02 battery reading itself is marked **to verify** in their board file (GPIO1 behind the GPIO6 switch, divider 2, `boards/seeed_ee02.h`), the wiring the EE02 schematic shows. The percentage comes from a generic Li-Po curve (`battery.c:150`).

## 8. What their firmware needs from a server, and what we leave out

Needed and built: discover, frame, download, status and the `Date` header. Register (only sent when a pairing code was typed) gets the same answer as discover.

Left out, after reading the firmware (`net_rest.c`, `main.c`, `log_capture.c`):

* The probe `GET /api/app/v1`. Only the setup through their Companion phone app sends it; the firmware itself never does. Use the Wi-Fi setup page of the board instead. With the app, the setup refuses our address.
* The log upload `POST /api/v1/device/<id>/log`. The firmware sends it only when a status answer asks for it (`logs.upload`) or after an update attempt (`ota`). We send neither. A failed upload is only retried at such a moment, and nothing else depends on it.

Not needed for our frame: a hardware catalogue entry or a device kind (the firmware sends `kind: seeed_ee02` and does not care what we do with it), decks, collections, overlays, touch, native screens, MQTT, relay, always on mode, and configuration pushes beyond `button_wake_s`. All are switched on by fields in our answers that we never send. The firmware works without them.

**Pairing on our server.** Every discover registers the device at once: the server finds it by its MAC address (or adds it), keeps its id, and hands out a new token. The token is stored as a SHA 256 hash only, and a new token replaces the old one. A device only discovers when it has no token, so a device that lost its token pairs again on its next wake. There is no approval step: the frame only shows the family picture, which the preview pages already show to anyone on the home network.

## 9. Plain HTTP on a private address

Accepted. The setup page puts `http://` in front of a bare host (`setup_fields.c:56`), the HTTP client attaches certificates only for `https://` (`net_rest.c:384`), and the clock check that would need NTP runs only for `https://` (`main.c:4014`). The firmware has no rule against private addresses. Their protocol document says the same for local networks.

## 10. How our server answers

| Request | Our answer |
|---|---|
| `POST /api/v1/device/discover` | `200`, `registered: true`, a new token, our `device_id` (lowercase), `config` with `sleep_interval_s: 3600` and `button_wake_s: 0`. |
| `POST /api/v1/device/register` | The same answer as discover; the pairing code is ignored. |
| `GET /api/v1/device/<id>/frame` | `200` JSON (`url`, `format: "bin"`, `panel_w`, `panel_h`, `render_id`, `renderer_id`, `button_wake_s: 0`) with `ETag`, `Content-Location`, `Cache-Control: no-cache`; `304`; `204` while a frame renders after the answer; `503` when a render failed. `401` and `403` for a wrong token. |
| `GET /api/v1/device/<id>/renders/<render_id>.bin?frame=...` | The frame in their palette codes, exactly 960,000 bytes, `Content-Length` set, no token needed. `404` when the frame does not match the `render_id`. |
| `POST /api/v1/device/<id>/status` | `next_poll_s` from our rules (below), `config: {"button_wake_s": 0}`, `server_time`, `local_time`, `tz`, `tz_offset_seconds`, `dst_active`. Never `ota`, `always_on`, `wake_at` or `logs.upload`. |

Every answer carries a `Date` header.

**The frame.** The stored `frame.bin` keeps Seeed's codes. The server translates it byte by byte on every request (one table lookup per byte, a few milliseconds), so there is no second file to keep in step. The `render_id` and ETag are the first 16 hex characters of the SHA 256 of the translated bytes, so the same picture always has the same ETag.

**The sleep time** (`next_poll_s`), decided by the status post from the frame request of the same wake:

1. The frame request answered `204` because a frame renders: 60 seconds, then the device fetches it.
2. The frame request answered `503`: one hour.
3. The device was given a button press frame: until the next slot, skipping a slot less than 15 minutes away.
4. Otherwise the slot schedule of section 4 of `ARCHITECTURE.md`.

**The early wake rule:** a request up to 5 minutes before a slot gets the frame of that slot. When that frame is not there yet, the answer is `204` and the render starts after the answer.

## 11. What we could not determine from reading

* Whether their EE02 battery reading is right; their own board file marks it to verify, and the 3300 mV goodbye is tuned for another cell.
* Whether Key2 and Key3 are on GPIO3 and GPIO5; their board file marks that as a guess.
* How long a paint and a whole wake take on our board with their driver, and the real current in deep sleep with their pin setup.
* Whether a cold boot (power on or RESET) first paints their logo and then the frame: the code says it does (`main.c:1096`), which is two paints of 30 seconds.
* How the firmware behaves after many weeks: flash writes per wake (it saves its settings whenever a value changed), and drift of its timer.
* What changes in the next releases. They release very often (114 tags between 2 July and 7 December 2026, two on 7 December alone), and their server changes several times a day. Pin the release you flash and read the changelog before you move to a newer one.

## 12. Walk through a wake by hand

These lines do what the firmware does on one wake, against any server. They need `curl` and `jq` (`brew install jq` on the Mac). Use a MAC address that no real board has: every discover pairs the device it names.

```sh
SERVER=http://<nas-address>:8380

# Pairing: the answer holds the token and the id the device keeps.
ANSWER=$(curl -s -X POST $SERVER/api/v1/device/discover -H 'Content-Type: application/json' \
  -d '{"device_id":"Seeed_EE02_c0ffee","kind":"seeed_ee02","panel_w":1200,"panel_h":1600,"fw_version":"1.71.0","mac":"aa:bb:cc:c0:ff:ee"}')
TOKEN=$(echo "$ANSWER" | jq -r .device_token)
ID=$(echo "$ANSWER" | jq -r .device_id)

# The frame request: 200 with JSON, or 204 while the frame renders (repeat it after a minute).
curl -s -D - -o frame.json $SERVER/api/v1/device/$ID/frame -H "Authorization: Bearer $TOKEN"
jq . frame.json

# The download: exactly 960,000 bytes in the palette codes of the firmware.
curl -s -o frame.bin "$(jq -r .url frame.json)" && wc -c < frame.bin

# The same frame again with its ETag: 304.
curl -s -o /dev/null -w '%{http_code}\n' $SERVER/api/v1/device/$ID/frame -H "Authorization: Bearer $TOKEN" \
  -H "If-None-Match: \"$(jq -r .render_id frame.json)\""

# The status post: next_poll_s is the sleep the device takes.
curl -s -X POST $SERVER/api/v1/device/$ID/status -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"battery_mv":3950,"rssi":-60,"fw_version":"1.71.0"}' | jq .next_poll_s
```

Add `?button=refresh&button_event_id=1` to the frame request for a button press: the answer is `204`, and the frame request a minute later gets the new frame. Each request is a row on `/preview/device-log`.

