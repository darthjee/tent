# Plan: Split docker-compose ports into an opt-in docker-compose.ports.yml

Issue: [400-split-docker-compose-ports-into-an-opt-in-docker-compose-ports-yml.md](../issues/400-split-docker-compose-ports-into-an-opt-in-docker-compose-ports-yml.md)

## Overview
Move all host port publishing out of the base `docker-compose.yml` into a new,
opt-in `docker-compose.ports.yml`, bound to `127.0.0.1`, so `make tests`/
`make dev` never bind a host port while `make dev-up`/`make dev-api` keep
working exactly as today (just localhost-only instead of LAN-wide).

See [infra.md](infra.md) for the full plan.
