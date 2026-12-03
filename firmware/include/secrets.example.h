// Copy to secrets.h (which is gitignored) and fill in.
#pragma once

#define WIFI_SSID  "your-network"
#define WIFI_PASS  "your-password"

// The frame endpoint on your NAS. Plain HTTP on the LAN keeps the radio time short.
#define FRAME_URL  "http://192.168.1.10:8080/api/frame"
