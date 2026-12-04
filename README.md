# familieframe

A family display on a 13.3 inch E Ink Spectra 6 panel (1200 by 1600 pixels, six inks). A Laravel server renders each frame with Chrome, converts it to the six inks and serves it to the device. The device wakes, fetches the frame, paints it and sleeps.

## Layout

* `server/`: the Laravel application (rendering, preview pages, later the device endpoint and the schedule).
* `firmware/`: the PlatformIO project for the device.
* `design/`: the original design, reference only. Never edit it.
* `docs/`: the brief, the architecture (`docs/ARCHITECTURE.md`) and the plan (`docs/PLAN.md`).
* `docker-compose.yml`: a headless Chrome container for local development.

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

   Results are stored in `server/storage/app/frames/`. A scenario render has `screen.png`, `interface.png`, `frame.bin` (the 960,000 byte frame for the device), `ink.png` (measured ink colours), `ink-adapted.png` (the same, scaled so the white ink is screen white), `ink-adapted-reduced.png` and `render.json`. An option choice only gets the files the options page shows (`ink-adapted.png` and `ink-adapted-reduced.png`), so it skips the screen render.

   Dithered photos are cached in `server/storage/app/frames/photo-cache/`. The cache key covers the photo contents, the size, the palette and dither settings in `config/inks.php` and the dither code, so a change to any of them renders the photo again. `--fresh` keeps this cache. Delete the folder to force a new dither.

5. Run the tests (they need neither Chrome nor the running app):

   ```
   cd server
   vendor/bin/pest
   ```

Stop Chrome with `docker compose down`.
