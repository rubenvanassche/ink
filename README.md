# familieframe

A family display on a 13.3 inch E Ink Spectra 6 panel (1200 by 1600 pixels, six inks). A Laravel server renders each frame with Chrome, converts it to the six inks and serves it to the device. The device runs the open source Tesserae firmware: it wakes, fetches the frame, paints it and sleeps. Our own firmware and device contract live on in the git tag `before-simplification`.

## Layout

* `server/`: the Laravel application (rendering, preview pages, the device API and the schedule).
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

3. Open the preview at http://127.0.0.1:8000/preview. It has four pages: the status of every source, time travel (the frame of any moment, rendered when you open it), the photos and the device log. Keep the browser zoom at 100%, because scaling makes dithered pictures look darker than they are.

4. Render a scenario from the command line (this also needs Chrome and the running app):

   ```
   php artisan tinker --execute="app(App\Frame\Actions\RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', fresh: true);"
   ```

   Results are stored in `server/storage/app/data/frames/`. A scenario render has `screen.png`, `interface.png`, `frame.bin` (the 960,000 byte frame for the device), `ink.png` (measured ink colours), `ink-adapted.png` (the same, scaled so the white ink is screen white) and `render.json`.

   Dithered photos are cached in `server/storage/app/data/frames/photo-cache/`. The cache key covers the photo contents, the size, the palette and dither settings in `config/inks.php` and the dither code, so a change to any of them renders the photo again. `fresh: true` keeps this cache. Delete the folder to force a new dither.

5. Run the tests (they need neither Chrome nor the running app):

   ```
   cd server
   vendor/bin/pest
   ```

Stop Chrome with `docker compose down`.

## Run the device API locally

The device speaks the API of the Tesserae firmware. `docs/TESSERAE.md` describes it, and `docs/ARCHITECTURE.md` section 5 the schedule. Chrome and the app must run as described above, because frames are rendered through Chrome.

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
   php artisan render-device-frame                # the next slot, only when it starts within 5 minutes
   php artisan render-device-frame --next         # the next slot, however far away
   php artisan render-device-frame --next --fresh # render again, even when the frame exists
   ```

   Without the scheduler the API still works: a missing frame gets a `204`, renders after the answer, and the device collects it a minute later.

   Device frames are stored in `server/storage/app/data/frames/device/<day>/<time>/` (`frame.bin`, `ink-adapted.png`, `render.json`).

3. Walk through one wake of the device with the curl lines of `docs/TESSERAE.md` section 12 (`SERVER=http://127.0.0.1:8000`).

4. Open the device log at http://127.0.0.1:8000/preview/device-log. It lists every request, newest first, with a link to the picture of each frame served.

5. To check the inks on the panel, `php artisan show-ink-bars` writes six equal bars as the frame of the next slot.

## Configuration

All state lives in one data folder: `config.yaml`, `database.sqlite`, `photos/` and `frames/`. The environment variable `FAMILIEFRAME_DATA_PATH` points to it (`/data` in the container). Without it, the app uses `server/storage/app/data`.

`php artisan prepare-data-disk` creates what is missing: the folders, the database, the tables and a `config.yaml` copied from `server/resources/config.example.yaml`. It never changes what exists, so it is safe to run again.

`config.yaml` holds the family settings: the timezone, the schedule, the calendars, the birthdays, the Home Assistant entities, the photo albums and the date cards. The example explains every key. The app reads the file at the start of every request and every command, so a change applies without a restart. A wrong value is an error: the app then keeps the last valid version (`config.last-valid.yaml`) and shows the error in red on every preview page. An unknown key is ignored and listed on the preview pages. The preview index also shows the version, the data folder, the active schedule and the last device request.

Every night at 03:30 (Brussels time) `php artisan prune-data-disk` deletes device frames and unused dithered photos older than 4 weeks (`keep_weeks` in `config/frame.php`), and `php artisan model:prune` the device log rows of that age. The preview renders of the scenarios stay.
