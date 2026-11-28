# Issue: CacheStalenessMiddleware: a slow refresh's finally deletes the sentinel of the refresh that took it over, letting a third refresh through

## Description

`CacheStalenessMiddleware` debounces background refreshes with a `<meta>.refreshing` sentinel file. `triggerRefresh()` writes it (`FileUtils::writeAtomically($sentinel, (string) time())`) and the scheduled task removes it unconditionally in a `finally` block once `BackgroundRefresher::run()` returns.

#331 makes the sentinel expire: a sentinel older than `sentinel_ttl_seconds` (default: a fixed 60s, twice the refresh client's 30s curl timeout) is treated as abandoned, overwritten and a new refresh is scheduled (takeover). This issue builds on #331 (and on #311, PR #332, for the `processResponse()` → `refreshWhenStale()` → `triggerRefresh(ProcessingRequest, CacheHit)` flow).

### Context

- Spun off from #331 (sentinel expiry), where this race was deferred as out of scope.
- Related: #311 / PR #332.
- Affected: `Tent\Middlewares\CacheStalenessMiddleware` — `triggerRefresh()`, `scheduleRefresh()`, `writeSentinel()`, `removeSentinel()`.

## Problem

A refresh that is slow but alive — not crashed — can outlive the TTL:

1. Refresh A writes the sentinel and starts a slow upstream call.
2. The TTL elapses; request B sees the sentinel as abandoned, overwrites it and schedules refresh B.
3. Refresh A finishes; its `finally` calls `removeSentinel()` unconditionally and deletes **B's** sentinel while B is still in flight.
4. Request C finds no sentinel and schedules refresh C.

The result is redundant upstream calls, not incorrect data (every refresh writes the same entry idempotently), but it degrades the debounce precisely for slow upstreams — the case where extra load hurts the most — and grows if the TTL is configured below the real refresh duration.

## Expected Behavior

- A refresh removes the debounce sentinel when it finishes **only if the sentinel is still the one it wrote**; a sentinel written by a refresh that took it over is left in place.
- A slow-but-alive refresh outliving `sentinel_ttl_seconds` therefore causes at most **one** redundant refresh per TTL period (refresh B); a third request (C) is debounced.
- A refresh that finds its sentinel taken over logs a `warn` naming the elapsed time and the TTL, so operators can see the TTL is too low; the takeover-side warn no longer claims the previous refresh crashed.
- No change to the sentinel format, configuration keys, or the public `build()` / `processResponse()` API.

## Solution

Make the `finally` removal conditional on the sentinel still belonging to the run that wrote it, using the sentinel's existing content — the bare Unix timestamp — as the ownership token (no format change; see Edge cases for why it is unique across a takeover):

- `writeSentinel()` returns the `int` timestamp it wrote, or `null` when `FileUtils::writeAtomically()` fails.
- `triggerRefresh()` carries the token into `scheduleRefresh()`, whose scheduled closure captures it together with the request path and the schedule start time (for logging).
- At `finally`, the run owns the sentinel iff `storedTimestamp($sentinel) === $token`; the existing helper already trims, `ctype_digit()`-checks and caps the read at `SENTINEL_READ_LIMIT`. When it returns `null`, a `file_exists()` check distinguishes "missing" from "unreadable" for logging.
- Only an owned sentinel is unlinked (the existing plain unlink); a `null` token removes nothing. The check-then-unlink window is accepted (best-effort debounce).
- Implementation detail left to planning: `removeSentinel()` is `static` while `storedTimestamp()` is an instance method — either the closure calls an instance helper (e.g. `releaseSentinel($sentinel, $token, …)`) or `storedTimestamp()` becomes static.

#### Alternatives considered

- **`<time>:<random>` token** — rejected: changes the sentinel format #331 keeps, requires widening the `ctype_digit()` parser and a dual-format compatibility path, for a uniqueness the bare timestamp already provides across a takeover.
- **Inode + mtime comparison** — rejected: needs an extra `stat` after writing, cannot be faked in unit tests, and is unreliable on overlayfs/NFS/some Docker volume setups.
- **Rename-based claim** (rename the sentinel to a run-specific name before unlinking) — rejected: while renamed away the sentinel is absent, letting request C through (the very bug), and renaming it back can clobber a newer sentinel.

### Scope

**Guarantee:** with this fix, a slow-but-alive refresh that outlives the TTL causes at most **one** redundant refresh per TTL period (refresh B in the scenario above). Refresh C is prevented; refresh B is the accepted cost of TTL-based takeover.

In scope:

- Ownership check on the `finally` removal: a refresh removes the sentinel only if it is still the one it wrote (the identity mechanism is decided under the alternative solutions).
- The logging described in the Logging section, including the reworded takeover-side warn.
- Updating the class docblock (the "removed when the refresh finishes" wording and the best-effort note) to describe the conditional removal and the slow-refresh takeover.
- An injectable clock (optional constructor argument, see Testing strategy), so the race can be tested deterministically.
- Unit tests for the A → B → A-finally → C sequence and for the three log outcomes.
- User docs: `docs/guides/tent/middlewares.md` — replace the line describing this bug ("A refresh which was taken over also removes the sentinel of its successor…", linking #333) with the new guarantee, document the new end-of-refresh `warn` as a sign the TTL is too low, update the documented takeover log line and add a **Behaviour change** note for its rewording; `docs/creating-middlewares.md` — touch the sentinel paragraph only if needed.

Out of scope:

- Preventing refresh B (one redundant refresh after TTL expiry is accepted).
- Closing the check-then-unlink window atomically: the debounce stays best-effort (unless a rename-based claim is chosen on its own merits).
- Heartbeating / extending the sentinel during a long refresh (the upstream curl call is blocking).
- Changing the TTL default or deriving it from the curl timeout (#331's territory; configurable).
- Races between concurrent stale hits on the initial sentinel write.
- Cancelling or merging overlapping refreshes.

### Logging

Only the `finally` of the refresh that lost its sentinel (refresh A) can tell a crashed refresh from a slow-but-alive one, so it is where the misconfiguration (`sentinel_ttl_seconds` below the real refresh duration) is surfaced. What A's `finally` logs depends on the sentinel's state at that point:

| Sentinel state at A's `finally` | Meaning | Log |
|---|---|---|
| Still A's | Normal path | none (unchanged) |
| Belongs to another run | A was slow, not crashed; the takeover was a false positive | `Logger::warn` |
| Missing | Removed externally / removal race | `Logger::debug` |

- The taken-over case logs a **warn**: it is actionable (raise the TTL) and fires at most once per takeover. Message, in the existing style:
  `[stale] - refresh outlived its sentinel, which was taken over; leaving it in place — uri: <path>, elapsed: <seconds>, sentinelTtlSeconds: <ttl>`
- `elapsed` (seconds since the refresh was scheduled) is included next to the TTL, so operators can see how far to raise it. The scheduled closure therefore also captures the request path and a start time, alongside `$refresher` and `$sentinel`.
- The takeover-side warn in `isRefreshInFlight()` is reworded (in scope) so it no longer asserts a crash it cannot know about, e.g. `[stale] - refresh sentinel expired (refresh crashed or slower than TTL), taking over — uri: <path>, age: <age>, sentinelTtlSeconds: <ttl>`.

### Edge cases

**Timestamp uniqueness across a takeover.** A takeover only happens when the sentinel's age exceeds the TTL, an integer of at least 1 second, so the taker writes `time()` at least TTL + 1 seconds after the run it takes over. The bare `(string) time()` token is therefore strictly greater than, and distinct from, the token it replaces: for this race the existing sentinel format is already a sufficient ownership token, with no format change (see #331). Collisions remain possible only on a backwards clock step between the two writes (accepted; degrades to today's behavior) and between concurrent initial writes (out of scope; behave as today — the first to finish removes it, the other finds it missing).

| # | Case | Handling |
|---|---|---|
| 1 | `writeSentinel()` fails (`FileUtils::writeAtomically()` returns `false`) | `writeSentinel()` returns `null`; the refresh's `finally` removes nothing and does not emit the "taken over" warn (it would be a false alarm) — it logs a `debug` line instead. Any pre-existing sentinel expires through the TTL. |
| 2 | TTL `<= 0` (never expires) | Same code path, no special case: without takeover the sentinel stays the run's own. |
| 3 | Sentinel missing at `finally` | Nothing to remove; `debug` log. |
| 4 | Sentinel unreadable or corrupt at `finally` | Treated as not owned: not removed, `debug` log. It expires through the TTL, so the cost is at most one TTL of lost debounce. |
| 5 | Takeover between the ownership check and the unlink | Accepted (best-effort debounce); requires the TTL to expire within a microsecond-scale window. |
| 6 | Takeover chains (A, B, C all slow) | Each run removes only its own sentinel; only the newest one is removed. |
| 7 | `BackgroundRefresher::run()` throws | The `finally` performs the same ownership check; unchanged. |
| 8 | Cache entry or directory removed mid-refresh | Same as case 3. |
| 9 | Backwards clock step making the taker's timestamp equal the original's | Accepted, degrades to today's behavior; noted in the class docblock. |

### Backward compatibility

- **Sentinel format:** unchanged (bare `(string) time()`); sentinels left on disk by the previous version are read the same way.
- **Configuration:** no new keys; `sentinel_ttl_seconds` / `sentinelTtlSeconds` keep their meaning and default.
- **Public API:** `build()` and `processResponse()` are unchanged; the constructor only gains an optional trailing `?callable $clock = null` argument (additive, defaults to `time(...)`, not exposed by `build()`); every other touched method is `private`, so extensions are unaffected.
- **Rolling deploys / shared cache volume (accepted):** instances still on the old version keep removing the sentinel unconditionally, so the race persists through them until the rollout completes; new instances behave correctly whoever wrote the sentinel.
- **Log message (user-visible):** the takeover warn is reworded, but keeps its `[stale] - ` prefix and its `uri:`, `age:` and `sentinelTtlSeconds:` fields so field-based log parsing keeps working; the documented line in `docs/guides/tent/middlewares.md` is updated and a **Behaviour change** note flags the rewording for anyone matching the exact text. The existing assertion in `CacheStalenessMiddlewareSentinelTest` is updated accordingly.

### Testing strategy

**Injectable clock.** Within a single test, refresh A's and refresh B's tokens would be written in the same second and collide — the uniqueness the TTL provides in production does not hold in a test using the real `time()`. `CacheStalenessMiddleware` therefore gains an optional constructor argument `?callable $clock = null` (default `time(...)`), consistent with the already-injected scheduler and HTTP client. It is used at **all three** `time()` call sites — the entry age (`refreshWhenStale()`), the sentinel age (`isRefreshInFlight()`) and the sentinel write (`writeSentinel()`) — so the clock that dates a sentinel and the one that ages it never disagree. `build()` does not expose it (no new configuration key). Rejected: a protected `now()` overridden by a test subclass (a test-only extension point) and a real `sleep()` with a 1s TTL (slow and flaky).

**Sequence tests** (with a deferring scheduler that queues tasks instead of running them):

- Request A schedules → clock advanced past the TTL → request B takes over → A's task runs: B's sentinel is still on disk, the end-of-refresh `warn` is logged once with `elapsed` and `sentinelTtlSeconds`, and a subsequent request C is debounced (no new refresh scheduled).
- Baseline: with no takeover, A's task removes its own sentinel and logs nothing.
- `sentinel_ttl_seconds: 0`: no takeover; A removes its own sentinel.

**End-of-refresh release** (directly, or through the scheduled task), asserting the file state and the log level:

| Sentinel state | Expected |
|---|---|
| Owned (content equals the token) | Removed, no log |
| A different timestamp | Kept, `warn` |
| Missing | No error, `debug` |
| Unreadable (directory/FIFO fixtures) or corrupt (non-numeric content) | Kept, `debug` |
| `null` token (failed write) | Kept, `debug`, no `warn` |

**Robustness:**

- `BackgroundRefresher::run()` throwing (HTTP client mock throws): the ownership check still runs — an owned sentinel is removed, a foreign one kept.
- A FIFO at the sentinel path is never opened at the end of a refresh (extend `testFifoSentinelIsNeverRead` to the release path): it is treated as unreadable — kept, `debug`.
- `writeSentinel()` failing returns `null` (the existing directory-sentinel fixture of `testAbandonedDirectorySentinelStillSchedulesTheRefresh` makes the write fail).

**Updated tests:**

- `testTakeoverIsLoggedOnceAsAWarning`: new message regex (same `[stale] - ` prefix and fields).
- `CacheStalenessMiddlewareBuildTest`: `build()` uses the default real clock.
- Existing `touch()`-based mtime tests stay valid (the mtime fallback is unchanged).

### Performance & security

**Performance:**

- Added cost per finished refresh: one `is_file()` and a read of at most `SENTINEL_READ_LIMIT` (64) bytes, plus a `file_exists()` only on the null-token / unreadable path. It runs in the scheduled task, after the response is sent, so it adds no client-facing latency.
- Net effect is positive: it removes redundant upstream refreshes for slow upstreams, where extra load hurts the most.

**Security constraints:**

- The ownership check must read through `storedTimestamp()` (which `is_file()`-checks before reading), so a FIFO planted at the sentinel path is never opened — a blocking read in the `finally` would hang a worker. A FIFO is treated as unreadable (kept, `debug`).
- A sentinel that is a symlink to an outside file is only read (bounded) and compared as an integer; an unlink removes the link, never its target, consistent with #322 / #324.
- Logs never include raw sentinel content: only the request path and integers (`elapsed`, `sentinelTtlSeconds`, optionally the parsed stored timestamp).
- No new configuration surface: the clock is constructor-only, not exposed through `build()`.
- No new denial-of-service vector: sentinels are still created only by stale hits, and the change only makes their removal stricter.

## Benefits

- Restores the debounce for slow upstreams — exactly where redundant refreshes hurt the most.
- Surfaces a too-low `sentinel_ttl_seconds` through an actionable log line instead of silent extra load.
- Achieved without a sentinel format change, new configuration, or a breaking API change; the injectable clock also makes the staleness/sentinel timing deterministically testable.
