#!/bin/sh
# Starts one role of the familieframe image:
#
#   web        prepares the data folder, then serves the app on port 8080 (the default)
#   scheduler  runs the Laravel scheduler (render-device-frame every minute)
#
# Any other command runs as given, for example `php artisan about`.
set -eu

data="${FAMILIEFRAME_DATA_PATH:-/data}"

check_data_folder() {
    if [ -d "$data" ] && [ -w "$data" ]; then
        return
    fi

    echo "The data folder $data is missing or not writable for user $(id -u):$(id -g)." >&2
    echo "Set PUID and PGID in .env to the owner of the data folder on the NAS (see deploy/README.md)." >&2
    ls -ldn "$data" >&2 || true
    exit 1
}

# The config, route, view and event caches are built here and not in the image, because
# they hold values from the environment of this container.
build_caches() {
    php artisan optimize --no-interaction
}

case "${1:-web}" in
    web)
        check_data_folder
        php artisan prepare-data-disk --no-interaction
        build_caches
        exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile
        ;;
    scheduler)
        # The compose file starts the scheduler once the web service is healthy, so the
        # data folder is prepared and migrated by then. Two migrations at once on one
        # SQLite file are not safe.
        check_data_folder
        build_caches
        exec php artisan schedule:work --no-interaction
        ;;
    *)
        exec "$@"
        ;;
esac
