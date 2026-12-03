/**
 * E-ink family frame firmware
 * Board:  Seeed XIAO ePaper Display Board EE02 (XIAO ESP32-S3 Plus)
 * Panel:  13.3" E Ink Spectra 6, 1200x1600, T133A01
 *
 * One wake cycle:
 *   boot -> Wi-Fi -> GET frame (conditional) -> radio off -> repaint -> deep sleep
 *
 * Deep sleep is a full power-down of the CPU. Every wake starts again at
 * setup(), so there is no long-running program and loop() is never used.
 *
 * ---- Server contract ------------------------------------------------------
 * Request:   GET FRAME_URL
 *   If-None-Match:  <etag of the frame currently on the panel>   (if any)
 *   X-Battery-Mv:   battery voltage in millivolts
 *   X-Wake-Reason:  timer | button | power
 *   X-Firmware:     firmware version
 *
 * Response:  200 + body  -> new frame, exactly FRAME_BYTES bytes
 *            304         -> nothing changed, keep the current picture
 *   ETag:             opaque id of this frame
 *   X-Sleep-Seconds:  how long to sleep before the next check
 *
 * The server owns the schedule (every 2 h, quiet at night, DST...). The
 * device has no clock and needs none.
 *
 * Frame body: 1200x1600 portrait, row by row from the top, 4 bits per pixel,
 * two pixels per byte with the LEFT pixel in the high nibble.
 * Nibble values (Seeed's 4bpp format):
 *   0x0 white   0xF black   0x6 red   0xB yellow   0xD blue   0x2 green
 */

#include <Arduino.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <esp_sleep.h>
#include <Seeed_GFX.h>

#include "secrets.h"

// ---------------------------------------------------------------- settings --

static const char *FIRMWARE_VERSION = "0.1.0";

static const int PANEL_W = 1200;
static const int PANEL_H = 1600;
static const size_t FRAME_BYTES = (size_t)PANEL_W * PANEL_H / 2;   // 960 000

static const uint32_t WIFI_FAST_TIMEOUT_MS = 4000;    // reconnect to the known access point
static const uint32_t WIFI_SCAN_TIMEOUT_MS = 10000;   // full scan as fallback
static const uint32_t HTTP_TIMEOUT_MS      = 8000;
static const uint32_t BODY_STALL_MS        = 5000;    // give up if the download stalls

static const uint32_t SLEEP_DEFAULT_S = 2 * 60 * 60;  // server did not say
static const uint32_t SLEEP_ERROR_S   = 30 * 60;      // Wi-Fi or server failed
static const uint32_t SLEEP_MIN_S     = 60;
static const uint32_t SLEEP_MAX_S     = 24 * 60 * 60;

// Pins taken from community projects. Verify against Seeed's schematic.
static const int PIN_BUTTON  = 2;   // first user key, assumed active-low
static const int PIN_BATTERY = 1;   // battery sense, assumed 1:2 divider
static const float BATTERY_DIVIDER = 2.0f;

// ------------------------------------------------- state kept across sleep --
// RTC_DATA_ATTR variables live in the small memory area that stays powered
// during deep sleep. They are lost when the battery is disconnected, which
// simply forces one full download and repaint.

RTC_DATA_ATTR static char     rtcEtag[72]   = "";
RTC_DATA_ATTR static uint8_t  rtcBssid[6]   = {0};
RTC_DATA_ATTR static int32_t  rtcChannel    = 0;
RTC_DATA_ATTR static uint32_t rtcWakeCount  = 0;

// ------------------------------------------------------------------ display --

Seeed_GFX display(Seeed_Product::Seeed_ePaper_13INCH3_C);

// ------------------------------------------------------------------ helpers --

static const char *wakeReason() {
  switch (esp_sleep_get_wakeup_cause()) {
    case ESP_SLEEP_WAKEUP_TIMER: return "timer";
    case ESP_SLEEP_WAKEUP_EXT1:  return "button";
    default:                     return "power";
  }
}

static uint32_t readBatteryMillivolts() {
  // analogReadMilliVolts applies the factory ADC calibration.
  uint32_t sum = 0;
  for (int i = 0; i < 8; i++) sum += analogReadMilliVolts(PIN_BATTERY);
  return (uint32_t)((sum / 8) * BATTERY_DIVIDER);
}

static bool waitForWifi(uint32_t timeoutMs) {
  const uint32_t start = millis();
  while (WiFi.status() != WL_CONNECTED) {
    if (millis() - start > timeoutMs) return false;
    delay(20);
  }
  return true;
}

static bool connectWifi() {
  WiFi.persistent(false);        // do not write credentials to flash on every wake
  WiFi.mode(WIFI_STA);

  // Fast path: go straight to the access point and channel used last time.
  // This skips the channel scan, the largest part of a normal connect.
  if (rtcChannel > 0) {
    WiFi.begin(WIFI_SSID, WIFI_PASS, rtcChannel, rtcBssid, true);
    if (waitForWifi(WIFI_FAST_TIMEOUT_MS)) return true;
    WiFi.disconnect(true);
    delay(50);
  }

  // Slow path: normal scan. Also covers a moved or replaced access point.
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  if (!waitForWifi(WIFI_SCAN_TIMEOUT_MS)) {
    rtcChannel = 0;
    return false;
  }
  memcpy(rtcBssid, WiFi.BSSID(), sizeof(rtcBssid));
  rtcChannel = WiFi.channel();
  return true;
}

static void radioOff() {
  WiFi.disconnect(true);
  WiFi.mode(WIFI_OFF);
}

enum class FetchResult { NewFrame, Unchanged, Failed };

/**
 * Ask the server for the frame. On NewFrame the body is in `buffer` and
 * `newEtag` holds its id. `sleepSeconds` is filled whenever the server
 * supplied it, also for a 304.
 */
static FetchResult fetchFrame(uint8_t *buffer, String &newEtag,
                              uint32_t &sleepSeconds, uint32_t batteryMv) {
  HTTPClient http;
  http.setConnectTimeout(HTTP_TIMEOUT_MS);
  http.setTimeout(HTTP_TIMEOUT_MS);
  if (!http.begin(FRAME_URL)) return FetchResult::Failed;

  const char *wanted[] = {"ETag", "X-Sleep-Seconds"};
  http.collectHeaders(wanted, 2);

  if (rtcEtag[0] != '\0') http.addHeader("If-None-Match", rtcEtag);
  http.addHeader("X-Battery-Mv", String(batteryMv));
  http.addHeader("X-Wake-Reason", wakeReason());
  http.addHeader("X-Firmware", FIRMWARE_VERSION);

  const int status = http.GET();

  if (http.hasHeader("X-Sleep-Seconds")) {
    const long value = http.header("X-Sleep-Seconds").toInt();
    if (value > 0) sleepSeconds = (uint32_t)value;
  }

  if (status == HTTP_CODE_NOT_MODIFIED) {
    http.end();
    return FetchResult::Unchanged;
  }
  if (status != HTTP_CODE_OK) {
    Serial.printf("HTTP status %d\n", status);
    http.end();
    return FetchResult::Failed;
  }
  if (http.getSize() != (int)FRAME_BYTES) {
    Serial.printf("Unexpected body size %d\n", http.getSize());
    http.end();
    return FetchResult::Failed;
  }

  // Read the body straight into the PSRAM buffer.
  WiFiClient *stream = http.getStreamPtr();
  size_t received = 0;
  uint32_t lastData = millis();
  while (received < FRAME_BYTES) {
    const int available = stream->available();
    if (available > 0) {
      const size_t want = min((size_t)available, FRAME_BYTES - received);
      const int got = stream->readBytes(buffer + received, want);
      if (got > 0) {
        received += (size_t)got;
        lastData = millis();
      }
    } else {
      if (!stream->connected() || millis() - lastData > BODY_STALL_MS) break;
      delay(2);
    }
  }

  newEtag = http.header("ETag");
  http.end();
  return received == FRAME_BYTES ? FetchResult::NewFrame : FetchResult::Failed;
}

/** Copy the frame into the display library and run the ~30 s refresh. */
static bool paint(const uint8_t *frame) {
  if (!display.begin()) {
    Serial.println(display.lastResult().message);
    return false;
  }
  if (!display.pushImage4BPP(0, 0, PANEL_W, PANEL_H, frame, false)) {
    Serial.println("Frame rejected by display library");
    return false;
  }
  const GfxResult result = display.refresh();   // blocks until the panel is done
  if (!result) {
    Serial.println(result.message);
    return false;
  }
  display.panel().sleep();                      // panel controller into deep sleep
  return true;
}

[[noreturn]] static void deepSleep(uint32_t seconds) {
  seconds = constrain(seconds, SLEEP_MIN_S, SLEEP_MAX_S);
  Serial.printf("Sleeping %lu s\n", (unsigned long)seconds);
  Serial.flush();

  esp_sleep_enable_timer_wakeup((uint64_t)seconds * 1000000ULL);
  // Wake early when the user key pulls its pin low (forced refresh).
  esp_sleep_enable_ext1_wakeup(1ULL << PIN_BUTTON, ESP_EXT1_WAKEUP_ANY_LOW);
  esp_deep_sleep_start();
  while (true) {}   // never reached
}

// --------------------------------------------------------------------- main --

void setup() {
  Serial.begin(115200);
  rtcWakeCount++;
  Serial.printf("\nWake #%lu (%s), firmware %s\n",
                (unsigned long)rtcWakeCount, wakeReason(), FIRMWARE_VERSION);

  pinMode(PIN_BUTTON, INPUT_PULLUP);

  // A button press means "repaint now", so forget the cached frame id.
  if (esp_sleep_get_wakeup_cause() == ESP_SLEEP_WAKEUP_EXT1) rtcEtag[0] = '\0';

  // Measure before the radio is on: Wi-Fi bursts pull the voltage down.
  const uint32_t batteryMv = readBatteryMillivolts();

  // The frame is far too large for normal RAM, so it goes into PSRAM.
  uint8_t *frame = (uint8_t *)ps_malloc(FRAME_BYTES);
  if (!frame) {
    Serial.println("PSRAM allocation failed. Is PSRAM enabled in platformio.ini?");
    deepSleep(SLEEP_ERROR_S);
  }

  if (!connectWifi()) {
    Serial.println("Wi-Fi failed");
    radioOff();
    deepSleep(SLEEP_ERROR_S);
  }

  uint32_t sleepSeconds = SLEEP_DEFAULT_S;
  String newEtag;
  const FetchResult result = fetchFrame(frame, newEtag, sleepSeconds, batteryMv);

  // Radio off before the long refresh. This is the main battery saving.
  radioOff();

  switch (result) {
    case FetchResult::Unchanged:
      Serial.println("Frame unchanged");
      break;

    case FetchResult::NewFrame:
      if (paint(frame)) {
        // Only remember the id once the picture is really on the panel.
        strlcpy(rtcEtag, newEtag.c_str(), sizeof(rtcEtag));
      } else {
        rtcEtag[0] = '\0';        // force a clean retry on the next wake
        sleepSeconds = SLEEP_ERROR_S;
      }
      break;

    case FetchResult::Failed:
      sleepSeconds = SLEEP_ERROR_S;
      break;
  }

  free(frame);
  deepSleep(sleepSeconds);
}

void loop() {
  // Never reached: setup() always ends in deep sleep.
}
