# Backend design: first-run configuration flow

Outline for the backend half of the first-run configuration epic (#406). Refined by the backend-design enhancement issue (#408).

## Lock detection and backward-compat backfill

One-line summary: check an explicit lock marker first; if absent, fall back to detecting an existing `configure.php` and backfill the marker automatically for pre-existing installs.

## Path correctness

One-line summary: lock detection and the marker key off the in-container `source/configuration/` path (relative to `source/source/index.php`'s `$configFile`), never a Docker-volume assumption.

## Configuration storage format and loader

One-line summary: the setup endpoint writes a safe declarative format (JSON/YAML), never generated PHP; a loader turns it into the equivalent `Configuration::add(...)` calls at request time.

## Setup API endpoints

One-line summary: one endpoint to submit the initial configuration, one to check whether Tent is already configured.

## Access model

One-line summary: no authentication before the lock — "first to arrive configures it" — the same pattern as WordPress/Grafana's initial setup.

## Atomic write and concurrency

One-line summary: the configuration write and the lock-marker write are write-to-temp-then-rename and mutually exclusive, so only the first of two racing submissions succeeds.
