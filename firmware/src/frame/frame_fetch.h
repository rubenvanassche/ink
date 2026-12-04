// One request to the frame endpoint (ARCHITECTURE.md section 4).

#pragma once

#include <Arduino.h>
#include <stdint.h>

#include "wake_state.h"

// Everything the device reports in the request headers.
struct DeviceReport {
    const char *etag;          // If-None-Match, empty for none
    const char *deviceId;      // X-Device-Id
    const char *firmware;      // X-Firmware
    const char *wakeReason;    // X-Wake-Reason
    uint32_t batteryMv;        // X-Battery-Mv
    int32_t rssi;              // X-Rssi
    uint32_t wifiMs;           // X-Wifi-Ms
    const char *resetReason;   // X-Reset-Reason
    WakeResult previousResult; // X-Prev-Result, left out when None
    uint32_t previousAwakeMs;  // X-Prev-Awake-Ms, left out with X-Prev-Result
    uint32_t failedWakes;      // X-Failed-Wakes
};

enum class FetchStatus {
    NewFrame,         // 200, all 960,000 bytes are in the buffer
    NewFrameNotRead,  // 200, but the caller passed no buffer
    Unchanged,        // 304
    Failed,           // anything else: no answer, another status, a bad body
};

struct FetchResult {
    FetchStatus status;
    int httpStatus;        // 0 or negative when there was no answer
    int32_t sleepSeconds;  // X-Sleep-Seconds as sent, -1 when missing or not a number
    String etag;           // ETag as sent, quotes included
};

// Sends the request and, on 200, reads the body into `buffer`
// (frame_format::BYTES bytes). With `buffer` null the body is not read.
FetchResult fetchFrame(const char *url, const DeviceReport &report, uint8_t *buffer);
