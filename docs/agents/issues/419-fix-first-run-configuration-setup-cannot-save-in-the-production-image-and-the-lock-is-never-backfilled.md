# Issue: Fix first-run configuration: setup cannot save in the production image, and the lock is never backfilled

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Validating #410 found two bugs in what #415 and #416 delivered (checked at `7a1237e`).

**Implements:** [backend-design.md](docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md)

## Problem

### 1. The setup wizard cannot save in the production image

- `COPY source/ /var/www/html/` in `dockerfiles/tent/Dockerfile` has no `--chown`, so `configuration/` is owned by `root` while Apache runs as `app`.
- On a fresh container, `POST /api/setup/configure` returns `409 {"error": "already_configured"}` while `GET /api/setup/status` still returns `{"configured": false}`.
- After `chown app:app configuration` inside the container, the same request returns `200`.
- `SetupConfigureRequestHandler` treats every `fopen` failure as a lost race, so an unwritable mounted volume shows the same misleading message.

### 2. The lock marker is never backfilled for existing installs

- `ConfigurationLock` is only used by the two setup handlers, which are not registered when `configure.php` exists, so the backfill never runs.
- In a container with `configure.php` present, a request created no `.configured` file.
- After removing `configure.php`, status returned `{"configured": false}`, reopening the unauthenticated setup. The #406 epic set out to prevent this.

A third defect was found while refining this issue: `SetupConfigureRequestHandler` ignores the return value of `FileUtils::writeAtomically()`, so a failed `configuration.json` write still answers `200` and leaves the lock claimed.

## Expected Behavior

- A fresh container of the production image can complete setup.
- A write failure is reported as an error distinct from `already_configured`, and leaves setup open for a retry.
- As `backend-design.md` specifies, the lock is checked on every request and an existing install gets the marker with `method: "backfill"`.
- Once the marker exists, setup stays closed, even if the configuration files are later removed.

## Solution

### Production image

- Change the ownership of `/var/www/html/configuration/` (that directory only) to `app` in `dockerfiles/tent/Dockerfile`, after `COPY source/`. The rest of the code stays owned by `root`, so the web user cannot rewrite it.
- Do not rely on `COPY --chown` to change the owner of an already existing directory; verify the ownership in the built image.
- Rejected: `COPY --chown=app:app source/` (makes all code writable) and a root entrypoint that fixes mounted volumes (the image runs as `app`).

### Write errors (`SetupConfigureRequestHandler`)

- Claiming the marker fails and the marker exists: `409 {"error": "already_configured"}`.
- Claiming the marker fails and the marker does not exist: `500 {"error": "configuration_not_writable"}`.
- Writing `configuration.json` fails: remove the claimed marker and answer the same `500`.
- Finalizing the marker body fails after `configuration.json` was written: still `200`, since the marker's presence alone is authoritative.
- The wizard needs no change: it already shows the `error` value inline and keeps Submit enabled.

### Lock on every request (`index.php`)

- Call `ConfigurationLock::isConfigured()` in the bootstrap, before the configuration branches.
- Branches: `configure.php` exists, load it; else `configuration.json` exists, load it; else if not configured, register the setup rules; else register nothing.
- Marker present with no configuration file: every request gets the normal `404`, the setup routes are not registered, and a warning is logged saying that deleting `.configured` reopens setup. This matches the "safe, needs an operator" stance of the crash-mid-write case in `backend-design.md`.
- A failed backfill write never fails the request. It is retried on the next request and logged at `debug` level only, so read-only mounts do not flood the logs.

### Documentation

- `DOCKERHUB_DESCRIPTION.md`: to use the wizard, a mounted `configuration/` must be writable by UID 1000; to run setup again, delete `.configured` along with the configuration file.
- `backend-design.md`: record the `500 configuration_not_writable` error and the "marker without configuration" behavior.
- `.gitignore`: ignore `.configured` in `docker_volumes/configuration/`, `harness/configuration/` and `source/source/configuration/` (also `configuration.json` in the latter), since backfill now writes into mounted directories.

## Scope

Out of scope:

- Backfilling the marker from a `configuration.json` without one. The spec limits backfill to the legacy `configure.php`.
- Reporting writability in `GET /api/setup/status`.
- Changing how an empty `configure.php` is handled.
- Authentication for the setup window.

## Backward Compatibility

- Existing installs keep serving their rules, including with read-only or unwritable mounts.
- Behavior change: removing `configure.php` no longer reopens setup; `.configured` must be deleted too.

## Testing

- Unit: unwritable configuration directory gives `500`, not `409` (use a nonexistent directory, which also fails when tests run as root); failed `configuration.json` write releases the marker (for example, with a directory at that path).
- Integration (`SetupConfigurationTest`): a first request to a legacy install writes the marker with `method: "backfill"`; after removing `configure.php`, the setup routes answer `404`.
- Harness: add a production-image service with no configuration mount that checks status is `false`, `POST /api/setup/configure` returns `200`, a submitted proxy rule then works and the setup routes are gone.

## Performance and Security

- A configured install pays one extra `file_exists()` per request.
- `configuration/` becomes writable by the web user, which the setup wizard requires by design.

## Acceptance criteria

- A check against the built production image completes `POST /api/setup/configure` on a fresh container.
- An unwritable configuration directory does not produce `already_configured`.
- A failed configuration write returns an error and leaves setup open.
- A first request to an existing install writes the marker, and removing `configure.php` afterwards does not reopen setup.
- An install whose configuration directory is not writable keeps serving requests.
