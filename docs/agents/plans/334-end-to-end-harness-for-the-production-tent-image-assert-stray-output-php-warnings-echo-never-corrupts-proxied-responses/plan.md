# Plan: End-to-end harness for the production tent image: assert stray output (PHP warnings, `echo`) never corrupts proxied responses

Issue: [334-end-to-end-harness-for-the-production-tent-image-assert-stray-output-php-warnings-echo-never-corrupts-proxied-responses.md](../../issues/334-end-to-end-harness-for-the-production-tent-image-assert-stray-output-php-warnings-echo-never-corrupts-proxied-responses.md)

## Overview

Add a black-box end-to-end harness that runs the production `darthjee/tent` image (the local `-verify-<arch>` tag built by `verify_image()`) in a five-service matrix of image (L1: `display_errors`) × `TENT_OUTPUT_GUARD` mode (L2). It proves that each stray-output defence protects proxied responses on its own, and that turning either off brings the corruption back. `infra` adds the Compose services, the pinned images and the Makefile targets. `architect` writes `harness/` (bootstrapping the new `harness` agent that will own it), the CircleCI step and the documentation, then runs the end-to-end and mutation checks once both halves have landed.

## Agents involved

- [infra](infra.md)
- [architect](architect.md)

`architect` is normally the coordinator and excluded from the split. It is listed here on purpose: the new `harness` specialist that will own `harness/` does not exist yet, so it cannot be dispatched in this issue (`subagent_type` must already exist in `.claude/agents/`). The architect implements `harness/` as a one-time bootstrap and creates `.claude/agents/harness.md` for every later change. The CircleCI step and the docs are architect-owned regardless.

## Shared contracts

### Compose services (`docker-compose.yml`, produced by infra, consumed by `harness/run.sh`)

All harness services carry `profiles: [harness]`, and none sets `container_name`, `ports` or `env_file`.

| Service | Image | `environment` | Volumes |
| --- | --- | --- | --- |
| `harness_httpbin` | `*httpbin_image` (same pinned digest as `tent_httpbin`) | none | none |
| `tent_harness` | `darthjee/tent:${TENT_HARNESS_VERSION:-unset}-verify-${TENT_HARNESS_ARCH:-unset}`, `pull_policy: never` | `LOG_LEVEL: error`, `TENT_HARNESS_EMIT: "warning,echo"` | `./harness/configuration:/var/www/html/configuration/` |
| `tent_harness_log` | same as `tent_harness` | `LOG_LEVEL: debug`, `TENT_OUTPUT_GUARD: "log"`, `TENT_HARNESS_EMIT: "warning,echo"` | same |
| `tent_harness_off` | same as `tent_harness` | `LOG_LEVEL: error`, `TENT_OUTPUT_GUARD: "off"`, `TENT_HARNESS_EMIT: "warning,echo"` | same |
| `tent_harness_dev_off` | `darthjee/dev_tent-base:0.1.0` | `LOG_LEVEL: error`, `TENT_OUTPUT_GUARD: "off"`, `TENT_HARNESS_EMIT: "warning,echo"` | `./source:/home/app/app`, `./harness/configuration:/home/app/app/source/configuration/` |
| `tent_harness_dev_guard` | `darthjee/dev_tent-base:0.1.0` | `LOG_LEVEL: error`, `TENT_HARNESS_EMIT: "warning,echo"` | same as `tent_harness_dev_off` |
| `harness_client` | `curlimages/curl:<tag>@sha256:<digest>` | none | none |

- Every Tent service has `depends_on: [harness_httpbin]` and `links: [harness_httpbin:httpbin]`, so the upstream host is `http://httpbin:80`.
- `harness_client` links `harness_httpbin:httpbin` and each Tent service under its own service name, so URLs are `http://httpbin/...` and `http://<service>/...`.
- YAML anchors: `x-httpbin-image: &httpbin_image`, `x-harness-prod: &harness_prod`, `x-harness-dev: &harness_dev`. Values `off` / `log` and `warning,echo` are quoted.

### Environment variables

- `TENT_HARNESS_VERSION`, `TENT_HARNESS_ARCH`: Compose interpolation for the production tag. Exported by the Makefile from `$(VERSION)` / `$(ARCH)`; `run.sh` refuses to run when either is unset. The Compose fallback is the literal `unset`, deliberately not a real version. `scripts/bump_version.sh` only rewrites the Makefile's `VERSION`, so a real fallback such as `1.3.0` (the issue's snippet) would go stale on the next bump. `darthjee/tent:unset-verify-unset` never exists, so a run outside the Makefile fails loudly at `run.sh`'s `docker image inspect`. A `${VAR:?}` guard is not usable: Compose interpolates the whole file, so it would break `make dev-up` and `make tests` for everyone.
- `TENT_HARNESS_EMIT`: read by `Harness\SmokeOutputMiddleware`, a comma-separated list of `warning` and `echo`.
- `TENT_HARNESS_READY_TIMEOUT`: read by `run.sh`, seconds per readiness poll, default `60`.

### Makefile targets (produced by infra, consumed by CI and `check_harness.sh`)

- `make ci-harness [VERSION=…] [ARCH=…]`: runs `./harness/run.sh` with `TENT_HARNESS_VERSION=$(VERSION)` and `TENT_HARNESS_ARCH=$(ARCH)` in its environment. Expects `darthjee/tent:$(VERSION)-verify-$(ARCH)` to exist locally.
- `make harness [VERSION=…] [ARCH=…]`: `make ci-verify-tent` followed by `make ci-harness` with the same `VERSION` / `ARCH`.

### `harness/run.sh` (produced by architect)

Executable, `#!/usr/bin/env bash`, `set -euo pipefail`. It `cd`s to the repository root itself, so it works from any cwd. It exits `0` only when every assertion passes.
