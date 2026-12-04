// The frame format of the device and server contract (ARCHITECTURE.md
// section 4): 1200 by 1600 pixels, row by row from the top, 4 bits per
// pixel, two pixels per byte. The ink codes and the bit order are in
// hardware.h because they are not verified on the panel yet.

#pragma once

#include <stddef.h>
#include <stdint.h>

namespace frame_format {

constexpr int WIDTH = 1200;
constexpr int HEIGHT = 1600;
constexpr size_t BYTES_PER_ROW = WIDTH / 2;
constexpr size_t BYTES = BYTES_PER_ROW * HEIGHT;

static_assert(BYTES == 960000, "the contract promises exactly 960,000 bytes");

}  // namespace frame_format
