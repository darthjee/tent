# First-Run Configuration

A Tent install with no configuration serves a setup wizard, which submits the rules to a setup API. Once configuration is saved, a lock closes the setup for good. The backend lives in `source/source/`, the wizard in `frontend/`.

## Backend

### Lock detection and backfill

`Tent\Service\ConfigurationLock` decides on every request whether Tent is configured. All its files live in `source/source/configuration/` (`__DIR__ . '/configuration'` in `index.php`; `docker_volumes/configuration/` is only the dev Compose mount for it). It checks, in order:

1. **Lock marker** `configuration/.configured` exists: configured. Its presence alone is authoritative, and its content is never parsed.
2. **Backfill**: no marker, but `configuration/configure.php` exists and is non-empty (a legacy install). Tent is configured and the marker is written. The file is not executed for this check.
3. **Neither**: unconfigured.

The marker is a small JSON document kept for observability:

```json
{"configuredAt": "2024-01-01T12:00:00+00:00", "method": "setup-wizard"}
```

`method` is `setup-wizard` when written by the setup endpoint and `backfill` when written by step 2.

A failed backfill write (e.g. a read-only configuration mount) never fails the request: the install still counts as configured, the write is retried on the next request and the failure is logged at `debug` level.

Which configuration is loaded, and which rules are registered, follows the branch order in [Request Lifecycle](request-lifecycle.md#entry-point-lifecycle-sourcesourceindexphp).

### `configuration.json` and its loader

The setup endpoint never generates PHP from submitted data. It writes `configuration/configuration.json`:

```json
{"rules": [ { "handler": {}, "matchers": [], "middlewares": [] } ]}
```

Each entry of `rules` is the params array `Tent\Configuration::buildRule()` accepts (`handler`, `matchers`, `middlewares`, `name`, including the `class` key for custom handlers and middlewares). See [Routing](routing.md) for that shape. Middlewares are selected by `class`, not `type`.

`Tent\Service\ConfigurationLoader::loadFromFile()` decodes the file and calls `buildRule()` once per entry. It throws `Tent\Exceptions\InvalidConfigurationException` when the content is not an object with a `rules` array or an entry is not an object, and `FileNotFoundException` when the path is not a file.

`configure.php`, when present, takes precedence and `configuration.json` is ignored.

### Setup API

The two endpoints are ordinary rules with a `class` handler. They are registered only while Tent is unconfigured, so they never collide with a proxied route and disappear once setup completes.

| Endpoint | Handler | Response |
|----------|---------|----------|
| `GET /api/setup/status` | `SetupStatusRequestHandler` | `200 {"configured": <bool>}`, recomputed on every call |
| `POST /api/setup/configure` | `SetupConfigureRequestHandler` | `200 {"configured": true}` on success |

Errors of `POST /api/setup/configure`:

| Status | `error` | Meaning |
|--------|---------|---------|
| `400` | `invalid_configuration` | The body is not `{"rules": [...]}`, or a rule's `handler` has no `type` or `class`. No `details`. |
| `400` | `invalid_configuration` | A rule cannot be built. `details` holds one `{"rule": <zero-based index>, "message": <string>}` per failing rule. |
| `409` | `already_configured` | Another submission claimed the lock first. `configuration.json` is not touched. |
| `500` | `configuration_not_writable` | The marker or `configuration.json` cannot be written. Setup stays open. |

Once a previous submission has completed, the routes are no longer registered and a later one gets `404`.

Validation runs before the lock is claimed. After the body shape check, `Tent\Service\RuleBuildValidator` builds every rule's handler, middlewares and matchers without registering them. Only `InvalidArgumentException` messages are exposed; any other error is logged and reported as `rule could not be built`. The server accepts an empty `rules` array; only the wizard forbids it.

### Access model

> **Warning:** until setup completes, both endpoints require no authentication. Whoever reaches the instance first configures it, including which hosts it proxies to. Do not expose an unconfigured instance to untrusted networks: Tent adds no network-level protection of its own.

### Atomic write and concurrency

The race is decided by claiming the lock marker, not by writing the configuration:

1. The body and its rules are validated.
2. `fopen($lockMarkerPath, 'x')` creates the marker atomically (`O_CREAT|O_EXCL`). If it fails and the marker exists, the answer is `409`; if the marker does not exist, `500`.
3. The winner writes `configuration.json` through a temporary file and `rename()`. If that fails, the marker is removed and the answer is `500`.
4. The marker's JSON body is written. A failure here is ignored.

The configuration directory must be writable by the user running Tent (`app`, uid 1000, in the production image, which gives it ownership of that directory only). A volume mounted there needs the same access.

**Crash mid-write**: if the process dies after claiming the lock and before writing `configuration.json`, the marker exists with no configuration. Tent then registers no rule, answers `404` to everything and logs a `warn` line. It never serves a partial configuration, and does not recover by itself.

**Reopening setup**: delete `configuration/.configured`, along with `configuration.json` and `configure.php` if present. A remaining `configuration.json` is still loaded instead of the setup rules, and a remaining non-empty `configure.php` recreates the marker.

End-to-end coverage against the production image is described in the [harness's First-run setup](../dev-app/end-to-end-harness.md#first-run-setup).

> Folded from spec `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` by #411.

## Frontend

### Stack and location

`frontend/` is a production application, separate from the `dev/frontend/` sample app, and owned by the `frontend` agent. It uses Vite, React 19, Bootstrap 5 and `@tanstack/react-query`. It has no router: the flow is driven by component state.

### Serving the built assets

The build output, `frontend/dist/`, is served from `source/source/static/setup/`:

- in the production image, a Docker build stage builds the wizard and copies it there;
- in development, the `frontend_setup_build` Compose service builds it on `docker compose up`, and `frontend/dist/` is bind-mounted there.

It is served by `static` rules registered with the setup API, after its two rules so that `/api/setup/*` matches first:

1. `GET` with an `exact` matcher on `/`, with `Tent\Middlewares\SetPathMiddleware` rewriting to `/index.html` (`StaticFileHandler` has no directory index).
2. `GET` with a `begins_with` matcher on `/`, for the other assets.

### When the wizard shows

On load the app requests `GET /api/setup/status` once, with no polling, refetch or retry:

- `{"configured": false}`: the wizard is shown;
- `{"configured": true}`, or still loading: the page stays empty;
- failed request: an "Unable to reach Tent" alert is shown.

### Screens

**Add rule.** The operator builds one rule at a time; added rules are listed and can be edited or removed. A rule has:

- a handler: `proxy` (with a `host`) or `static` (with a `location`);
- matchers: method, URI and match type (`exact`, `begins_with` or `ends_with`);
- optional built-in middlewares, each with its own fields: `FileCacheMiddleware`, `CacheStalenessMiddleware`, `CacheCleanupMiddleware`, `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FilterQueryParamsMiddleware` and `RedirectMiddleware`.

Custom classes are not offered. An operator who needs one finishes the wizard without it and edits `configuration.json` by hand.

**Form validation.** A rule cannot be added or saved without a handler value, at least one matcher, and a method and URI in each matcher, nor while a middleware field is invalid: a required field left blank, or a number which is not a non-negative integer. `select` fields are real selects defaulting to their first option. Built middlewares carry their full `class` name, and blank optional fields are omitted.

**Review.** Shows the resulting rules as JSON, with a warn-only, per-rule analysis which flags structural problems without changing the rules or blocking submission. Submit is disabled with zero rules.

### Submission

All screens write into one in-memory object shaped like `{"rules": [...]}`, sent in a single `POST /api/setup/configure`. Nothing is stored in `localStorage`, `sessionStorage` or on the server before that, so a refresh restarts the wizard.

A failed submission is shown inline on the review screen. Each `details` entry of a `400` is listed as `Rule #<n>: <message>`, numbered from one.

A `409`, or a `404` (the winning request already completed and the setup routes are gone), leads to a terminal "Tent has already been configured" screen with no retry.

### Testing

Jasmine specs live in `frontend/spec/`. They exercise the plain JavaScript modules (the client, rule builder, rule analysis and view helpers); JSX components are not rendered.

The two halves share a testing contract: `frontend/spec/fixtures/wizard_rules.json` and `source/tests/fixtures/setup/wizard_rules.json` must stay identical. The frontend specs check what the wizard builds against it and the PHP tests check that the backend loads it. The `wizard_fixture_check` CI job enforces the equality; `frontend_test` and `frontend_checks` run the specs and the lint.

> Folded from spec `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` by #411.
