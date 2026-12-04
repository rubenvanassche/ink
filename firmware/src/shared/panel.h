// Painting a frame on the panel. Both programs use this one function, so
// the test pattern tests the same path as the real firmware.

#pragma once

#include <stdint.h>

// Shows `frame` (frame_format::BYTES bytes in the contract format) on the
// panel and switches the panel off again. Blocks for the whole refresh,
// about 20 to 30 seconds. Returns false when the library or the panel
// reports an error; the reason is printed on the serial port.
bool paintFrame(const uint8_t *frame);
