#!/bin/sh
# Builds the broker's password file from the ingestor credentials plus the device
# credentials written by `php artisan mqtt:sync-credentials`, then starts the broker.
# A background watcher rebuilds the file and reloads the broker (SIGHUP) whenever the
# device file changes, so new device credentials work without a restart.
set -eu

: "${MQTT_INGESTOR_USERNAME:=ingestor}"
: "${MQTT_INGESTOR_PASSWORD:?MQTT_INGESTOR_PASSWORD must be set}"

# The container runs as the mosquitto user (see docker-compose.yml), so the file is owned by
# the same user that checks and reads it, which Mosquitto 2.1+ requires.
PASSWORD_FILE=/mosquitto/data/passwd
DEVICE_FILE=/mosquitto/devices/devices.passwd

build_password_file() {
    staging="$PASSWORD_FILE.tmp"

    if [ -f "$DEVICE_FILE" ]; then
        cat "$DEVICE_FILE" > "$staging"
    else
        : > "$staging"
    fi

    chmod 0600 "$staging"
    mosquitto_passwd -b "$staging" "$MQTT_INGESTOR_USERNAME" "$MQTT_INGESTOR_PASSWORD"
    mv "$staging" "$PASSWORD_FILE"
}

device_file_checksum() {
    cksum "$DEVICE_FILE" 2>/dev/null || echo missing
}

build_password_file

(
    last_checksum="$(device_file_checksum)"

    while sleep 5; do
        current_checksum="$(device_file_checksum)"

        if [ "$current_checksum" != "$last_checksum" ]; then
            last_checksum="$current_checksum"
            # The broker becomes PID 1 once the entrypoint execs it.
            build_password_file && kill -HUP 1 && echo "init.sh: device credentials reloaded"
        fi
    done
) &

exec /docker-entrypoint.sh "$@"
