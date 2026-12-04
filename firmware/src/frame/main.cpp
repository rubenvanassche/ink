// familieframe firmware.
//
// One wake, from top to bottom:
//   1. measure the battery (before the radio starts)
//   2. connect to Wi-Fi
//   3. ask the server for the frame, reporting how the last wake went
//   4. switch the radio off
//   5. paint the frame, if there is a new one and the battery allows it
//   6. deep sleep until the next slot or a button press
//
// There is no loop(): deep sleep switches the processor off, and every wake
// starts this program again at setup(). Nothing is retried and no error is
// shown on the panel: after any failure the old picture stays, the device
// sleeps (as long as the server said, or one hour without an answer) and
// reports the failure in its next request (ARCHITECTURE.md section 13).

#include <Arduino.h>
#include <esp_mac.h>
#include <esp_timer.h>
#include <sdkconfig.h>
#include <string.h>

#include "../shared/battery.h"
#include "../shared/panel.h"
#include "../shared/sleep.h"
#include "config.h"
#include "frame_fetch.h"
#include "frame_format.h"
#include "hardware.h"
#include "wake_state.h"
#include "wifi_link.h"

// The real secrets.h is not in git. Without it (GitHub Actions, a fresh
// clone) the build uses the placeholders, so the code still compiles; a
// board flashed like that simply reports wifi_failed every hour.
#if __has_include("secrets.h")
#include "secrets.h"
#else
#warning "include/secrets.h is missing, building with the placeholders of secrets.example.h"
#include "secrets.example.h"
#endif

// The frame lives in PSRAM. This fails the build when the board settings
// select a flash and memory mode without PSRAM.
#if !defined(CONFIG_SPIRAM) || !defined(CONFIG_SPIRAM_MODE_OCT)
#error "PSRAM in octal mode is not enabled; check board_build.arduino.memory_type"
#endif

RTC_DATA_ATTR static WakeState state = {};

static uint32_t clampSleep(int32_t seconds) {
    if (seconds < 0) {
        return SLEEP_DEFAULT_SECONDS;
    }

    return constrain(static_cast<uint32_t>(seconds), SLEEP_MIN_SECONDS, SLEEP_MAX_SECONDS);
}

static void deviceId(char (&out)[13]) {
    // The factory MAC address is unique per chip and never changes.
    uint8_t mac[6];
    esp_efuse_mac_get_default(mac);
    snprintf(out, sizeof(out), "%02x%02x%02x%02x%02x%02x",
             mac[0], mac[1], mac[2], mac[3], mac[4], mac[5]);
}

static void rememberEtag(const String &etag) {
    // An ETag that does not fit is not stored at all: a cut one would never
    // match, and an empty one says the same thing honestly.
    if (etag.length() >= sizeof(state.etag)) {
        Serial.printf("ETag of %u characters is too long to keep\n", (unsigned)etag.length());
        state.etag[0] = '\0';

        return;
    }

    strlcpy(state.etag, etag.c_str(), sizeof(state.etag));
}

[[noreturn]] static void finish(WakeResult result, uint32_t sleepSeconds) {
    if (isFailure(result)) {
        state.failedWakes++;
    } else {
        state.failedWakes = 0;
    }

    state.previousResult = result;

    // Time since the program started. The boot before it (about a quarter
    // of a second) is not included; the server only uses this as a trend.
    state.previousAwakeMs = static_cast<uint32_t>(esp_timer_get_time() / 1000);

    Serial.printf("Result: %s, awake %lu ms, failed wakes %lu\n",
                  wakeResultName(result), (unsigned long)state.previousAwakeMs,
                  (unsigned long)state.failedWakes);

    deepSleep(sleepSeconds);
}

void setup() {
    Serial.begin(115200);
    releaseWakeButton();

    const char *wakeReason = wakeReasonName();
    const char *resetReason = resetReasonName();

    Serial.printf("\nfamilieframe %s, wake: %s, reset: %s\n", FIRMWARE_VERSION, wakeReason, resetReason);

    const BatteryReading battery = readBattery();

    // Step 3 of the low battery plan: below the cutoff the panel is never
    // painted, because a refresh that loses power halfway leaves a damaged
    // picture and drains the cell further. An implausible reading (a wrong
    // pin, or USB power without a battery) must not block painting.
    const bool belowCutoff = battery.plausible && battery.millivolts < hardware::BATTERY_CUTOFF_MV;

    Serial.printf("Battery: %lu mV%s%s\n", (unsigned long)battery.millivolts,
                  battery.plausible ? "" : " (implausible, cutoff ignored)",
                  belowCutoff ? " (below cutoff, will not paint)" : "");

    // Allocate before Wi-Fi so a missing PSRAM shows up in the log early.
    // Without the buffer the request still goes out, to report the wake.
    uint8_t *frame = static_cast<uint8_t *>(ps_malloc(frame_format::BYTES));

    if (frame == nullptr) {
        Serial.println("PSRAM: cannot allocate the frame buffer");
    }

    const WifiLink wifi = connectWifi(WIFI_SSID, WIFI_PASS, state);

    if (!wifi.connected) {
        radioOff();
        finish(WakeResult::WifiFailed, SLEEP_DEFAULT_SECONDS);
    }

    char id[13];
    deviceId(id);

    const DeviceReport report{
        state.etag,
        id,
        FIRMWARE_VERSION,
        wakeReason,
        battery.millivolts,
        wifi.rssi,
        wifi.connectMs,
        resetReason,
        state.previousResult,
        state.previousAwakeMs,
        state.failedWakes,
    };

    // Below the cutoff the body is not downloaded: it would not be painted.
    const FetchResult fetched = fetchFrame(FRAME_URL, report, belowCutoff ? nullptr : frame);

    // Radio off before anything else happens. See wifi_link.h.
    radioOff();

    // The server's value whenever its answer carried one, also on a 503 or
    // a broken body; one hour when there was no answer or no usable header.
    const uint32_t sleepSeconds = clampSleep(fetched.sleepSeconds);

    switch (fetched.status) {
        case FetchStatus::Failed:
            finish(WakeResult::HttpFailed, sleepSeconds);

        case FetchStatus::Unchanged:
            finish(belowCutoff ? WakeResult::LowBattery : WakeResult::Unchanged, sleepSeconds);

        case FetchStatus::NewFrameNotRead:
            if (belowCutoff) {
                finish(WakeResult::LowBattery, sleepSeconds);
            }

            // Only possible without a PSRAM buffer.
            state.etag[0] = '\0';
            finish(WakeResult::PaintFailed, sleepSeconds);

        case FetchStatus::NewFrame:
            break;
    }

    if (!paintFrame(frame)) {
        // The panel may show half a refresh, so its content is unknown.
        // Without an ETag the next wake downloads the frame again.
        state.etag[0] = '\0';
        finish(WakeResult::PaintFailed, sleepSeconds);
    }

    // Only now is this frame really on the panel.
    rememberEtag(fetched.etag);
    finish(WakeResult::Ok, sleepSeconds);
}

void loop() {
    // Never reached: setup() always ends in deep sleep.
}
