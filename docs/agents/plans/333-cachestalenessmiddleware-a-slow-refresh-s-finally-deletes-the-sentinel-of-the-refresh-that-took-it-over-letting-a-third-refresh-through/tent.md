# Tent Plan: CacheStalenessMiddleware: a slow refresh's finally deletes the sentinel of the refresh that took it over, letting a third refresh through

Main plan: [plan.md](plan.md)

## Steps

- [01 — Injectable clock](tent/01-injectable-clock.md)
- [02 — Ownership-checked sentinel release](tent/02-ownership-checked-release.md)
- [03 — Reword the takeover warn](tent/03-reword-takeover-warn.md)
- [04 — Documentation](tent/04-documentation.md)

## CI Checks
- `source`: `docker compose run --rm tent_tests composer tests:unit` (CI job: `composer coverage` in `.circleci/config.yml`)
- `source`: `docker compose run --rm tent_tests composer lint` (CI job: `checks`)

## Notes
- Everything lives in `source/` plus `docs/guides/tent/middlewares.md`, which the `tent` agent already owns for this middleware (precedent: #306, #331). `docs/creating-middlewares.md:348` ("best effort, not a lock: the same entry may be refreshed more than once at a time") stays true and needs no change, so `product-dev-extending` has no work.
- Docs go in a separate commit from code and tests.
- The ownership token is the integer the sentinel already holds; never change `writeSentinel()`'s content format (`(string) $now`), and keep `storedTimestamp()`'s `is_file()` guard (FIFOs must never be opened, especially inside the `finally`).
- Logs carry only the request path and integers — never raw sentinel bytes.
- Tests: reuse `CapturingLoggerInstance`, `leaveSentinel()`, `invokePrivate()` and the FIFO/directory fixtures from `CacheStalenessMiddlewareSentinelTest`; set `Logger::setInstance(new NullLoggerInstance())` in `setUp()` and restore `new LoggerInstance()` in `tearDown()` in any new test class.
- The check-then-unlink window and a backwards clock step remain accepted (best-effort debounce); mention the latter in the class docblock.
