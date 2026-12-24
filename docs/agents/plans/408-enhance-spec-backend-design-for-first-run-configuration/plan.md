# Plan: Enhance spec: backend design for first-run configuration

Issue: [408-enhance-spec-backend-design-for-first-run-configuration.md](../../issues/408-enhance-spec-backend-design-for-first-run-configuration.md)

## Overview

Rewrite `backend-design.md`, in place in the first-run-configuration spec hub, from its one-line-per-section stubs into the concrete, implementable design already settled in the issue's `## Decisions` section: lock detection/backfill, the JSON storage format and loader, the two setup API endpoints, the no-auth access model, and the atomic-write/concurrency mechanism.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

Spec revision: `sha256:8e49569fcb6e8775869c9bad8d07a4f6bfc73260bad22f2b9fc4f344b67557cc`

The spec wins on technical detail; the issue on scope.

See [tent.md](tent.md) for the full plan.
