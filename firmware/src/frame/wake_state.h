// What the firmware remembers from one wake to the next.
//
// Deep sleep switches off the processor and the normal memory, so every
// wake starts the program from the top with empty variables. Only the RTC
// memory, a small block of 8 KB that stays powered, keeps its contents.
// Variables marked RTC_DATA_ATTR live there. Their starting values (all
// zero) are loaded on every start that is not a wake from deep sleep: when
// the battery is connected, after the reset button, a crash or a brownout.
// Losing this state only costs one full download and one empty X-Prev-*
// report.

#pragma once

#include <stdint.h>

// Result of a wake, sent as X-Prev-Result on the next wake.
enum class WakeResult : uint8_t {
    None = 0,      // no previous wake known (first start)
    Ok,            // new frame painted
    Unchanged,     // 304, nothing to paint
    WifiFailed,    // no Wi-Fi connection
    HttpFailed,    // no answer, an error status (503 too) or a broken body
    PaintFailed,   // frame received, but the panel did not show it
    LowBattery,    // the server answered, but the battery is below the cutoff
};

inline const char *wakeResultName(WakeResult result) {
    switch (result) {
        case WakeResult::Ok:
            return "ok";
        case WakeResult::Unchanged:
            return "unchanged";
        case WakeResult::WifiFailed:
            return "wifi_failed";
        case WakeResult::HttpFailed:
            return "http_failed";
        case WakeResult::PaintFailed:
            return "paint_failed";
        case WakeResult::LowBattery:
            return "low_battery";
        case WakeResult::None:
            break;
    }

    return "";
}

// A failed wake is one that did not get a usable answer onto the panel.
// X-Failed-Wakes counts these since the last wake that was not.
inline bool isFailure(WakeResult result) {
    return result == WakeResult::WifiFailed ||
           result == WakeResult::HttpFailed ||
           result == WakeResult::PaintFailed;
}

struct WakeState {
    // ETag of the frame on the panel, exactly as the server sent it (quotes
    // included), so it can go back unchanged in If-None-Match. Empty when
    // the panel content is unknown.
    char etag[96];

    // Access point and channel of the last good connection. Connecting to a
    // known access point on a known channel skips the scan over all
    // channels, the slowest part of a Wi-Fi connect. channel 0 = unknown.
    uint8_t bssid[6];
    int32_t channel;

    WakeResult previousResult;
    uint32_t previousAwakeMs;
    uint32_t failedWakes;
};
