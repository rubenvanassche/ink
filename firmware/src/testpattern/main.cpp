// Test pattern for milestone 9: settles the hardware guesses in
// include/hardware.h before the real firmware runs. Needs no Wi-Fi.
//
// The picture is built as a raw frame in the contract format (the format
// the server sends) and painted with paintFrame(), the same function the
// real firmware uses. So a good picture here means a good frame from the
// server will look right too.
//
// What the panel shows (frame coordinates, 1200 wide, 1600 high):
//
//   top left corner   a black square with a red square in its outer corner.
//                     It must be in the top left corner of the panel as it
//                     hangs. Anywhere else, the frame is mirrored or turned.
//   middle            six colour bars, left to right in the order of
//                     ARCHITECTURE.md section 4: white (with a black edge),
//                     black, red, yellow, blue, green. Above each bar, 1 to
//                     6 small black squares give its position in that list.
//   bottom            two pairs of striped fields, one pair on the left half
//                     and one on the right half (each half of the panel has
//                     its own controller chip). In each pair the upper field
//                     must show fine, even lines and the lower field coarser,
//                     doubled lines. The other way around means the panel
//                     shows the low 4 bits of each byte on the left.
//
// On the serial port (115200 baud) it prints the chip, flash and PSRAM
// sizes, and then once per second for one minute the battery reading and
// the state of the three buttons. Then it goes to deep sleep with the same
// button wake as the real firmware: a press must wake it ("wake: button"),
// which only prints again and does not repaint.

#include <Arduino.h>
#include <esp_flash.h>
#include <string.h>

#include "../shared/battery.h"
#include "../shared/panel.h"
#include "../shared/sleep.h"
#include "frame_format.h"
#include "hardware.h"

static constexpr uint32_t REPORT_SECONDS = 60;
static constexpr uint32_t SLEEP_SECONDS = 60 * 60;

static void setPixel(uint8_t *frame, int x, int y, uint8_t ink) {
    uint8_t &pair = frame[y * frame_format::BYTES_PER_ROW + x / 2];
    const bool highBits = (x % 2 == 0) == hardware::LEFT_PIXEL_IN_HIGH_BITS;

    if (highBits) {
        pair = static_cast<uint8_t>((pair & 0x0F) | (ink << 4));
    } else {
        pair = static_cast<uint8_t>((pair & 0xF0) | ink);
    }
}

static void fillRect(uint8_t *frame, int left, int top, int width, int height, uint8_t ink) {
    for (int y = top; y < top + height; y++) {
        for (int x = left; x < left + width; x++) {
            setPixel(frame, x, y, ink);
        }
    }
}

static void outlineRect(uint8_t *frame, int left, int top, int width, int height, int line, uint8_t ink) {
    fillRect(frame, left, top, width, line, ink);
    fillRect(frame, left, top + height - line, width, line, ink);
    fillRect(frame, left, top, line, height, ink);
    fillRect(frame, left + width - line, top, line, height, ink);
}

static void drawCornerMarker(uint8_t *frame) {
    fillRect(frame, 0, 0, 200, 200, hardware::INK_BLACK);
    fillRect(frame, 0, 0, 100, 100, hardware::INK_RED);
}

static void drawColourBars(uint8_t *frame) {
    const uint8_t inks[] = {
        hardware::INK_WHITE,
        hardware::INK_BLACK,
        hardware::INK_RED,
        hardware::INK_YELLOW,
        hardware::INK_BLUE,
        hardware::INK_GREEN,
    };
    const int barWidth = frame_format::WIDTH / 6;
    const int barTop = 320;
    const int barHeight = 760;

    for (int bar = 0; bar < 6; bar++) {
        const int left = bar * barWidth;

        fillRect(frame, left, barTop, barWidth, barHeight, inks[bar]);

        for (int mark = 0; mark <= bar; mark++) {
            fillRect(frame, left + 16 + mark * 30, barTop - 50, 20, 20, hardware::INK_BLACK);
        }
    }

    // White on white needs an edge to be seen.
    outlineRect(frame, 0, barTop, barWidth, barHeight, 4, hardware::INK_BLACK);
}

// Vertical lines one pixel wide every third pixel (upper field), next to
// the same lines with every pair of neighbouring pixels swapped (lower
// field), which gives lines two pixels wide every sixth pixel. Swapping the
// two pixels inside each byte turns either field into the other one, so the
// two fields trade places when the bit order is the other way around. The
// difference is about half a millimetre against one millimetre: look from
// close by, or take a photo with the phone zoomed in.
static void drawBitOrderFields(uint8_t *frame, int left, int top) {
    const int width = 500;
    const int height = 150;
    const int gap = 50;

    for (int y = 0; y < height; y++) {
        for (int x = left; x < left + width; x++) {
            if (x % 3 == 0) {
                setPixel(frame, x, top + y, hardware::INK_BLACK);
            }

            if ((x ^ 1) % 3 == 0) {
                setPixel(frame, x, top + height + gap + y, hardware::INK_BLACK);
            }
        }
    }

    outlineRect(frame, left - 12, top - 12, width + 24, height + 24, 4, hardware::INK_BLACK);
    outlineRect(frame, left - 12, top + height + gap - 12, width + 24, height + 24, 4, hardware::INK_BLACK);
}

static void buildPattern(uint8_t *frame) {
    // White is 0 in both 4 bit halves, so a zero byte is two white pixels.
    static_assert(hardware::INK_WHITE == 0, "memset below fills with white");
    memset(frame, 0, frame_format::BYTES);

    drawCornerMarker(frame);
    drawColourBars(frame);
    drawBitOrderFields(frame, 50, 1200);
    drawBitOrderFields(frame, 650, 1200);
}

static void printBoard() {
    uint32_t flashBytes = 0;
    esp_flash_get_physical_size(nullptr, &flashBytes);

    Serial.printf("Chip: %s revision %d, %d cores, %lu MHz\n", ESP.getChipModel(),
                  ESP.getChipRevision(), ESP.getChipCores(), (unsigned long)ESP.getCpuFreqMHz());
    Serial.printf("Flash: %lu bytes on the chip, %lu bytes in the build settings (want 16 MB)\n",
                  (unsigned long)flashBytes, (unsigned long)ESP.getFlashChipSize());
    Serial.printf("PSRAM: %lu bytes, %lu free (want 8 MB)\n",
                  (unsigned long)ESP.getPsramSize(), (unsigned long)ESP.getFreePsram());
}

static void printInputs() {
    const uint32_t pinOff = readBatteryPinMillivolts(false);
    const uint32_t pinOn = readBatteryPinMillivolts(true);
    const BatteryReading battery = readBattery();

    Serial.printf("Battery pin: %4lu mV divider off (want ~0), %4lu mV on; battery %4lu mV%s | "
                  "buttons GPIO%d %s, GPIO%d %s, GPIO%d %s\n",
                  (unsigned long)pinOff, (unsigned long)pinOn, (unsigned long)battery.millivolts,
                  battery.plausible ? "" : " (implausible)",
                  hardware::PIN_BUTTON_WAKE, isWakeButtonPressed() ? "PRESSED" : "up",
                  hardware::PIN_BUTTON_2, digitalRead(hardware::PIN_BUTTON_2) == LOW ? "PRESSED" : "up",
                  hardware::PIN_BUTTON_3, digitalRead(hardware::PIN_BUTTON_3) == LOW ? "PRESSED" : "up");
}

void setup() {
    Serial.begin(115200);
    releaseWakeButton();
    pinMode(hardware::PIN_BUTTON_2, INPUT_PULLUP);
    pinMode(hardware::PIN_BUTTON_3, INPUT_PULLUP);

    // Give the serial monitor on the Mac time to attach after a reset.
    delay(3000);

    const char *wakeReason = wakeReasonName();

    Serial.printf("\nfamilieframe test pattern, wake: %s, reset: %s\n", wakeReason, resetReasonName());
    printBoard();

    // Only a fresh start paints. A wake by the button or the timer is the
    // sleep test: it reports and sleeps again.
    if (strcmp(wakeReason, "power") == 0) {
        uint8_t *frame = static_cast<uint8_t *>(ps_malloc(frame_format::BYTES));

        if (frame == nullptr) {
            Serial.println("PSRAM: cannot allocate the frame buffer");
        } else {
            buildPattern(frame);
            Serial.println("Painting, this takes about 30 seconds...");

            const uint32_t start = millis();
            const bool painted = paintFrame(frame);

            Serial.printf("Paint %s after %lu ms\n", painted ? "done" : "FAILED",
                          (unsigned long)(millis() - start));
            free(frame);
        }
    }

    Serial.printf("Reporting for %lu s. Press each button and watch which pin changes.\n",
                  (unsigned long)REPORT_SECONDS);

    for (uint32_t second = 0; second < REPORT_SECONDS; second++) {
        printInputs();
        delay(1000);
    }

    Serial.println("Now press the wake button within the hour: the board must wake and print 'wake: button'.");
    deepSleep(SLEEP_SECONDS);
}

void loop() {
    // Never reached: setup() always ends in deep sleep.
}
