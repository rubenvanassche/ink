// Connecting to Wi-Fi and switching the radio off again.

#pragma once

#include <stdint.h>

#include "wake_state.h"

struct WifiLink {
    bool connected;
    uint32_t connectMs;  // X-Wifi-Ms: from the first attempt to an IP address
    int32_t rssi;        // X-Rssi: signal strength in dBm, closer to 0 is better
};

// Connects, trying the access point remembered in `state` first. Updates
// the remembered access point and channel in `state`.
WifiLink connectWifi(const char *ssid, const char *password, WakeState &state);

// Switches the radio off completely. Call this before painting: the radio
// idles at tens of milliampere, and the refresh needs the battery for
// itself (see README.md, "Why the radio goes off before painting").
void radioOff();
