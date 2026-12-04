#include "frame_fetch.h"

#include <HTTPClient.h>
#include <WiFi.h>

#include "config.h"
#include "frame_format.h"

// Accepts only a plain decimal number. toInt() would read "12abc" as 12
// and "abc" as 0; a malformed header must count as missing instead.
static int32_t parseSleepSeconds(const String &value) {
    if (value.length() == 0 || value.length() > 9) {
        return -1;
    }

    for (size_t i = 0; i < value.length(); i++) {
        if (!isDigit(value[i])) {
            return -1;
        }
    }

    return static_cast<int32_t>(value.toInt());
}

// Reads exactly frame_format::BYTES bytes. Returns false on a short read:
// the connection closed or stalled before the end.
static bool readBody(WiFiClient &stream, uint8_t *buffer) {
    size_t received = 0;
    uint32_t lastData = millis();

    while (received < frame_format::BYTES) {
        const int available = stream.available();

        if (available > 0) {
            const size_t wanted = min(static_cast<size_t>(available), frame_format::BYTES - received);
            const int got = stream.read(buffer + received, wanted);

            if (got > 0) {
                received += static_cast<size_t>(got);
                lastData = millis();
            }

            continue;
        }

        if (!stream.connected()) {
            break;
        }

        if (millis() - lastData > HTTP_BODY_STALL_MS) {
            break;
        }

        delay(2);
    }

    if (received != frame_format::BYTES) {
        Serial.printf("HTTP: short body, %u of %u bytes\n",
                      (unsigned)received, (unsigned)frame_format::BYTES);

        return false;
    }

    return true;
}

FetchResult fetchFrame(const char *url, const DeviceReport &report, uint8_t *buffer) {
    FetchResult result{FetchStatus::Failed, 0, -1, String()};

    HTTPClient http;
    http.setConnectTimeout(HTTP_CONNECT_TIMEOUT_MS);
    http.setTimeout(HTTP_RESPONSE_TIMEOUT_MS);
    http.setReuse(false);

    if (!http.begin(url)) {
        Serial.printf("HTTP: cannot use URL %s\n", url);

        return result;
    }

    // HTTPClient forgets every response header it was not asked to keep.
    const char *keep[] = {"ETag", "X-Sleep-Seconds", "Content-Encoding"};
    http.collectHeaders(keep, sizeof(keep) / sizeof(keep[0]));

    http.setUserAgent(String("familieframe/") + report.firmware);

    if (report.etag[0] != '\0') {
        http.addHeader("If-None-Match", report.etag);
    }

    http.addHeader("X-Device-Id", report.deviceId);
    http.addHeader("X-Firmware", report.firmware);
    http.addHeader("X-Wake-Reason", report.wakeReason);
    http.addHeader("X-Battery-Mv", String(report.batteryMv));
    http.addHeader("X-Rssi", String(report.rssi));
    http.addHeader("X-Wifi-Ms", String(report.wifiMs));
    http.addHeader("X-Reset-Reason", report.resetReason);

    // The very first wake has no previous wake to report.
    if (report.previousResult != WakeResult::None) {
        http.addHeader("X-Prev-Awake-Ms", String(report.previousAwakeMs));
        http.addHeader("X-Prev-Result", wakeResultName(report.previousResult));
    }

    http.addHeader("X-Failed-Wakes", String(report.failedWakes));

    const int status = http.GET();
    result.httpStatus = status;
    result.sleepSeconds = parseSleepSeconds(http.header("X-Sleep-Seconds"));
    result.etag = http.header("ETag");

    Serial.printf("HTTP: status %d, length %d, sleep header \"%s\"\n",
                  status, http.getSize(), http.header("X-Sleep-Seconds").c_str());

    if (status == HTTP_CODE_NOT_MODIFIED) {
        result.status = FetchStatus::Unchanged;
        http.end();

        return result;
    }

    if (status != HTTP_CODE_OK) {
        http.end();

        return result;
    }

    // The contract asks for an uncompressed body with a Content-Length of
    // exactly 960,000. A chunked body has no Content-Length, so getSize()
    // returns -1 and fails this check too.
    if (http.getSize() != static_cast<int>(frame_format::BYTES)) {
        Serial.println("HTTP: wrong or missing Content-Length");
        http.end();

        return result;
    }

    const String encoding = http.header("Content-Encoding");

    if (encoding.length() > 0 && !encoding.equalsIgnoreCase("identity")) {
        Serial.printf("HTTP: compressed body (%s) is not allowed\n", encoding.c_str());
        http.end();

        return result;
    }

    if (buffer == nullptr) {
        result.status = FetchStatus::NewFrameNotRead;
        http.end();

        return result;
    }

    if (!readBody(*http.getStreamPtr(), buffer)) {
        http.end();

        return result;
    }

    result.status = FetchStatus::NewFrame;
    http.end();

    return result;
}
