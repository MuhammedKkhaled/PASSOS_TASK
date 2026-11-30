# Cold-Chain Telemetry Platform

A multi-tenant platform that ingests temperature readings from cold-chain devices over **MQTT** and an **HTTP batch backfill** endpoint. It stores readings idempotently, raises temperature and silent-device alerts, and delivers those alerts reliably.

The stack is Laravel 12 on PHP 8.5, PostgreSQL 16, Redis 7, Eclipse Mosquitto 2, Laravel Horizon and Telescope, all run with Docker Compose. Tenancy uses stancl/tenancy in single-database mode, and tests use Pest.

> Status: **Phase 0 (bootstrap) complete.** See [`docs/IMPLEMENTATION_PLAN.md`](docs/IMPLEMENTATION_PLAN.md) for the full plan.

## How to run

You need Docker (with the Compose plugin) and `make`.

```bash
make up              # build images, start every service, install deps, migrate and seed
make test            # run the Pest suite inside the app container (real Postgres + Redis)
make logs            # follow the logs of all services
make down            # stop everything
```

| URL / port | What |
|---|---|
| http://localhost:8080 | API (`/api/v1/...`) and the `/up` health check |
| http://localhost:8080/horizon | Queue dashboard (open in `local`, allow-listed emails elsewhere) |
| http://localhost:8080/telescope | Debug dashboard (`local` only) |
| `localhost:1883` | MQTT broker (authentication required) |

If a host port is already taken (for example by a local Postgres, Redis or Mosquitto), set `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_REDIS_PORT` or `FORWARD_MQTT_PORT` in `.env`. Also change the matching `DB_PORT`, `REDIS_PORT` or `MQTT_PORT` there if you run artisan from the host. Containers always talk to each other on the standard ports.

These parts arrive in later phases:
- **Phase 2:** the seeder prints device tokens, admin tokens and MQTT credentials.
- **Phase 4:** `make publish-sample` publishes sample readings over MQTT.

## Decisions & trade-offs

These were agreed before implementation started:

- **Cooldown on event time.** The 10-minute alert cooldown is measured on `recorded_at`, not wall-clock time, so backfilled and out-of-order data gives the same result every time.
- **Globally unique `reading_id`.** A single UNIQUE index plus `INSERT … ON CONFLICT DO NOTHING RETURNING` decides accepted versus duplicate in one round trip. The database is the source of truth for idempotency.
- **Silent devices.** Only devices that have reported at least once can go silent. Newly provisioned devices that have never reported do not alert.
- **Batch responses.** The endpoint returns `200` with a status for each item (`accepted` / `duplicate` / `invalid`) and a summary, not `207 Multi-Status`.
- **PostgreSQL over MySQL** for `RETURNING` and `timestamptz`.
- **Per-device row locks over Redis locks.** A row lock cannot expire in the middle of an evaluation.
- **Horizon in all environments, Telescope only in local.** PHP-FPM and Nginx for now, not FrankenPHP/Octane.

The full write-up of what I learned and the trade-offs is completed in Phase 10.

## What works / what's incomplete

- **Phase 0 (works):**
  - `make up` starts Postgres, Redis (AOF), Mosquitto (authentication and per-device ACL), php-fpm, Nginx, Horizon (one supervisor per queue) and the scheduler. It then migrates and seeds.
  - The `/horizon` and `/telescope` dashboards load locally.
  - `make test` runs Pest against Postgres.
- **Incomplete:** the domain features (Phases 1–8) and the MQTT subscriber service (Phase 4).

## Limitations & next steps

_Completed in Phase 10._

## AI tools & how output was verified

_Completed in Phase 10._

## Time spent

_Completed in Phase 10._

## Scaling note

_Completed in Phase 10, after the bottleneck interview (max 200 words)._
