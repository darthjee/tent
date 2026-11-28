# Injectable clock

Add an optional trailing constructor argument `?callable $clock = null` to `CacheStalenessMiddleware` (stored as `private $clock`, defaulting to `time(...)`; returns an `int` Unix timestamp), documented in the constructor docblock like `$scheduler`. Add a private `now(): int` helper returning `($this->clock)()`.

Replace **all three** `time()` calls with `$this->now()` so the clock that dates a sentinel and the one that ages it never disagree:

- `refreshWhenStale()` — entry age (`time() - $timestamp`, ~`:319`);
- `isRefreshInFlight()` — `sentinelAge($sentinel, time())` (~`:370`);
- `writeSentinel()` — sentinel content (~`:544`).

`build()` does **not** expose the clock (no new attribute / YAML key) and keeps passing nothing, so production always uses the real clock. The class docblock's "time it was written" wording stays valid.

Tests:
- `CacheStalenessMiddlewareBuildTest`: a middleware built via `build()` still writes a sentinel holding the real current time (within a small tolerance), i.e. the default clock is `time()`.
- A middleware constructed with a fixed clock writes exactly that value into the sentinel and computes staleness/sentinel age against it (e.g. entry timestamp `1000`, clock `1400`, `maxAgeSeconds: 300` → stale; sentinel `1000`, clock `1061`, TTL 60 → taken over).
- Existing `touch()`-based mtime tests must keep passing unchanged (mtime fallback untouched).

## Files to Change
- `source/source/lib/middlewares/CacheStalenessMiddleware.php` — `$clock` constructor argument, property, `now()` helper, three call sites.
- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php` — default real clock.
- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php` — fixed-clock cases; let `buildMiddleware()` accept an optional clock (and an optional scheduler) for the following steps.
