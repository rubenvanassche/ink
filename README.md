# familieframe

A family display on a 13.3 inch E Ink Spectra 6 panel (1200 by 1600 pixels, six inks). A Laravel server renders each frame with Chrome, converts it to the six inks and serves it to the device. The device wakes, fetches the frame, paints it and sleeps.

## Layout

* `server/`: the Laravel application (rendering, preview pages, the device endpoint and the schedule).
* `firmware/`: the PlatformIO project for the device.
* `design/`: the original design, reference only. Never edit it.
* `docs/`: the brief, the architecture (`docs/ARCHITECTURE.md`) and the plan (`docs/PLAN.md`).
* `docker-compose.yml`: a headless Chrome container for local development.
* `docker/`: the production image of the server (`docker/Dockerfile`, built from the repository root).
* `deploy/`: the compose file for the NAS, its settings and the deployment guide.
* `.github/workflows/server.yml`: runs the server tests on every change under `server/`.
* `.github/workflows/image.yml`: builds the image and, on `main`, pushes it to `ghcr.io/rubenvanassche/ink`.

## Deploy on the NAS

The server runs on the Synology in three containers (the app, the scheduler and Chrome). `deploy/README.md` walks through the setup, updates, logs, backups and troubleshooting. Every push to `main` that changes the server builds a new image with the tags `latest` and the short commit hash.

To build the image on your own machine:

```
docker build -f docker/Dockerfile --build-arg FAMILIEFRAME_VERSION="$(git rev-parse --short HEAD)" -t familieframe .
```

## Run milestone 1 locally

You need PHP 8.5, Composer, Node and Docker. The Laravel app runs on your machine. Chrome runs in a container and loads the pages from the app through `host.docker.internal`.

1. Start Chrome:

   ```
   docker compose up -d
   ```

   Chrome listens on `127.0.0.1:9222`. The settings are `CHROME_HOST`, `CHROME_PORT` and `CHROME_APP_URL` in `server/.env`.

2. Start the app. The `--no-reload` flag is required, because only then does PHP start several workers (`PHP_CLI_SERVER_WORKERS=4` in `.env`). Chrome calls the app while the app waits for Chrome, so a single worker would block.

   ```
   cd server
   php artisan serve --no-reload
   ```

3. Open the preview at http://127.0.0.1:8000/preview. It has a page per frame, the ink options, the catalogue and the faces page. A missing render is made when you open a page, so the first visit of the options page takes a minute or two. Keep the browser zoom at 100%, because scaling makes dithered pictures look darker than they are.

4. Render ahead of time from the command line (this also needs Chrome and the running app):

   ```
   php artisan render-frames                       # every scenario and the catalogue
   php artisan render-frames 2027-02-07_1000_gewone-dag
   php artisan render-frames --options --photos    # also every option choice and the faces page
   php artisan render-frames --fresh               # render again, even when a stored result exists
   php artisan render-frames --concurrency=1       # one item at a time, in this process
   ```

   The command renders 6 items at the same time by default, each in its own `php artisan` process. More than 6 was not faster on this machine, because the app has 4 workers and Chrome runs in one container. The full design round (`--options --photos --fresh`) takes about half a minute.

   Results are stored in `server/storage/app/data/frames/`. A scenario render has `screen.png`, `interface.png`, `frame.bin` (the 960,000 byte frame for the device), `ink.png` (measured ink colours), `ink-adapted.png` (the same, scaled so the white ink is screen white), `ink-adapted-reduced.png` and `render.json`. An option choice only gets the files the options page shows (`ink-adapted.png` and `ink-adapted-reduced.png`), so it skips the screen render.

   Dithered photos are cached in `server/storage/app/data/frames/photo-cache/`. The cache key covers the photo contents, the size, the palette and dither settings in `config/inks.php` and the dither code, so a change to any of them renders the photo again. `--fresh` keeps this cache. Delete the folder to force a new dither.

5. Run the tests (they need neither Chrome nor the running app):

   ```
   cd server
   vendor/bin/pest
   ```

Stop Chrome with `docker compose down`.

## Run the device endpoint locally (milestone 2)

The device fetches `GET /api/frame`. `docs/ARCHITECTURE.md` sections 4 and 5 describe the contract and the schedule. Chrome and the app must run as described above, because frames are rendered through Chrome.

1. Prepare the data folder once (section "Configuration" below):

   ```
   cd server
   php artisan prepare-data-disk
   ```

2. Run the scheduler in a second terminal. It starts `render-device-frame` every minute, and that command renders the frame of the next slot 5 minutes before the slot starts (slots run every hour from 07:00 to 23:00, Brussels time, set in `config.yaml`).

   ```
   php artisan schedule:work
   ```

   You can also render a frame by hand:

   ```
   php artisan render-device-frame                     # the next slot, only when it starts within 5 minutes
   php artisan render-device-frame next                # the next slot, however far away
   php artisan render-device-frame "2026-12-04 15:00"  # a given slot
   php artisan render-device-frame next --fresh        # render again, even when the frame exists
   ```

   Without the scheduler the endpoint still works: it renders a missing frame when the request comes in, which takes a few seconds.

   Device frames are stored in `server/storage/app/data/frames/device/<day>/<time>/` (`frame.bin`, `ink-adapted.png`, `render.json`).

3. Simulate the device. The simulator sends the same request and headers as the firmware, checks the answer against the contract and writes the frame as a picture to `server/storage/app/private/simulator/`. It remembers the ETag and the result of the previous wake between runs, like the device does, so a second run gets a `304` until the next slot.

   ```
   php artisan simulate-device                                   # the local endpoint (APP_URL)
   php artisan simulate-device http://127.0.0.1:8000/api/frame   # another address, for example the NAS
   php artisan simulate-device --wake=button                     # a button press: always a new frame
   php artisan simulate-device --battery-mv=3550 --rssi=-80 --prev-result=wifi_failed --failed-wakes=2
   php artisan simulate-device --low-battery                     # a voltage below the battery cutoff: 24 hours of sleep
   php artisan simulate-device --forget                          # forget the ETag, like a battery change
   ```

   Every header has an option (`php artisan simulate-device --help`). The command exits with a failure when the answer breaks the contract or the server has no frame (`503`), so it also works as a check.

4. Open the device log at http://127.0.0.1:8000/preview/device-log. It lists every request, newest first, marks failures in red and links to the picture of each frame served.

### Simulate the Tesserae firmware

The server also answers the open source Tesserae firmware (`docs/TESSERAE.md`). `--tesserae` makes the simulator behave like that firmware for one wake: the probe and discover while it has no token, then the frame request, the download and the status post. It checks every answer against `docs/TESSERAE.md` and writes the downloaded frame as a picture with the palette codes of their firmware, so a wrong translation shows as wrong colours. It keeps its token, device id and ETag in `server/storage/app/private/simulator/tesserae.json`, apart from the state of the default mode.

```
php artisan simulate-device --tesserae                         # one wake against APP_URL
php artisan simulate-device --tesserae http://192.168.1.20:8380 # another server, for example the NAS
php artisan simulate-device --tesserae --wake=button           # a button press
php artisan simulate-device --tesserae --low-battery           # a voltage below the cutoff: 24 hours of sleep
php artisan simulate-device --tesserae --forget                # forget the token, like a new board
php artisan simulate-device --tesserae --mac=aa:bb:cc:00:00:01 # another board
```

A first run stops at "waiting for approval". Approve the device and run it again:

```
php artisan approve-device                     # list the devices and their state
php artisan approve-device seeed_ee02_5eed02   # approve one
```

A wake whose frame is not rendered yet gets a `204` and a sleep of 60 seconds, while the server renders after the answer; the next run paints it. A button press works the same way.

## Configuration

All state lives in one data folder: `config.yaml`, `database.sqlite`, `photos/` and `frames/`. The environment variable `FAMILIEFRAME_DATA_PATH` points to it (`/data` in the container). Without it, the app uses `server/storage/app/data`.

`php artisan prepare-data-disk` creates what is missing: the folders, the database, the tables and a `config.yaml` copied from `server/resources/config.example.yaml` (`deploy/config.example.yaml` is the same file). It never changes what exists, so it is safe to run again.

`config.yaml` holds the timezone, the schedule, the battery thresholds and how many weeks device data is kept. The example explains every key. The app reads the file at the start of every request and every command, so a change applies without a restart. An unknown key or a wrong value is an error: the app then keeps the last valid version (`config.last-valid.yaml`) and shows the error in red on every preview page. The preview index also shows the version, the data folder, the active schedule and the last device request.

`php artisan prune-data-disk` runs every night at 03:30 in the timezone of `config.yaml`. It deletes device frames, device log rows and unused dithered photos older than `storage.keep_weeks` (4 weeks). `--dry-run` lists what it would delete. The preview renders of the scenarios stay.
