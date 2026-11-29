# Run the harness and the mutation checks

Prove that the new checks pass on the real image and can fail.

## What to do

1. Run `shellcheck harness/run.sh` (when available) and `php -l harness/configuration/SmokeOutputMiddleware.php`.
2. Run the full harness: `.claude/scripts/check_harness.sh`, or `make harness ARCH=<host arch>`. Every existing check and every new partial-failure check must pass. `check_image_is_clean` must still pass.
3. Run each mutation below as a temporary, uncommitted Compose override (`COMPOSE_FILE=docker-compose.yml:/path/to/mutation.yml make ci-harness ARCH=<arch>`), and confirm it fails with the expected check:

| Mutation (override) | Expected failure |
|---------------------|------------------|
| Remove `flush-exception` from `TENT_HARNESS_FAIL` on `tent_harness` | `tent_harness /__harness/fail/flush-exception status 203` (a proxied `404` received). |
| Remove `stream-exception` from `TENT_HARNESS_FAIL` on `tent_harness_dev_guard` | `tent_harness_dev_guard /__harness/fail/stream-exception status 203`. |
| Mount an `OutputGuard.php` which always answers the 500, even with the headers sent, on `tent_harness` | Assertion `body is exactly what the trigger sent` (the server error body appended). |
| Mount an `OutputGuard.php` which rewords `headers already sent, response left as is` on `tent_harness` | Assertion `guard error line names the error type and file:line`, on `flush-exception`. |
| Mount a `SmokeOutputMiddleware.php` whose `stream-` family skips the unwind (buffer left open) on `tent_harness` | Assertion `body is exactly what the trigger sent` (empty body instead of the partial text). |
| Mount a `SmokeOutputMiddleware.php` whose `stream-` family echoes `MARKER` after the flush on `tent_harness` | Assertion `no marker in body`. |
| Mount a `SmokeOutputMiddleware.php` whose `flush-` family echoes before its head, on `tent_harness_dev_guard` | Assertion `status 203`. |

4. Report to the architect:
   - the mutation rows that failed as expected, with the exact check names, for `docs/agents/dev-app.md`;
   - any kind whose clean-end check had to be relaxed;
   - whether the `flush-` assumption held.

## Files to Change

- None committed: the mutation overrides are temporary and must not be committed.
