#!/bin/sh
# Creates/updates the ingestor credentials in the password file, then starts the broker.
set -eu

: "${MQTT_INGESTOR_USERNAME:=ingestor}"
: "${MQTT_INGESTOR_PASSWORD:?MQTT_INGESTOR_PASSWORD must be set}"

# The container runs as the mosquitto user (see docker-compose.yml), so the file is owned by
# the same user that checks and reads it, which Mosquitto 2.1+ requires.
PASSWORD_FILE=/mosquitto/data/passwd

touch "$PASSWORD_FILE"
chmod 0600 "$PASSWORD_FILE"
mosquitto_passwd -b "$PASSWORD_FILE" "$MQTT_INGESTOR_USERNAME" "$MQTT_INGESTOR_PASSWORD"

exec /docker-entrypoint.sh "$@"
