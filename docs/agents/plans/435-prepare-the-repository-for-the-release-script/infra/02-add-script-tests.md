# Add the script tests and Compose service

Add `scripts/tests/release_test.sh` as the entry point only: it sources the parts in `scripts/tests/release/`, runs every scenario and exits non-zero if any fails. Put the fixture, the assertions and the `bump_version.sh` scenarios in separate files, so later issues only add to them. Do not add the `gh` and `sleep` stubs yet.

The fixture copies `scripts/` and the four files the bump writes into a temporary directory, with its own `HOME`, and never writes to the checkout. Building the local bare `origin` can wait for the issue that needs it.

Scenarios:

- explicit version writes every value;
- no argument increments the patch;
- a missing file, and a missing pattern, write nothing and are named;
- several failures are all named in one run;
- a second run with the same version succeeds.

Assertions must record failure explicitly: `set -e` is ignored inside a function or subshell called from an `if`.

Add the `scripts_tests` service to `docker-compose.yml`: image `darthjee/dev_tent-base:0.1.0`, the repository mounted read-only and used as `working_dir`, `network_mode: none`, no `depends_on`, no `env_file`, command `bash scripts/tests/release_test.sh`.

Relies on: [testing-and-repo-changes.md](../../../specs/release-script/testing-and-repo-changes.md#testing)

## Files to Change
- `scripts/tests/release_test.sh` — new entry point.
- `scripts/tests/release/` — new fixture, assertions and bump scenarios.
- `docker-compose.yml` — new `scripts_tests` service.
