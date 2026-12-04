#include "panel.h"

#include <Arduino.h>
#include <Seeed_GFX.h>
#include <string.h>
#include <type_traits>

#include "board/boards/XIAO_ePaper_Boards.h"
#include "driver/epaper/Driver_T133A01.h"
#include "panel/Panel_EPaper.h"

#include "frame_format.h"
#include "hardware.h"

// The 13.3 inch panel config tells the library to build a Panel_EPaper.
// The cast in paintFrame() relies on that, so make the compiler check it.
static_assert(
    std::is_same<Config_Seeed_ePaper_13inch3_Colorful_T133A01::Panel, Panel_EPaper>::value,
    "the panel config no longer creates a Panel_EPaper");

// The straight copy below only works when the frame and the library agree on
// the bit order. If milestone 9 finds the panel wants the other order, the
// fix belongs on the server (pack the other way), not in a slower copy here.
static_assert(hardware::LEFT_PIXEL_IN_HIGH_BITS, "paintFrame() copies bytes unchanged");

static Seeed_GFX display;

bool paintFrame(const uint8_t *frame) {
    // begin() powers the panel through its load switch (pin 43), resets the
    // controller and allocates the library's own 960,000 byte frame buffer
    // in PSRAM. That is why it runs here, after the download, and not at
    // wake: the panel draws no current while the radio is on.
    if (!display.begin<Board_XIAO_ePaper_EE02, Config_Seeed_ePaper_13inch3_Colorful_T133A01>()) {
        Serial.printf("Panel: begin failed: %s\n", display.lastResult().message);
        return false;
    }

    // The library keeps the picture in a buffer with 4 bits per pixel, two
    // pixels per byte, left pixel in the high bits, rows from the top: the
    // contract format byte for byte. So the frame is copied in as it is.
    // pushImage4BPP() would give the same result but walks all 1.92 million
    // pixels one by one. The checks below make sure the library still uses
    // that layout; if a library update changes it, painting fails loudly
    // instead of showing a scrambled picture.
    auto *panel = static_cast<Panel_EPaper *>(display.panelPtr());

    if (panel->frameBuffer() == nullptr) {
        Serial.println("Panel: the library has no frame buffer");
        display.end();
        return false;
    }

    if (panel->frameBufferSize() != frame_format::BYTES) {
        Serial.printf("Panel: library buffer is %u bytes, expected %u\n",
                      (unsigned)panel->frameBufferSize(), (unsigned)frame_format::BYTES);
        display.end();
        return false;
    }

    if (panel->rotation() != hardware::PANEL_ROTATION) {
        Serial.printf("Panel: library rotation is %u, expected %u\n",
                      (unsigned)panel->rotation(), (unsigned)hardware::PANEL_ROTATION);
        display.end();
        return false;
    }

    if (display.capabilities().nativeFormat != PixelFormat::Indexed4) {
        Serial.println("Panel: the library is not in six colour mode");
        display.end();
        return false;
    }

    memcpy(panel->frameBuffer(), frame, frame_format::BYTES);

    // refresh() sends the buffer to both controller chips (left and right
    // half of each row), waits for the refresh and puts the controller to
    // sleep. It gives up when the panel stays busy for 30 seconds in one
    // step.
    const GfxResult result = display.refresh();

    if (!result) {
        // The library warns against sending the sleep command while a
        // refresh may still run, so end() is skipped here. Deep sleep stops
        // driving the power enable pin and its pull-down resistor cuts the
        // panel supply.
        Serial.printf("Panel: refresh failed: %s\n", result.message);
        return false;
    }

    // Controller already asleep; this releases the SPI bus and switches the
    // panel supply off.
    display.end();

    return true;
}
