#include "battery.h"

#include <Arduino.h>

#include "hardware.h"

// One ADC reading jumps by a few millivolts; the average of 16 is steady
// enough for a value the server only uses as a trend.
static constexpr int SAMPLES = 16;

uint32_t readBatteryPinMillivolts(bool dividerOn) {
    pinMode(hardware::PIN_BATTERY_ADC_ENABLE, OUTPUT);
    digitalWrite(hardware::PIN_BATTERY_ADC_ENABLE, dividerOn ? HIGH : LOW);
    delay(hardware::BATTERY_SETTLE_MS);

    // analogReadMilliVolts() applies the ADC calibration stored in the chip
    // at the factory. The default attenuation reads up to about 3.1 V, and
    // the divider keeps the pin under 2.1 V.
    uint32_t sum = 0;

    for (int i = 0; i < SAMPLES; i++) {
        sum += analogReadMilliVolts(hardware::PIN_BATTERY_ADC);
    }

    // Switch the divider off again. It only draws current while it is on,
    // and in deep sleep the board's pull-down resistor keeps it off.
    digitalWrite(hardware::PIN_BATTERY_ADC_ENABLE, LOW);

    return sum / SAMPLES;
}

BatteryReading readBattery() {
    const uint32_t millivolts = readBatteryPinMillivolts(true) * hardware::BATTERY_DIVIDER;

    return BatteryReading{
        millivolts,
        millivolts >= hardware::BATTERY_PLAUSIBLE_MIN_MV,
    };
}
