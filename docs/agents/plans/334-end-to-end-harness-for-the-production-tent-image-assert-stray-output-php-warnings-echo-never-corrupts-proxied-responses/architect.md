# Architect Plan: End-to-end harness for the production tent image: assert stray output (PHP warnings, `echo`) never corrupts proxied responses

Main plan: [plan.md](plan.md)

## Shared contracts

You rely on infra producing exactly the Compose services, profile, links, environment values and Makefile targets in [plan.md § Shared contracts](plan.md#shared-contracts). You produce `harness/run.sh`, `harness/configuration/`, the CircleCI step, the `harness` agent and the docs. `run.sh` must address the services only by the contract's names, always through `docker compose -p <unique> --profile harness`, and must read `TENT_HARNESS_VERSION` / `TENT_HARNESS_ARCH` / `TENT_HARNESS_READY_TIMEOUT` as specified there.

Why you, not `harness`: the `harness` agent is created in this issue (step 04), so it cannot be dispatched yet. Steps 01–02 are a one-time bootstrap of a folder the new agent will own from then on.

## Steps

- [01 — Harness configuration and smoke middleware](architect/01-harness-configuration.md)
- [02 — Orchestrator `harness/run.sh`](architect/02-run-sh.md)
- [03 — CircleCI step in `verify`](architect/03-circleci-step.md)
- [04 — Bootstrap the `harness` agent](architect/04-harness-agent.md)
- [05 — Documentation](architect/05-docs.md)
- [06 — End-to-end run and mutation checks](architect/06-verify-and-mutate.md)

## CI Checks

- `.circleci/config.yml`: `circleci config validate` if the CLI is available; otherwise check the YAML by eye against the existing `when` usage in the `verify` job.
- `harness/`: `make harness ARCH=<host arch>` (wraps `ci-verify-tent` + `ci-harness`); `.claude/scripts/check_harness.sh` once step 04 has added it.
- The CI job that will run it: `verify-tent-linux` (step "End-to-end harness").

## Notes

- Step 06 needs infra's Compose services and Makefile targets. When specialists are dispatched in parallel, run step 06 only after infra's commit is on the branch (during review), not inside your own first pass.
- `run_checks.sh architect` finds no `check_architect.sh`, so nothing runs the harness automatically for you. Step 06 is the real verification and must not be skipped.
- No change to `source/`, `dev/` or `dockerfiles/`. The harness must stay outside the build contexts `source` and `tent-assets=dockerfiles/tent` (issue, *Security*).
