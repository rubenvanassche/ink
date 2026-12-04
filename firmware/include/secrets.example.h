// Template for secrets.h. Copy this file to include/secrets.h (git ignores
// that file) and fill in your own values:
//
//   cp include/secrets.example.h include/secrets.h
//
// Without secrets.h the build still works and uses these placeholders, with
// a compiler warning. That is how GitHub Actions builds.

#pragma once

// The 2.4 GHz network. The chip has no 5 GHz radio.
#define WIFI_SSID "your-network"
#define WIFI_PASS "your-password"

// The frame endpoint on the NAS. Plain HTTP on the home network.
#define FRAME_URL "http://192.168.1.10:8080/api/frame"
