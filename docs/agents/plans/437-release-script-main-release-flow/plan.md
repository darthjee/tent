# Plan: Release script: main release flow

Issue: [437-release-script-main-release-flow.md](../../issues/437-release-script-main-release-flow.md)

## Overview
Add `scripts/release.sh`, which takes a ready `main` to a pushed tag, on top of the CI waits already in `scripts/release/`, with stubbed scenarios.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`
The spec wins on technical detail; the issue on scope.

See [infra.md](infra.md) for the full plan.
