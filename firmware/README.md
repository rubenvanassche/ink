# Firmware

The program that runs on the frame. It is a PlatformIO project with two programs:

* **frame**: the real firmware. Every wake it measures the battery, connects to Wi-Fi, asks the server for the frame, switches the radio off, paints the frame and goes back to deep sleep.
* **testpattern**: a small program for the first days with the board (milestone 9). It needs no Wi-Fi. It paints colour bars and markers and prints the battery reading and the buttons on the serial port, so the guesses about the hardware can be checked one by one.

Both programs share every version and setting, so the test pattern tests the same toolchain, library and paint code as the real firmware.

Nothing here has run on a board yet. Read "What compiling proves" before trusting it.

## Files

| File | What it is |
|---|---|
| `platformio.ini` | The project file, comparable to `composer.json`. It pins the platform, the board, the library and the build flags, and defines the two programs (`[env:frame]` and `[env:testpattern]`). |
| `partitions.csv` | The flash layout: which part of the 16 MB flash holds what. |
| `include/hardware.h` | Every unverified fact about the hardware in one place: pins, the battery divider, the ink codes, the orientation, the bit order. Each value says where it comes from and how it is checked. |
| `include/frame_format.h` | The size of a frame: 1200 by 1600 pixels, 960,000 bytes. |
| `include/secrets.example.h` | Template for `include/secrets.h`, which holds the Wi-Fi name, the password and the frame URL. `secrets.h` is ignored by git. |
| `src/shared/panel.cpp` | `paintFrame()`: hands a frame to the display library and runs the refresh. Both programs use it. |
| `src/shared/battery.cpp` | `readBattery()`: switches the battery divider on, reads the voltage, switches it off. |
| `src/shared/sleep.cpp` | Wake reason, reset reason, the wake button and `deepSleep()`. |
| `src/frame/main.cpp` | The real firmware: one wake from top to bottom. Start reading here. |
| `src/frame/frame_fetch.cpp` | The HTTP request with all headers of the contract, and the checks on the answer. |
| `src/frame/wifi_link.cpp` | Wi-Fi connect (fast path to the known access point, then a normal scan) and radio off. |
| `src/frame/wake_state.h` | What the firmware remembers between wakes, and the result names for `X-Prev-Result`. |
| `src/frame/config.h` | Firmware version, sleep limits and timeouts. |
| `src/testpattern/main.cpp` | The test pattern program. The comment at the top says what the panel should show. |

## Terms

**Deep sleep.** The chip switches off its processor, its normal memory and the radio, and only a timer and a few pins stay awake. When the timer runs out or the button is pressed, the program starts again from the top, as if the board had just been switched on.

**RTC memory.** A small memory block (8 KB) that stays powered during deep sleep, so variables marked `RTC_DATA_ATTR` keep their values between wakes. It is cleared when the battery is disconnected, which only costs one extra download.

**PSRAM.** Extra memory (8 MB) next to the chip, slower than the internal 512 KB but much larger. The 960,000 byte frame does not fit in internal memory, so the download goes into PSRAM, and the display library keeps its own copy there too.

**Partition table.** The list that divides the flash memory into named areas, comparable to partitions on a disk. The bootloader reads it at every start to find the firmware.

**Brownout.** The supply voltage dropped so far that the chip restarted itself to avoid wrong results. A weak battery under the load of the radio or a panel refresh causes it, and the next request reports it as `X-Reset-Reason: brownout`.

**Bootloader.** A small program at the start of the flash that runs first, reads the partition table and starts the firmware.

**GPIO.** A pin of the chip that the program can read or drive. "GPIO2" means pin number 2 of the chip, not pin 2 on the board's connector.

## Compile

### With Docker, nothing to install

From the root of the repository:

```
docker run --rm \
  -v "$PWD/firmware":/firmware \
  -v familieframe-platformio:/root/.platformio \
  -e PIP_CACHE_DIR=/root/.platformio/.pip-cache \
  -e SOURCE_DATE_EPOCH=1796083200 \
  -w /firmware \
  python:3.12.16-bookworm \
  sh -c "pip install -q --root-user-action=ignore platformio==6.2.0 && pio run"
```

This compiles both programs. The first run downloads the platform, the toolchain and the library (about 4.3 GB, most of it prebuilt Espressif libraries for every ESP32 variant) into the Docker volume `familieframe-platformio` and takes a few minutes. Later runs take under a minute. Add `-e frame` or `-e testpattern` after `pio run` to compile one program. Remove the volume with `docker volume rm familieframe-platformio` when you no longer need it.

The results land in `firmware/.pio/build/<program>/`. `firmware.bin` is the program itself.

`SOURCE_DATE_EPOCH` fixes the compile date that the Arduino core prints at boot (1 December 2026). Without it every build embeds the current time, so two builds of the same code differ in a few bytes. With it, two clean builds of the same code with this command give byte for byte the same `firmware.bin`. A build in another folder (GitHub Actions, for example) can still differ in a few bytes, because file paths end up in error messages inside the program; the versions and the code are the same.

Docker cannot reach the USB port on a Mac, so flashing needs PlatformIO on the Mac itself (below).

### With PlatformIO

Install PlatformIO Core 6.2.0, for example in a Python virtual environment:

```
python3 -m venv ~/.platformio-venv
~/.platformio-venv/bin/pip install platformio==6.2.0
```

Then, in `firmware/`:

```
pio run                    # compile both programs
pio run -e frame           # compile one
```

### Secrets

```
cp include/secrets.example.h include/secrets.h
```

Fill in the Wi-Fi name, the password and the frame URL (`http://<nas address>:<port>/api/frame`). Without `secrets.h` the build still works with the placeholders and prints a warning: that is how GitHub Actions builds. A board flashed like that cannot connect and reports `wifi_failed` every hour.

## Flash over USB (when the board is here)

1. Connect the board to the Mac with a USB C cable that carries data.
2. Flash and open the serial monitor in one step:

   ```
   pio run -e testpattern -t upload -t monitor
   ```

   For the real firmware use `-e frame`. Stop the monitor with Ctrl+C.

3. If the upload cannot find the board: hold the BOOT button, press and release RESET, release BOOT, and run the command again. Deep sleep switches the USB port off too, so a sleeping board is invisible to the Mac until it wakes or is reset.

## What compiling proves

The GitHub Actions workflow `.github/workflows/firmware.yml` compiles both programs on every change under `firmware/`, in the same Docker image as the command above.

A green build proves:

* the code uses the library and the Arduino core correctly, at the pinned versions;
* the flash layout with two firmware slots is built into the image, for a 16 MB flash;
* PSRAM in octal mode is selected (the build stops with an error otherwise);
* both programs fit, with a lot of room to spare.

It proves nothing about the hardware. These things can still be wrong on the real board:

* the ink codes, the orientation and the bit order on this panel;
* the battery pins and the divider (GPIO1, GPIO6, 1 to 2);
* which physical button is GPIO2, and whether it wakes the board from deep sleep;
* the flash and PSRAM size of this particular board;
* whether a refresh finishes within the library's limit of 30 seconds per step;
* the current the board draws in deep sleep, including any current that leaks through the display pins while the panel is switched off;
* whether the fast Wi-Fi reconnect works with the home access point, and how long the connect takes;
* whether the battery voltage holds up under the radio and the refresh, or the board browns out;
* how accurate the battery reading is.

The next section lists how each of these is checked.

## Unverified items and how they are settled

All values are in `include/hardware.h`. "Schematic" means Seeed's EE02 schematic V1.0 (sheet 4, Power, and sheet 5, XIAO), which is better evidence than the community projects quoted in the brief but still not the board itself.

| Item | Current value and source | How milestone 9 settles it |
|---|---|---|
| Ink codes | white `0x0`, black `0xF`, red `0x6`, yellow `0xB`, blue `0xD`, green `0x2`. The library's T133A01 driver translates exactly these six values; any other value becomes white. | The test pattern shows six bars from left to right in that order, with 1 to 6 small squares above each. Each bar must show its ink. |
| Orientation | Library rotation 0 (1200 wide, 1600 high), so the frame needs no rotation. Which edge of the glass is "top" is unknown. | The test pattern puts a black and red marker in the top left corner of the frame. It must appear in the top left corner of the panel as it hangs. |
| Bit order | Left pixel in the high 4 bits. The library stores and sends it that way. | The test pattern shows two striped fields per half of the panel. The upper one must have fine lines, the lower one coarser doubled lines. Swapped means the panel reads the low bits first. A phone photo, zoomed in, makes it easy to see. |
| Battery pin | GPIO1. Community projects and the schematic (net `BAT_ADC`). | The test pattern prints the battery voltage. Compare it with a multimeter on the battery connector. |
| Battery divider | 1 to 2. Community projects and the schematic (R28 and R29, both 10K). | Same comparison. |
| Battery divider switch | GPIO6 must be high while reading. Found in the schematic (net `ADC_EN`, a load switch with a pull-down). The community projects do not mention it. | The test pattern prints the pin voltage with the switch off (should be near 0) and on (half the battery voltage). |
| Wake button | GPIO2, pressed means LOW. Community projects and the schematic (net `BUTON1`, with its own 10K pull-up). Buttons 2 and 3 are GPIO3 and GPIO5. | The test pattern prints all three buttons every second for a minute; press each one. Then it sleeps; a press on the wake button must wake it and print `wake: button`. |
| Pull-up in deep sleep | The chip's internal pull-up is kept on in deep sleep as a backup for the board's own resistor. | Measure the sleep current with `KEEP_INTERNAL_PULLUP_IN_SLEEP` on and off, and check that the button still wakes the board with it off. |
| 16 MB flash, 8 MB PSRAM | Seeed's wiki for the XIAO ESP32-S3 Plus and the pinned board definition. | The test pattern prints the flash size the chip reports and the PSRAM size. |
| Refresh time | The library waits at most 30 seconds per step of the refresh. Spectra 6 panels take 20 to 30 seconds. | The test pattern prints how long painting took. Close to 30 seconds means a cold kitchen could make it fail. |
| Sleep current | Unknown. | Multimeter in line with the battery while the board sleeps (ARCHITECTURE.md section 14). |

## Decisions and why

### Why this platform version

PlatformIO needs a "platform" for the chip: the compiler, the upload tool and the Arduino core. There are two choices for the ESP32.

* **pioarduino** (chosen), version 55.03.313: Arduino core 3.3.13 on ESP-IDF 5.5.6. It has a board definition for the XIAO ESP32-S3 Plus, the module on the EE02: 16 MB flash, octal PSRAM, and the matching pin names. Every package in it is pinned to an exact download.
* The official **espressif32** platform. Version 8.0.0 has Arduino core 3.3.12 but no board definition for the Plus, and it pins its packages with version ranges, so the same `platformio.ini` could install a newer patch release next year. Version 9.0.0 moved to Arduino core 4.0.0, which is two weeks old and a major version.

The Seeed wiki asks for Arduino core 3.1.2 or later for this board, so the old 2.x line is out. The platform is pinned to the git commit behind the release tag (`c50a5e18`), which cannot change. PlatformIO Core itself is pinned to 6.2.0, and the Docker image to `python:3.12.16-bookworm`.

### Why this library commit

Seeed_GFX2 has one release tag, `v1.0.0` from September 2026. It does not yet have the board header that Seeed's own 13.3 inch examples include, and more than a hundred commits with ePaper fixes came after it. The project therefore pins the last code commit, `024f8a5` from 1 December 2026. Pinning to a commit gives the same code forever, as long as Seeed does not rewrite the history of the repository.

### What the library expects

* **Start.** `display.begin<Board_XIAO_ePaper_EE02, Config_Seeed_ePaper_13inch3_Colorful_T133A01>()`, as in Seeed's 13.3 inch bitmap example. The starter's form, `Seeed_GFX display(Seeed_Product::Seeed_ePaper_13INCH3_C)` followed by `display.begin()`, also exists in the library and builds the same board, driver and panel. The firmware uses the explicit form because it names the board and the panel in the code.
* **Frame format.** The library keeps the picture in its own buffer with exactly the contract format: 4 bits per pixel, two pixels per byte, left pixel in the high bits, rows from the top, 600 bytes per row. The values in that buffer are the `TFT_EPD_*` ink codes. At refresh the driver translates each code to the panel's own code and sends the left half of every row to one controller chip and the right half to the other.
* **How the frame goes in.** Because the formats are equal, `paintFrame()` copies the 960,000 bytes straight into the library's buffer (`Panel_EPaper::frameBuffer()`). It first checks that the buffer has the expected size, rotation and colour mode, and refuses to paint otherwise. The library's `pushImage4BPP()` would give the same result, but walks all 1.92 million pixels one by one.

### Why the radio goes off before painting

* A refresh takes 20 to 30 seconds. A radio that stays on during that time costs energy for nothing.
* The radio draws current peaks of several hundred milliampere. Together with the panel's own peaks, a half empty battery can drop far enough for a brownout, which restarts the chip in the middle of a refresh and leaves a damaged picture.
* For the same reason the panel is only switched on after the download. The display library powers the panel and resets its controller in `begin()`, so `begin()` runs in `paintFrame()` and not at wake.

### Why this partition layout

The 16 MB flash is divided as Espressif's own default 16 MB layout, without the file system partition the firmware does not use:

| Area | Size | Purpose |
|---|---|---|
| `nvs` | 20 KB | Small settings storage used by Wi-Fi and the Arduino core |
| `otadata` | 8 KB | Records which of the two firmware slots starts |
| `app0` | 6.25 MB | Firmware slot 1 |
| `app1` | 6.25 MB | Firmware slot 2 |
| `coredump` | 64 KB | Crash information the core can write after a crash |

Two slots are needed for updates over Wi-Fi (milestone 12): the new firmware is written into the slot that is not running, and the board only switches when it is complete. Setting this layout now avoids changing it later, which would need a USB cable anyway. About 3.4 MB between `app1` and `coredump` stays unused. The firmware uses about 1.1 MB of its 6.25 MB slot.

### Failures, sleep and the counter

* After any failure the board keeps the old picture, goes back to sleep and reports the failure in `X-Prev-Result` of the next request. There is no retry and no error screen.
* A `503` (the server could not render a frame) counts as `http_failed`.
* The server sends `X-Sleep-Seconds` on every answer (`200`, `304` and `503`), and the board follows it whenever the answer carried it, also after a failure such as a `503` or a broken body. It is limited to between 60 seconds and 24 hours. It must be a plain number; anything else counts as missing. Without a usable value (no Wi-Fi, no answer, no header) the board sleeps one hour.
* The sleep timer of the chip can run a little fast. That does not cause a double wake: the server treats a request up to 5 minutes before a slot as that slot, and its sleep time then runs to the slot after it.
* The board waits up to 60 seconds for the first byte of the answer (`HTTP_RESPONSE_TIMEOUT_MS`). On a normal hourly wake the server rendered the frame ahead of time and answers within tens of milliseconds. After a button press, or when the board comes before its frame exists, the server renders on request: 6.7 seconds on a fast Mac, possibly 20 to 40 seconds on the NAS. The radio stays on while it waits, at roughly 100 mA, so a 40 second wait costs about 1 mAh, close to a whole repaint. That is accepted because it only happens on those rare wakes. Once the body starts, a pause of more than 5 seconds counts as a broken download (`HTTP_BODY_STALL_MS`). The board counts the bytes and stops at 960,000; it does not wait for the server to close the connection.
* `X-Failed-Wakes` counts the wakes with `wifi_failed`, `http_failed` or `paint_failed` since the last wake with `ok`, `unchanged` or `low_battery`. A `low_battery` wake does not count as failed, because the server answered.
* The ETag is stored only after the frame is really on the panel. After a failed paint it is cleared, so the next wake downloads the frame again.
* The first wake after the battery is connected has no previous wake, so `X-Prev-Result` and `X-Prev-Awake-Ms` are left out. `X-Prev-Awake-Ms` counts from the start of the program, not from the moment the chip woke up, so it misses the boot time (roughly a quarter of a second).
* `X-Reset-Reason` is one of `poweron`, `external`, `software`, `panic`, `watchdog`, `deepsleep`, `brownout` or `other`. `deepsleep` is the normal value.
* `X-Device-Id` is the factory MAC address of the chip as 12 lowercase hex characters.

### Low battery

ARCHITECTURE.md section 14 has three steps. Steps 1 and 2 happen on the server; the firmware only reports the voltage. Step 3 is in the firmware: below `BATTERY_CUTOFF_MV` the board never paints. It still sends its request, so the server sees the voltage, but it does not download the body and reports `low_battery`.

The cutoff voltage is a **placeholder** (3300 mV) until the battery is bought and measured (milestone 10). A reading below 2500 mV is treated as broken (wrong pin, divider off, USB power without a battery) and does not block painting, so a wrong pin guess cannot freeze the picture.

Open for the owner: below the cutoff the board still uses Wi-Fi every wake, which costs some charge and could cause a brownout on a nearly empty cell. The server's step 2 already asks for 24 hours of sleep at a slightly higher voltage, so in practice this should rarely happen.
