COMPOSE := HOST_UID=$(shell id -u) HOST_GID=$(shell id -g) docker compose
ARTISAN := $(COMPOSE) exec app php artisan

.PHONY: up down build restart logs shell migrate fresh test publish-sample

## Build images, start every service, install dependencies, then migrate and seed.
up:
	@test -f .env || cp .env.example .env
	$(COMPOSE) up -d --build --wait
	$(COMPOSE) exec app composer install --no-interaction
	@grep -q '^APP_KEY=base64' .env || $(ARTISAN) key:generate --no-interaction
	$(ARTISAN) migrate --seed --force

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

## Drop every table and re-run all migrations and seeders.
fresh:
	$(ARTISAN) migrate:fresh --seed --force

## Run the test suite inside the app container, against real Postgres and Redis.
test:
	$(ARTISAN) config:clear --ansi
	$(ARTISAN) test $(ARGS)

## Publish sample MQTT readings (the command is added in Phase 4).
publish-sample:
	$(ARTISAN) mqtt:publish-sample $(ARGS)
