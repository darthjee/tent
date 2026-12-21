# Testing

## Backend — PHPUnit

Tests live in `dev/api/tests/unit/`, mirroring the source structure:

```
tests/
  unit/
    lib/
      api_dev/
        endpoints/    ← HealthCheckEndpointTest, ListPersonsEndpointTest, CreatePersonEndpointTest
        models/       ← MissingResponseTest, RequestTest, Person/*
      mysql/          ← ConnectionTest, MigrationTest, ModelConnectionTest, ...
  support/
    database_initializer.php
    models/MockRequest.php
    tests_loader.php
```

Run all dev API tests:

```bash
docker compose run --rm api_dev composer tests
```

Unit tests only (no DB required):

```bash
docker compose run --rm api_dev composer tests:unit
```

## Frontend — Jasmine

Specs live in `dev/frontend/spec/`, mirroring the source structure. The test runner is Jasmine, instrumented with nyc for coverage.

```
spec/
  clients/
    PersonClient/
      PersonClientList_spec.js
      PersonClientCreate_spec.js
  example_spec.js
```

HTTP calls are stubbed with Jasmine spies on `global.fetch` — no real network required.

Run:

```bash
docker compose run --rm frontend_dev npm test
```
