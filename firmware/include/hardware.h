// Every fact about the hardware that has not been checked on a real board.
//
// Each value says where it comes from and how milestone 9 checks it, mostly
// with the test pattern program (src/testpattern). When a value is confirmed
// on the board, change its status line to "verified on <date>".
//
// Sources used below:
//   [schematic] Seeed, "XIAO ePaper Display Board EE02" schematic V1.0,
//               202000224_XIAO_ePaper_Display_Board_EE02_V1.pdf, sheet 4
//               (Power) and sheet 5 (XIAO).
//   [library]   Seeed_GFX2 at commit 024f8a5, the pinned library version.
//   [community] Community projects for the EE02, quoted in docs/BRIEF.md.
//
// A schematic is better evidence than a community project, but it is still
// a drawing: the board in the box can differ. So everything here stays
// unverified until the board has shown it.

#pragma once

#include <stdint.h>

namespace hardware {

// ---------------------------------------------------------------- battery --

// Battery sense input, GPIO1 (XIAO pin D0/A0).
// Source: [community] and [schematic] sheet 5, net BAT_ADC on GPIO1_D0/A0.
// Check: the test pattern prints the voltage; compare it with a multimeter
// on the battery connector.
constexpr uint8_t PIN_BATTERY_ADC = 1;

// Switch that connects the divider to the battery, GPIO6 (XIAO pin D5).
// Source: [schematic] sheet 4, "BAT ADC DETE": a TPS22916 load switch
// between VBAT and the divider, enabled by net ADC_EN, which sheet 5 puts on
// GPIO6_D5. A 100K resistor (R27) pulls the enable low, so the divider is
// off unless the firmware drives this pin high. The community projects do
// not mention this pin; without it the reading would be close to 0 mV.
// This also settles the worry in ARCHITECTURE.md section 13 that the divider
// drains the battery all the time: it does not.
// Check: the test pattern prints the reading with the switch off (should be
// near 0 mV) and on (should be half the battery voltage).
constexpr uint8_t PIN_BATTERY_ADC_ENABLE = 6;

// The divider halves the battery voltage, so the ADC sees at most 2.1 V.
// Source: [community] "1 to 2", and [schematic] sheet 4: R28 10K over
// R29 10K, both 1 percent.
// Check: same multimeter comparison as above.
constexpr uint32_t BATTERY_DIVIDER = 2;

// Time between switching the divider on and reading it. The load switch
// needs well under a millisecond and the 1 nF filter capacitor (C62) about
// 5 microseconds, so 5 ms is a wide margin, not a measured value.
constexpr uint32_t BATTERY_SETTLE_MS = 5;

// A running board cannot have a battery below this voltage: the cell's
// protection circuit cuts it off first. A lower reading means the reading is
// broken (wrong pin, divider off, no battery on USB power), and then the
// firmware must not apply the cutoff below, or a wrong pin would stop all
// painting.
constexpr uint32_t BATTERY_PLAUSIBLE_MIN_MV = 2500;

// Low battery step 3 (ARCHITECTURE.md section 14): below this voltage the
// firmware never paints.
// PLACEHOLDER. The battery is not bought yet, so this value is not decided.
// Milestone 10 sets it together with the step 2 voltage in config.yaml.
// 3300 mV is a common "nearly empty" point for a lithium cell under light
// load and is used here only so the code has a value.
constexpr uint32_t BATTERY_CUTOFF_MV = 3300;

// ---------------------------------------------------------------- buttons --

// The wake button, GPIO2 (XIAO pin D1).
// Source: [community] "first user key on GPIO2", and [schematic] sheet 5:
// net BUTON1 on GPIO2_D1/A1. The button connects the pin to ground, and a
// 10K resistor (R36) pulls it up to the 3.3 V supply of the XIAO, which
// stays on in deep sleep. So the pin reads LOW while the button is pressed.
// Which of the three physical buttons is BUTON1 is not printed anywhere we
// found.
// Check: the test pattern prints the state of all three buttons once per
// second; press each one and note which pin changes. Then sleep and press
// it to check that it wakes the board.
constexpr uint8_t PIN_BUTTON_WAKE = 2;

// Keep the chip's own pull-up resistor on the wake button during deep sleep.
// Deep sleep switches off the part of the chip that holds the normal pin
// settings, so INPUT_PULLUP is gone while the board sleeps. Without any
// pull-up the pin floats and can wake the board at random. The schematic
// shows an external 10K pull-up (R36), which would be enough on its own;
// the internal one stays on as a backup until the board confirms R36. It
// costs a few microampere, because the chip must keep its RTC peripherals
// powered to hold it.
// Check: milestone 9 measures the sleep current with this on and off. If
// the button still wakes the board with it off, switch it off.
constexpr bool KEEP_INTERNAL_PULLUP_IN_SLEEP = true;

// The other two buttons, only used by the test pattern for now.
// Source: [schematic] sheet 5: BUTON2 on GPIO3_D2/A2, BUTON3 on GPIO5_D4/A4.
constexpr uint8_t PIN_BUTTON_2 = 3;
constexpr uint8_t PIN_BUTTON_3 = 5;

// ---------------------------------------------------------------- display --
//
// The display pins are not here: the library owns them. For reference, the
// library's EE02 board file uses CS 44, CS2 41, DC 10, RST 38, BUSY 4,
// SCLK 7, MOSI 9 and panel power enable 43, and the schematic shows the
// same nets on the same pins. Panel power is a second TPS22916 load switch
// with a 100K pull-down (R26), so the panel is unpowered in deep sleep even
// though the chip stops driving pin 43.

// Ink codes: the 4 bit value per pixel that selects an ink.
// Source: ARCHITECTURE.md section 4, and [library]: TFT_EPD_* in
// src/core/Color.h and Driver_T133A01::colorGet(), which turns exactly
// these six values into the panel's own codes and turns any other value
// into white.
// Check: the test pattern shows six bars in this order, left to right.
// Each bar must show the ink named here.
constexpr uint8_t INK_WHITE = 0x0;
constexpr uint8_t INK_BLACK = 0xF;
constexpr uint8_t INK_RED = 0x6;
constexpr uint8_t INK_YELLOW = 0xB;
constexpr uint8_t INK_BLUE = 0xD;
constexpr uint8_t INK_GREEN = 0x2;

// Orientation: library rotation 0, which the library treats as 1200 pixels
// wide and 1600 high. With rotation 0 the library stores pixels in exactly
// the order of the frame, so a frame can be copied in as it is.
// Source: [library] Config_Seeed_ePaper_13inch3_Colorful_T133A01 (1200 by
// 1600) and Panel_EPaper::mapToPhysical(), which does nothing at rotation 0.
// Seeed's own 13.3 inch bitmap example turns to rotation 1 only because its
// picture is landscape. Which physical edge of the panel is "top" is not
// known.
// Check: the test pattern draws a marker in the top left corner of the
// frame. If it shows up in another corner, the server must flip the frame
// (or this value changes, at the cost of a slower copy).
constexpr uint8_t PANEL_ROTATION = 0;

// Bit order: the left pixel of each pair is in the high 4 bits of the byte.
// Source: ARCHITECTURE.md section 4, and [library]: Panel_EPaper stores
// "high nibble = left" and Driver_T133A01::pushColors() sends each byte to
// the panel unchanged in that order. Whether the panel shows the high 4
// bits on the left is a property of the panel controller.
// Check: the test pattern draws two striped fields that swap their look if
// the order were the other way around (see src/testpattern/main.cpp).
constexpr bool LEFT_PIXEL_IN_HIGH_BITS = true;

}  // namespace hardware
