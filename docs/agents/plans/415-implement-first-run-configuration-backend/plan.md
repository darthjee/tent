# Plan: Implement first-run configuration: backend

Issue: [415-implement-first-run-configuration-backend.md](../issues/415-implement-first-run-configuration-backend.md)

## Overview

Backend half of Tent's first-run configuration flow: lock detection with backward-compat backfill, a safe declarative configuration format with its loader, two setup-only API endpoints, and the atomic-write/concurrency contract that arbitrates concurrent first-run submissions.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

See [tent.md](tent.md) for the full plan.
