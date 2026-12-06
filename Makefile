COMPOSE := HOST_UID=$(shell id -u) HOST_GID=$(shell id -g) docker compose
ARTISAN := $(COMPOSE) exec app php artisan

.PHONY: up down build restart logs shell migrate fresh test analyse publish-sample

## Build images, start every service, install dependencies, migrate and seed, then write the broker's device credentials.
up:
	@test -f .env || cp .env.example .env
	$(COMPOSE) up -d --build --wait
	$(COMPOSE) exec app composer install --no-interaction
	@grep -q '^APP_KEY=base64' .env || $(ARTISAN) key:generate --no-interaction
	$(ARTISAN) migrate --seed --force
	$(ARTISAN) mqtt:sync-credentials

down:
	$(COMPOSE) down

build:
	$(COMPOSE) build

restart:
	$(COMPOSE) restart

logs:
	$(COMPOSE) logs -f --tail=100

shell:
	$(COMPOSE) exec app bash

migrate:
	$(ARTISAN) migrate --force

## Drop every table, re-run all migrations and seeders, and refresh the broker's device credentials.
fresh:
	$(ARTISAN) migrate:fresh --seed --force
	$(ARTISAN) mqtt:sync-credentials

## Run the test suite inside the app container, against real Postgres and Redis.
test:
	$(ARTISAN) config:clear --ansi
	$(ARTISAN) test $(ARGS)

## Static analysis (Larastan, level 6, see phpstan.neon).
analyse:
	$(COMPOSE) exec app vendor/bin/phpstan analyse --memory-limit=1G

## Publish sample MQTT readings as a device, e.g. ARGS="--count=3 --above --duplicate".
publish-sample:
	$(ARTISAN) mqtt:publish-sample $(ARGS)
