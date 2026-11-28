# Infra Plan: End-to-end harness for the production tent image: assert stray output (PHP warnings, `echo`) never corrupts proxied responses

Main plan: [plan.md](plan.md)

## Shared contracts

You produce the Compose services and Makefile targets listed in [plan.md § Shared contracts](plan.md#shared-contracts). Follow the service table, environment values, volumes, links and anchors **exactly**: `harness/run.sh` (written by architect in parallel) addresses the services by these names and relies on the profile, the missing `container_name`, and the `httpbin` link alias.

## Implementation Steps

### Step 1 — Pin httpbin and curl, add the harness services to `docker-compose.yml`

1. Resolve the digests:
   - `kennethreitz/httpbin`: run `docker buildx imagetools inspect kennethreitz/httpbin:latest` and take the top-level **repository/index digest** (`Digest:`), not a platform-specific manifest digest. This keeps `tent_httpbin` on exactly the image `latest` gives today (amd64-only; Apple-silicon hosts keep emulating it).
   - `curlimages/curl`: pick the current stable release tag and take its index digest the same way.
2. Add the `x-httpbin-image: &httpbin_image kennethreitz/httpbin@sha256:<digest>` extension field at the top level. Change `tent_httpbin`'s `image` to `*httpbin_image`, leaving its `env_file`, `container_name` and `ports` unchanged. A YAML merge of `tent_httpbin` cannot drop those keys, which is why the image goes through an extension field.
3. Add the `x-harness-prod` and `x-harness-dev` extension anchors and the seven services from the contract table (`harness_httpbin`, `tent_harness`, `tent_harness_log`, `tent_harness_off`, `tent_harness_dev_off`, `tent_harness_dev_guard`, `harness_client`), all under `profiles: [harness]`, with no `container_name`, `ports` or `env_file`. Write `environment` as a mapping and quote `"off"`, `"log"` and `"warning,echo"`: unquoted, the comma would split a flow-sequence item and `off` may be read as a boolean.
4. Keep the harness services in their own commented block (e.g. `# Harness (profile: harness), see harness/run.sh`), after the existing services.
5. Validate: `docker compose config -q`, then `docker compose --profile harness config -q`. Confirm that `docker compose config --services` (no profile) does **not** list any harness service.

### Step 2 — Add the `harness` and `ci-harness` Makefile targets

- `ci-harness`: `TENT_HARNESS_VERSION=$(VERSION) TENT_HARNESS_ARCH=$(ARCH) ./harness/run.sh`.
- `harness`: `make ci-verify-tent VERSION=$(VERSION) ARCH=$(ARCH)` then `make ci-harness VERSION=$(VERSION) ARCH=$(ARCH)`. This is the local convenience: build the verify tag, then run the harness against it. On an Apple-silicon host the developer passes `ARCH=arm64`.
- Add both to `.PHONY`. Do not change any existing target.
- The Makefile is the single source of the version. `docker-compose.yml` uses the literal fallback `unset` (`${TENT_HARNESS_VERSION:-unset}`, `${TENT_HARNESS_ARCH:-unset}`), so `scripts/bump_version.sh`, which only rewrites the Makefile's `VERSION`, never needs to touch Compose. Do not use `${VAR:?…}`: Compose interpolates the whole file, so it would break every existing `docker compose` command when the variable is unset.

## Files to Change

- `docker-compose.yml`: `x-httpbin-image`, `x-harness-prod`, `x-harness-dev` anchors; `tent_httpbin` pinned via the anchor; seven harness services under `profiles: [harness]`.
- `Makefile`: `harness` and `ci-harness` targets, `.PHONY`.

## CI Checks

- `docker-compose.yml`, `Makefile`: `.claude/scripts/check_infra.sh` (`make build`).
- `docker compose config -q` and `docker compose --profile harness config -q` must both succeed.

## Notes

- `harness/run.sh` does not exist on your side until architect commits it, so `make ci-harness` cannot be exercised by you in isolation. Validating the Compose config is enough. Architect runs the full harness once both halves are in.
- `darthjee/dev_tent` is **not** used by the harness: it is not published and no CI job builds it. Use the published `darthjee/dev_tent-base:0.1.0`.
- Do not touch `source/`, `dev/`, `docs/`, `harness/` or `.circleci/`.
