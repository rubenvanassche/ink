#include "wifi_link.h"

#include <Arduino.h>
#include <WiFi.h>
#include <string.h>

#include "config.h"

static bool waitForConnection(uint32_t timeoutMs) {
    const uint32_t start = millis();

    while (WiFi.status() != WL_CONNECTED) {
        if (millis() - start > timeoutMs) {
            return false;
        }

        delay(10);
    }

    return true;
}

WifiLink connectWifi(const char *ssid, const char *password, WakeState &state) {
    // By default the Wi-Fi library writes the credentials to flash on every
    // connect. That wears the flash and costs time; secrets.h has them.
    WiFi.persistent(false);
    WiFi.setAutoReconnect(false);
    WiFi.mode(WIFI_STA);

    // Power save makes the radio doze between packets, which slows the
    // download. The radio is on for a few seconds only, so full speed and
    // then off uses less energy.
    WiFi.setSleep(false);

    const uint32_t start = millis();
    bool connected = false;

    if (state.channel > 0) {
        WiFi.begin(ssid, password, state.channel, state.bssid, true);
        connected = waitForConnection(WIFI_FAST_TIMEOUT_MS);

        if (!connected) {
            // The access point moved to another channel or was replaced.
            Serial.println("Wi-Fi: known access point did not answer, scanning");
            WiFi.disconnect(true);
            delay(50);
            state.channel = 0;
        }
    }

    if (!connected) {
        WiFi.begin(ssid, password);
        connected = waitForConnection(WIFI_SCAN_TIMEOUT_MS);
    }

    const uint32_t connectMs = millis() - start;

    if (!connected) {
        Serial.printf("Wi-Fi: no connection after %lu ms (status %d)\n",
                      (unsigned long)connectMs, (int)WiFi.status());
        state.channel = 0;

        return WifiLink{false, connectMs, 0};
    }

    memcpy(state.bssid, WiFi.BSSID(), sizeof(state.bssid));
    state.channel = WiFi.channel();

    const int32_t rssi = WiFi.RSSI();

    Serial.printf("Wi-Fi: connected in %lu ms, channel %ld, RSSI %ld dBm, IP %s\n",
                  (unsigned long)connectMs, (long)state.channel, (long)rssi,
                  WiFi.localIP().toString().c_str());

    return WifiLink{true, connectMs, rssi};
}

void radioOff() {
    WiFi.disconnect(true);
    WiFi.mode(WIFI_OFF);
}
