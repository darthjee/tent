# Bootstrap the `harness` agent

Create the specialist that owns `harness/` from now on (issue, *Ownership*).

**`.claude/agents/harness.md`**: same shape as `.claude/agents/infra.md` and the other agents.

- Frontmatter: `name: harness`, `tools: Read, Edit, Write, Bash`, and a `description` that makes it selectable, e.g. "Tent end-to-end harness specialist. Use for any task involving harness/, the end-to-end harness, or runtime verification of the production image."
- **Your scope:** you own `harness/` (`run.sh`, `configuration/`). Do NOT touch `source/`, `dev/`, `dockerfiles/` or `docs/`. Never move harness code into an image build context (`source/`, `dockerfiles/tent/`).
- **Hand-offs:** the harness-profile services in `docker-compose.yml` and the `harness` / `ci-harness` Makefile targets belong to `infra`; the CircleCI step and docs belong to `architect`. Name the contract (service names, env vars, targets), with a link to the docs section from step 05.
- **Stack:** Bash, Docker Compose v2, curl (via `harness_client`), PHP (the smoke middleware only).
- **Commands:** `make harness ARCH=<host arch>`, `make ci-harness`, and `.claude/scripts/check_harness.sh`.
- **Conventions:**
  - every Compose call uses `-p <unique> --profile harness`;
  - no published ports, `container_name`, `env_file` or Docker socket;
  - expected payloads are fetched live, never hardcoded;
  - no fixed sleeps;
  - `SmokeOutputMiddleware` breaks the output contract on purpose;
  - assertions are the specification, and each change keeps every matrix row able to fail.

**`.claude/scripts/check_harness.sh`**: follow `check_infra.sh` (`#!/usr/bin/env bash`, `set -euo pipefail`, `set -x`).

- Map `uname -m` to the host arch: `x86_64` → `amd64`; `arm64` / `aarch64` → `arm64`.
- Run `make harness ARCH=<host arch>`.
- Mode `0755`.

**`AGENTS.md` / agent roster:** if the repository lists its agents anywhere besides `.claude/agents/` (e.g. `AGENTS.md`, `docs/agents/`), add `harness` there, worded like its neighbours.

## Files to Change

- `.claude/agents/harness.md`: new specialist definition.
- `.claude/scripts/check_harness.sh`: new check script.
- `AGENTS.md`: only if it lists agents or commands (add the `harness` agent / `make harness`).
