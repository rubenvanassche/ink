#include "sleep.h"

#include <Arduino.h>
#include <driver/rtc_io.h>
#include <esp_sleep.h>
#include <esp_system.h>

#include "hardware.h"

static constexpr gpio_num_t WAKE_PIN = static_cast<gpio_num_t>(hardware::PIN_BUTTON_WAKE);

const char *wakeReasonName() {
    switch (esp_sleep_get_wakeup_cause()) {
        case ESP_SLEEP_WAKEUP_TIMER:
            return "timer";
        case ESP_SLEEP_WAKEUP_EXT1:
            return "button";
        default:
            return "power";
    }
}

const char *resetReasonName() {
    switch (esp_reset_reason()) {
        case ESP_RST_POWERON:
            return "poweron";
        case ESP_RST_EXT:
            return "external";
        case ESP_RST_SW:
            return "software";
        case ESP_RST_PANIC:
            return "panic";
        case ESP_RST_INT_WDT:
        case ESP_RST_TASK_WDT:
        case ESP_RST_WDT:
            return "watchdog";
        case ESP_RST_DEEPSLEEP:
            return "deepsleep";
        case ESP_RST_BROWNOUT:
            return "brownout";
        default:
            return "other";
    }
}

void releaseWakeButton() {
    // After a button wake the pin still belongs to the RTC block (the part
    // of the chip that stays on in deep sleep). Hand it back to the normal
    // GPIO block, or digitalRead() does not see it. Harmless otherwise.
    rtc_gpio_deinit(WAKE_PIN);
    pinMode(hardware::PIN_BUTTON_WAKE, INPUT_PULLUP);
}

bool isWakeButtonPressed() {
    return digitalRead(hardware::PIN_BUTTON_WAKE) == LOW;
}

static void armButtonWake() {
    // A button that is held (or stuck) at this moment would wake the board
    // the instant it falls asleep, again and again, until the battery is
    // empty. Then this sleep only ends by the timer.
    if (isWakeButtonPressed()) {
        Serial.println("Sleep: button is pressed, timer wake only");
        return;
    }

    if (hardware::KEEP_INTERNAL_PULLUP_IN_SLEEP) {
        // Deep sleep powers down the normal GPIO block and with it the
        // INPUT_PULLUP set at wake. The RTC block has its own pull-up per
        // pin, which only holds while the RTC peripherals stay powered.
        rtc_gpio_init(WAKE_PIN);
        rtc_gpio_set_direction(WAKE_PIN, RTC_GPIO_MODE_INPUT_ONLY);
        rtc_gpio_pulldown_dis(WAKE_PIN);
        rtc_gpio_pullup_en(WAKE_PIN);
        esp_sleep_pd_config(ESP_PD_DOMAIN_RTC_PERIPH, ESP_PD_OPTION_ON);
    }

    // EXT1 is the wake source that watches RTC pins in deep sleep.
    // GPIO2 is an RTC pin, and the button pulls it low.
    esp_sleep_enable_ext1_wakeup(1ULL << hardware::PIN_BUTTON_WAKE, ESP_EXT1_WAKEUP_ANY_LOW);
}

void deepSleep(uint32_t seconds) {
    Serial.printf("Sleep: %lu s\n", (unsigned long)seconds);
    Serial.flush();

    esp_sleep_enable_timer_wakeup(static_cast<uint64_t>(seconds) * 1000000ULL);
    armButtonWake();
    esp_deep_sleep_start();
}
