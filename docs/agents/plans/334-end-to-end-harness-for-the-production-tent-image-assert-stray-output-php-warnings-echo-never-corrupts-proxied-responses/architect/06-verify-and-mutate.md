# End-to-end run and mutation checks

Run only after infra's commit is on the branch. This is the real verification of the issue: a harness that cannot fail is not evidence.

1. **Green run.** `.claude/scripts/check_harness.sh` (or `make harness ARCH=<host arch>`) passes. Every matrix row and request prints its `PASS` lines. Then run it a second time while `make dev-up` is running in another terminal: both must pass, and `tent_app` / `tent_httpbin` must still be up afterwards (isolation and scoped teardown).
2. **Isolation.** `docker compose config --services` (no profile) lists no harness service, and after a run `docker ps -a --filter name=tent-harness` is empty.
3. **Mutation: L1 regression.** Temporarily mount a `conf.d` drop-in setting `display_errors = On` into `tent_harness_off` (e.g. an extra volume in a local, uncommitted Compose override). The harness must exit non-zero on `tent_harness_off`, because warning text now appears in the body.
4. **Mutation: vacuous negative control.** Temporarily set `TENT_HARNESS_EMIT: ""` on `tent_harness_dev_off`. The harness must exit non-zero on the negative control.
5. **Mutation: L2 regression (optional, recommended).** Temporarily set `TENT_OUTPUT_GUARD: "off"` on `tent_harness_dev_guard`. The harness must exit non-zero.
6. **Missing image.** `make ci-harness VERSION=0.0.0` exits non-zero with the "run `make ci-verify-tent` first" message and pulls nothing.
7. Revert every mutation. Record the procedure (steps 3–6) in the dev-app doc section from step 05, and the observed outcomes in the PR description.

If any check does not behave as described, fix `harness/run.sh` (or report the Compose mismatch back to infra) before opening the PR.

## Files to Change

- None committed beyond steps 01–05; the mutations are local and reverted. `docs/agents/dev-app.md` gains the recorded procedure if step 05 has not already added it.
