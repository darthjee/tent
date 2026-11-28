# Documentation

Make the harness discoverable, and keep the dev services from being mistaken for a defect.

- **`docs/agents/dev-app.md`**
  - Under `## Testing`, add `### End-to-end harness (production image)` covering:
    - what it proves: L1 and L2 each independently;
    - the five-row matrix;
    - how to run it: `make harness ARCH=<host arch>` locally, `make ci-harness` after `make ci-verify-tent`;
    - that it needs only Docker, publishes no port, and never touches the developer's stack;
    - how to read a failure;
    - the recorded mutation-check procedure from step 06.
  - Under `## CI (CircleCI)`, mention the "End-to-end harness" step of `verify-tent-linux`.
  - Under `## Docker Compose services`, mention the `harness` profile and that the services are hidden from a bare `docker compose up`.
- **`docs/agents/architecture.md`**: in the paragraph "Development and production differ on purpose" (the image section), add that the harness relies on this divergence. Its `dev_tent-base` services run with `display_errors` on deliberately, as the negative control and to show the guard working alone. Link the dev-app section.
- **`docs/agents/folder-structure.md`**: add a `harness/` row to the *Project Root* table, and a `## harness/` section listing `run.sh` and `configuration/`, owned by the `harness` agent and kept out of every image build context.
- **`AGENTS.md`**: add `make harness` to the command list, if it has one (see step 04).

Write in English, matching the tone of the surrounding sections. Keep it short: link the issue for the full rationale instead of copying it.

## Files to Change

- `docs/agents/dev-app.md`: harness subsection under Testing, plus CI and Compose mentions.
- `docs/agents/architecture.md`: the divergence paragraph mentions the harness.
- `docs/agents/folder-structure.md`: `harness/` row and section.
- `AGENTS.md`: `make harness` command (if a command list exists).
