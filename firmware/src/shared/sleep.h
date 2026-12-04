// Waking up and going to deep sleep. Both programs use these, so the test
// pattern also checks that the button wakes the board.

#pragma once

#include <stdint.h>

// Why the chip runs this time: "timer", "button" or "power". "power" covers
// everything that is not a wake from deep sleep: battery connected, reset
// button, a crash or a brownout. X-Reset-Reason tells those apart.
const char *wakeReasonName();

// Why the chip last started, as a short lowercase word for X-Reset-Reason.
// "deepsleep" is the normal value; "brownout" means the voltage dropped so
// far that the chip restarted.
const char *resetReasonName();

// Call early after every start. A wake by the button leaves its pin in the
// sleep mode configuration; this hands it back to the normal pin functions.
void releaseWakeButton();

bool isWakeButtonPressed();

// Sleeps for `seconds`, or until the button is pressed. Never returns:
// the next wake starts the program again from setup().
[[noreturn]] void deepSleep(uint32_t seconds);
