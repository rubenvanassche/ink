// Battery voltage. Measure before Wi-Fi starts: the radio draws bursts of
// several hundred milliampere, which pull the battery voltage down and would
// make it look emptier than it is.

#pragma once

#include <stdint.h>

struct BatteryReading {
    uint32_t millivolts;  // battery voltage, after undoing the divider
    bool plausible;       // false when the value cannot come from a running board
};

BatteryReading readBattery();

// Raw voltage on the ADC pin in millivolts with the divider switched on or
// off. Only the test pattern uses this, to check the enable pin.
uint32_t readBatteryPinMillivolts(bool dividerOn);
