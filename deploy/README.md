# Deploy familieframe on the Synology

## Short version

For someone who already runs containers on the NAS. The rest of this file explains each step.

```
docker login ghcr.io                      # user: GitHub name, password: a token with only read:packages
mkdir -p familieframe && cd familieframe  # copy docker-compose.yml and .env.example (as .env) here
echo "base64:$(openssl rand -base64 32)"  # paste as APP_KEY in .env
# set PUID, PGID and FAMILIEFRAME_PORT in .env
docker compose pull && docker compose up -d
```

Then open `http://<nas-address>:<port>/preview` and read the status block. From the Mac, in `server/`:

```
php artisan simulate-device http://<nas-address>:<port>/api/frame --forget
php artisan simulate-device http://<nas-address>:<port>/api/frame --wake=button
```

The second command prints how long a render on request takes. The firmware waits at most 60 seconds.

Update with `docker compose pull && docker compose up -d`. Back up the `data` folder. Never forward the port on the router, because the pages have no login.

## Long version

This guide puts the familieframe server on the Synology DS920+. You work over SSH with `docker compose`. Where Container Manager does a step differently, the guide says so.

The server runs as three containers from `docker-compose.yml`:

* `ink-web`: the Laravel app on FrankenPHP. It serves the preview pages and the device endpoint `GET /api/frame`, and renders a frame on request.
* `ink-scheduler`: the same image. It runs `php artisan schedule:work`, which renders the frame of every slot 5 minutes ahead and cleans up old frames once a day.
* `chrome`: headless Chrome. `ink-web` and `ink-scheduler` ask it to render the frame pages, and Chrome loads those pages from `ink-web`. Chrome is not reachable from outside the compose project.

The `ink-` prefix keeps the names apart from other services when you paste these services into a larger compose file. Keep the names as they are: `CHROME_APP_URL` (`http://ink-web:8080`) and `depends_on` use them.

All state lives in one data folder: `config.yaml`, `database.sqlite`, `photos/` and `frames/`. The containers hold nothing else that matters, so you can remove and recreate them at any time.

## Keep it on the home network

The preview pages and the device endpoint have no login, by design. So:

* Never forward the port on the router.
* Do not put it behind the reverse proxy of DSM (Login Portal) with access from outside, and do not publish it through QuickConnect.
* If the DSM firewall is on, allow the port only from the local subnet.

## What you need

* SSH access to the NAS with an administrator account (Control Panel, Terminal and SNMP, Enable SSH service).
* Container Manager installed. It brings `docker` and `docker compose`. On a Synology every `docker` command needs `sudo`.
* A GitHub account with access to `rubenvanassche/ink`. The repository is private, so its image is private too, and the NAS needs a token to pull it.
* The NAS clock on NTP (Control Panel, Regional Options, Time). The schedule depends on the clock.

## 1. Create the folder

Log in to the NAS and create a folder for the project with a data folder inside:

```
ssh admin@nas.local
sudo mkdir -p /volume1/docker/familieframe/data
```

Find the user id and group id that will own the data folder. Use your own account (or a dedicated user you create in DSM for this):

```
id
```

The output looks like `uid=1026(admin) gid=100(users) ...`. Write down both numbers, and give that user the data folder:

```
sudo chown -R 1026:100 /volume1/docker/familieframe/data
```

The containers run as this user, not as root. Wrong ownership of the data folder is the most likely reason the server does not start (see Troubleshooting).

## 2. Copy the two files

From the repository on your Mac, copy the compose file and the example settings:

```
scp -O deploy/docker-compose.yml deploy/.env.example admin@nas.local:/volume1/docker/familieframe/
```

The `-O` flag makes `scp` use the old protocol, which works without the SFTP service of DSM.

On the NAS, turn the example into the real settings file:

```
cd /volume1/docker/familieframe
cp .env.example .env
```

## 3. Log in to the container registry

Create a token on GitHub: Settings, Developer settings, Personal access tokens, Tokens (classic), Generate new token (classic). Tick only `read:packages`. Pick an expiry date and write it in your calendar, because the NAS cannot pull updates once the token expires. Fine grained tokens do not work with the container registry.

Log in on the NAS. The login is stored for root, because `docker` runs with `sudo`:

```
echo "<token>" | sudo docker login ghcr.io -u rubenvanassche --password-stdin
```

## 4. Fill in `.env`

Generate the app key once and keep it:

```
sudo docker run --rm ghcr.io/rubenvanassche/ink:latest php artisan key:generate --show
```

Open `.env` (for example with `vi .env`) and set:

* `APP_KEY`: the key from the command above, including `base64:`.
* `FAMILIEFRAME_PORT`: the port on the NAS. The default is 8380. Check that it is free: `sudo netstat -tlnp | grep :8380` prints nothing when it is.
* `PUID` and `PGID`: the two numbers from step 1.
* `FAMILIEFRAME_DATA`: leave `./data`, or point it to another folder.
* `FAMILIEFRAME_TAG`: leave `latest`, or set a commit hash to pin a build.
* `HOME_ASSISTANT_URL`: the address of Home Assistant as the containers reach it, for example `http://192.168.1.10:8123`. The calendars come from there.
* `HOME_ASSISTANT_TOKEN`: a long lived access token. Make it in Home Assistant on your profile page, under Security, "Long-lived access tokens". Home Assistant shows it once.
* `ICLOUD_1_USERNAME` and `ICLOUD_1_APP_PASSWORD`: the Apple ID and an app-specific password of the iCloud account whose contacts hold the birthdays. Make the password at account.apple.com, under Sign-In and Security, "App-Specific Passwords". Leave both empty to take the birthdays from `config.yaml` only.
* `ICLOUD_2_USERNAME` and `ICLOUD_2_APP_PASSWORD`: a second account (for example of your partner), the same way. Each account is read on its own: when one fails, the other still counts, and the preview index shows which one fails and why. For a third account, add `ICLOUD_3_USERNAME` and `ICLOUD_3_APP_PASSWORD` to `.env` and to the `environment` list in `docker-compose.yml` (up to 9).

Warning: an app-specific password gives full access to that iCloud account: mail, calendars and contacts, including changing and deleting them. Apple has no way to limit it to reading contacts. The server only reads, and only sends the password to Apple's contacts servers, but treat the password like the account password. When it leaks, revoke it at account.apple.com; the preview index then shows that iCloud refused it.

Which contacts count is set in `config.yaml` under `contacts:` (the names of two lists in Contacts). The server reads them every night at 04:00; `sudo docker compose exec ink-web php artisan sync-contacts` reads them now.

Secrets go in `.env`, never in `config.yaml`. `APP_KEY`, `HOME_ASSISTANT_TOKEN` and the `ICLOUD_..._APP_PASSWORD` values are the secrets. The links of the photo albums are the one exception: they go in `config.yaml` (step 6f), so treat that file as private too. Keep `.env` readable for you only: `chmod 600 .env`.

## 5. Start

```
sudo docker compose pull
sudo docker compose up -d
sudo docker compose ps
```

`ink-web` first prepares the data folder: it creates the folders and the database, runs the migrations and writes an example `config.yaml` when none exists. Then it starts the web server. `ink-scheduler` waits until `ink-web` is healthy, which takes up to a minute on the first start. `docker compose ps` shows `ink-web` as `healthy` when it is ready.

**Container Manager:** go to Project, Create, pick `/docker/familieframe` as the path and choose "Use existing docker-compose.yml". Container Manager reads the `.env` file in the same folder. The registry login still has to happen over SSH (step 3), unless you add `ghcr.io` with your token under Registry, Settings.

## 6. Check the server

Open `http://<nas-address>:<port>/preview` in a browser on the home network. The Status block at the top shows:

* the version, the commit the image was built from, with its build date,
* the data folder (`/data` inside the container) and whether `config.yaml` is valid,
* the schedule in the configured timezone,
* the number of stored device frames and the last device request.

Open a frame page from the list. It renders through the Chrome container, which proves that Chrome can reach `ink-web`.

## 6b. Connect the calendars

List the calendar entities of Home Assistant:

```
sudo docker compose exec ink-web php artisan list-home-assistant-calendars
```

Copy the entities you want into `calendars:` in `data/config.yaml`, each with the label for the legend and an ink (`black`, `blue`, `red`, `green` or `yellow`), in the order of the legend. Then refresh once by hand instead of waiting up to 15 minutes:

```
sudo docker compose exec ink-web php artisan refresh-calendars
```

The Calendars block on the preview index shows the stored events per calendar, the last successful refresh and the last error. When Home Assistant is down, the frame keeps the events of the last good refresh. The time travel page (`/preview/time-travel`) shows the frame for any date and hour.

## 6c. Connect the weather

The weather comes from Home Assistant too: the KMI integration (`irm_kmi`, from HACS) for the forecast, the rain radar, the warnings and the pollen, and the Met.no integration for the UV index. List what your Home Assistant offers:

```
sudo docker compose exec ink-web php artisan inspect-home-assistant-weather
```

It prints the location and time zone of Home Assistant, a table of the weather, warning, pollen, UV, rain, air quality, sun and moon entities with the integration that made each one, and the forecasts. It writes every raw answer to a file under `storage/app/home-assistant/` inside the container (not on the data disk), and never prints the token. Then fill in `data/config.yaml`:

* `location`: the latitude and longitude of the house, for sunrise, sunset and daylight. Home Assistant shows them in Settings, System, General.
* `weather.entity` and `weather.rain_entity`: the weather entity of `irm_kmi`.
* `weather.warning_entity`: the warning binary sensor of `irm_kmi`.
* `weather.uv_entity`: the weather entity of Met.no.
* `weather.pollen`: the pollen sensors of `irm_kmi` you care about, each with its plant (`els`, `es`, `berk`, `gras`, `hazelaar`, `bijvoet`, `eik`).
* `weather.air_quality_entity`: the air quality index sensor of the OpenWeatherMap integration in mode `air_pollution` (its state is 1 for good to 5 for very poor), with `weather.air_quality_scale: openweathermap`. The Lucht widget appears from index 4.
* `weather.gust_entity`: the wind gust sensor of the OpenWeatherMap integration in mode `current`. OpenWeatherMap often reports no gust (the state is then `unknown`); the Wind widget then has no gust line.
* `widgets`: when each widget appears. The example lists the defaults.

The server asks Home Assistant before each device render, at most once in five minutes. The Weather block on the preview index shows the last answer, the parts that failed and the last error. When Home Assistant is down, the frame keeps the last weather for three hours, then shows dashes for the temperature. The bands page (`/preview/bands`) shows how the band chooses its widgets.

## 6d. Connect the shopping list and the garbage

List the to-do lists, the garbage collection entities and the notify services of Home Assistant:

```sh
sudo docker compose exec ink-web php artisan inspect-home-assistant-household
```

It counts the items of every list (add `-v` to see them), shows the garbage calendars and sensors with the coming collections, and lists the notify services. It only reads, and writes the raw answers under `storage/app/home-assistant/` inside the container. Then fill in `data/config.yaml`:

* `groceries.entity`: the to-do entity of the Bring! list. `groceries.minimum` and `groceries.maximum` set from how many to how many open items Boodschappen appears (1 and 15 by default).
* `garbage.entity`: the garbage calendar, for example the one of the afvalbeheer integration with RecycleApp. `garbage.ignore` lists waste types that never show (such as the bins that go out every week), `garbage.names` gives a type of Home Assistant another name on the frame.

Edit `data/config.yaml` to your needs. The app reads it again on every request and every command, so no restart is needed. That holds for the scheduler too: `schedule:work` starts every scheduled command as a new process, and a changed interval was picked up within a minute in the local test. When the file has an error, every preview page shows a red banner with the error, and the server keeps the last valid version (`config.last-valid.yaml` next to it).

## 6e. Notifications (optional, off by default)

You can skip this step. Notifications are off until `notifications.service` is set, and the example `config.yaml` leaves that line commented out. Without it the server never sends anything.

When you want them, the server sends a notification through Home Assistant when the device has not called in for three hours of the schedule's hours, and when the battery falls below `battery.widget_below_mv`. Each comes again only after the problem was gone. Nothing is sent outside the schedule's hours. To switch them on, set `notifications.service` in `data/config.yaml` to the notify service of your phone, for example `notify.mobile_app_<phone>` (`inspect-home-assistant-household` lists them), and send one test:

```sh
sudo docker compose exec ink-web php artisan send-test-notification
```

The scheduler checks every five minutes. The Notifications block on the preview index shows what holds now and when the last notification went out. Only the NAS should set the service. Leave it out on a development machine, so a simulated device never notifies anyone.

## 6f. Connect the photo albums

The photos at the top of the frame come from iCloud shared albums. Until an album is set, the frame shows the sample photos.

1. In the Photos app, open the shared album, tap the people icon and turn on "Public Website". Anyone with the link can then see every photo of the album, without an Apple ID.
2. Tap "Share Link" (or "Copy Link"). The link looks like `https://photos.icloud.com/shared/album/` followed by a code.
3. Put it in `data/config.yaml`, one line per album:

```yaml
photos:
  albums:
    - https://photos.icloud.com/shared/album/<code of the album>
```

4. Sync once by hand instead of waiting for the night:

```sh
sudo docker compose exec ink-web php artisan sync-photos
```

It prints a line per photo it downloads and a summary per album. After that `ink-scheduler` syncs every night at 04:30. The Photos block on the preview index shows each album by name with its photos, the last sync and the last error; it never shows the link. Photos removed from an album disappear at the next sync. To stop using an album, remove its line; its photos are deleted at the next sync that reads every other album. Keep the link out of chats, issues and repositories.

After the sync it searches the faces in the new photos with the face detector in the `chrome` service, so the crop keeps the faces in view. Nothing leaves the NAS for this. To search every photo again (for example after an update that changes the detector), run:

```sh
sudo docker compose exec ink-web php artisan detect-faces --all
```

Open `/preview/photos` to see every photo with its faces, its crop, why a photo is skipped, and the "Never show this photo" button.

## 7. Run the simulator from the Mac

From the repository on your Mac:

```
cd server
php artisan simulate-device http://<nas-address>:<port>/api/frame --forget
php artisan simulate-device http://<nas-address>:<port>/api/frame
php artisan simulate-device http://<nas-address>:<port>/api/frame --wake=button
```

The first run gets `200` with 960,000 bytes, the second a `304` (same frame, nothing to paint), the third a new frame. The simulator exits with a failure when the answer breaks the contract.

## 8. Measure a render on request

A frame rendered ahead of time is served at once. A frame rendered on request (a button press, or a device that comes before the scheduled render) makes the device wait. The firmware waits at most 60 seconds for the answer (`HTTP_RESPONSE_TIMEOUT_MS` in `firmware/src/frame/config.h`), so measure this time on the NAS.

A button press always renders, so it measures the worst case. Run it a few times from the Mac:

```
php artisan simulate-device http://<nas-address>:<port>/api/frame --wake=button
```

Read the time on the line `Answered 200 after 12.34 s.` A button press picks another photo each time, and a photo is dithered in full the first time it is used, so the first presses are the slowest. Note the highest number. On the development Mac a render takes about 4 to 7 seconds.

You can also time the render alone, without the network, on the NAS:

```
time sudo docker compose exec ink-web php artisan render-device-frame next --fresh
```

The device log on the preview (`/preview/device-log`) marks every frame that was rendered on request.

## Update

```
cd /volume1/docker/familieframe
sudo docker compose pull
sudo docker compose up -d
sudo docker image prune -f
```

`up -d` recreates the containers whose image changed. `ink-web` runs the new migrations before it starts. When the services live in a larger compose file next to other services, name them, so only these three are pulled and recreated: `sudo docker compose pull ink-web ink-scheduler chrome` and `sudo docker compose up -d ink-web ink-scheduler chrome`. Copy `docker-compose.yml` again first when it changed in the repository.

To go back to an earlier build, set `FAMILIEFRAME_TAG` in `.env` to its commit hash and run `up -d` again. A migration is not undone that way, so restore the backup of the data folder when a new migration was the problem.

## Logs

```
sudo docker compose logs -f ink-web
sudo docker compose logs -f ink-scheduler
sudo docker compose logs --since 1h chrome
```

The app writes its log to the container output, so these commands show everything. Every container keeps at most 3 log files of 10 MB. Container Manager shows the same logs under Container, Details, Log.

## Back up

Back up the data folder. It holds everything: `config.yaml`, the database, the photos and the frames. Hyper Backup on `/docker/familieframe` (which also covers `.env`) is enough. For a consistent copy of the database, stop the two app containers while you copy by hand:

```
sudo docker compose stop ink-web ink-scheduler
sudo tar czf /volume1/backup/familieframe-$(date +%F).tar.gz -C /volume1/docker/familieframe data .env
sudo docker compose start ink-web ink-scheduler
```

The `frames/` folder can be left out, because the server renders missing frames again.

## Resources

* Memory limits: `chrome` 1 GB, `ink-web` 1 GB, `ink-scheduler` 512 MB. Change `mem_limit` in `docker-compose.yml` if `docker stats` shows a container at its limit.
* `ink-web` runs 12 PHP threads. One render keeps 2 to 3 requests busy at once: the request that waits for Chrome, and Chrome loading the page and the photo from `ink-web`.
* Timeouts: the web server lets a response take up to 10 minutes, PHP stops a normal page after 5 minutes, and the device endpoint has no PHP limit. Browsershot waits up to 60 seconds for one Chrome screenshot (`CHROME_TIMEOUT`).

## Time and timezone

The containers run in UTC, and that is correct. The app works out every slot in the timezone of `config.yaml` (`Europe/Brussels` by default), so summer and winter time need nothing. The database stores UTC and the preview shows local time. The daily cleanup runs at 03:30 in the timezone of `config.yaml`. The scheduler checks the local time every minute for it, so `schedule:list` shows it as `* * * * *`. What must be right is the clock of the NAS itself: keep NTP on.

## Troubleshooting

**`ink-web` keeps restarting with "The data folder /data is missing or not writable".** The data folder does not belong to `PUID` and `PGID`. Check with `ls -ln /volume1/docker/familieframe` and fix it with `sudo chown -R <PUID>:<PGID> /volume1/docker/familieframe/data`. A folder created in File Station can also carry Synology ACLs that block the container user. Then give the user full control in File Station (Properties, Permission), or create the folder over SSH as in step 1.

**`ink-scheduler` does not start.** It waits until `ink-web` is healthy. Look at `sudo docker compose logs ink-web` first.

**Frames fail with a `503` and the log says "Failed to connect to remote browser instance".** `ink-web` cannot reach Chrome. Check that the `chrome` container runs (`sudo docker compose ps`) and see its log. If Chrome was stopped for using too much memory, `docker inspect familieframe-chrome-1 --format '{{.State.OOMKilled}}'` prints `true`; raise its `mem_limit`.

**Frames fail and the log mentions a timeout on a page of `http://ink-web:8080`.** Chrome cannot load the page from `ink-web`. Both must be in the same compose project and on the same network (with this compose file the containers are named `familieframe-ink-web-1` and `familieframe-chrome-1`), and `CHROME_APP_URL` must stay `http://ink-web:8080`.

**`up` fails with "port is already allocated".** Another container or DSM uses the port. Pick another `FAMILIEFRAME_PORT` in `.env` and run `sudo docker compose up -d` again.

**`pull` fails with "denied" or "unauthorized".** The token expired or lacks `read:packages`. Create a new token and log in again (step 3).

**A frame shows the wrong hour, or renders an hour off.** Check the NAS clock (`date -u` over SSH must show the real UTC time) and the `timezone` in `config.yaml`. Do not set `TZ` on the containers: the app does not need it.

**The frame shows dashes for the temperature.** The frame has had no weather for three hours. The Weather block on the preview index shows the last error; check `weather.entity` with `inspect-home-assistant-weather`. After an update of `irm_kmi` that renamed its entities, run the command again and copy the new names.

**The preview shows a `config.yaml` error.** The server keeps the last valid version until you fix the file. The error message names the key.
