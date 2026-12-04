// Settings of the real firmware that are decisions, not hardware guesses.
// Hardware guesses live in include/hardware.h.

#pragma once

#include <stdint.h>

// Sent as X-Firmware. Raise it with every change that reaches the device.
constexpr const char *FIRMWARE_VERSION = "0.2.0";

// Sleep rules of the contract (ARCHITECTURE.md section 4): every answer of
// the server (200, 304 and 503) carries X-Sleep-Seconds, and the firmware
// follows it, limited to between one minute and one day. Without it (no
// Wi-Fi, no answer, a missing or broken header) the device sleeps one hour.
constexpr uint32_t SLEEP_MIN_SECONDS = 60;
constexpr uint32_t SLEEP_MAX_SECONDS = 24 * 60 * 60;
constexpr uint32_t SLEEP_DEFAULT_SECONDS = 60 * 60;

// Wi-Fi: first try the access point and channel of the last wake, then a
// normal connect with a scan. A home network answers the fast path in well
// under a second; the limits only stop a hopeless attempt from emptying the
// battery.
constexpr uint32_t WIFI_FAST_TIMEOUT_MS = 4000;
constexpr uint32_t WIFI_SCAN_TIMEOUT_MS = 10000;

// HTTP: time to open the connection.
constexpr uint32_t HTTP_CONNECT_TIMEOUT_MS = 5000;

// HTTP: how long to wait for the first byte of the answer. On a normal
// hourly wake the frame is already rendered and the answer comes within
// tens of milliseconds. After a button press, or when the device comes
// before its frame exists, the server renders on request: 6.7 seconds on a
// fast Mac, possibly 20 to 40 seconds on the NAS for a photo that was never
// dithered. The radio stays on while it waits, at roughly 100 mA, so a 40
// second wait costs about 1 mAh, close to the cost of a whole repaint. That
// is accepted because it only happens on those rare wakes. A shorter limit
// would turn every slow render into http_failed and an hour without the new
// picture. (HTTPClient takes at most 65,535 ms here.)
constexpr uint16_t HTTP_RESPONSE_TIMEOUT_MS = 60000;

// HTTP: the longest pause inside the body before the download counts as
// broken. Once the answer starts, the 960,000 bytes take about one second.
constexpr uint32_t HTTP_BODY_STALL_MS = 5000;
