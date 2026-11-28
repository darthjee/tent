# Ownership-checked sentinel release

Make the end-of-refresh removal conditional on the sentinel still belonging to the run that wrote it.

**Token plumbing**

- `writeSentinel(string $sentinel): ?int` — writes `(string) $now` (format unchanged) and returns `$now` when `FileUtils::writeAtomically()` returns `true`, `null` otherwise.
- `triggerRefresh()` passes the returned token into `scheduleRefresh($request, $hit, $sentinel, $token)`.
- `scheduleRefresh()` captures, besides `$refresher` and `$sentinel`: `$token`, `$uri = $request->requestPath()` and `$startedAt = $this->now()`. Its `finally` calls a new instance helper instead of `self::removeSentinel($sentinel)`, e.g. `$this->releaseSentinel($sentinel, $token, $uri, $startedAt)` (an instance closure; `storedTimestamp()` stays an instance method). The `finally` still runs when `BackgroundRefresher::run()` throws.

**`releaseSentinel(string $sentinel, ?int $token, string $uri, int $startedAt): void`**

| Condition | Action | Log |
|---|---|---|
| `$token === null` (write failed) | remove nothing | `Logger::debug('[stale] - refresh sentinel could not be written, leaving any sentinel in place — uri: <uri>')` |
| `storedTimestamp($sentinel) === $token` | `removeSentinel($sentinel)` (existing plain unlink) | none |
| stored timestamp is a different integer | keep | `Logger::warn('[stale] - refresh outlived its sentinel, which was taken over; leaving it in place — uri: <uri>, elapsed: <now - startedAt>, sentinelTtlSeconds: <ttl>')` |
| `storedTimestamp()` null and `!file_exists($sentinel)` | nothing to remove | `Logger::debug('[stale] - refresh sentinel already removed — uri: <uri>')` |
| `storedTimestamp()` null and the path exists (directory, FIFO, corrupt/non-numeric content) | keep | `Logger::debug('[stale] - refresh sentinel unreadable, leaving it in place — uri: <uri>')` |

Exact `debug` wording is up to the implementer; keep the `[stale] - ` prefix and `uri:` field, and never log raw sentinel content. The `warn` wording above is the one documented in step 04 — keep them identical. Ownership must be read through `storedTimestamp()` (its `is_file()` guard keeps FIFOs from being opened).

Tests (in `CacheStalenessMiddlewareSentinelTest`, or a new `CacheStalenessMiddlewareReleaseTest` sharing its fixtures), using a **deferring scheduler** (queues tasks; the test runs them explicitly) and the injectable clock:

- Sequence: request A schedules (clock `t`) → clock advanced past the TTL → request B takes over (sentinel now holds B's later timestamp) → A's task runs: B's sentinel is still on disk, exactly one `warn` matching the message above with `elapsed` and `sentinelTtlSeconds` → request C (clock still within B's TTL) schedules nothing.
- Baseline: no takeover → A's task removes its own sentinel, logs nothing at `warn`/`debug` from the release.
- `sentinelTtlSeconds: 0`: no takeover; A removes its own sentinel.
- Release states, each asserting file state and log level: owned → removed, no log; different timestamp → kept, `warn`; missing → no error, `debug`; directory / FIFO / non-numeric content → kept, `debug` (extend `testFifoSentinelIsNeverRead` to the release path: the FIFO is never opened); `null` token → kept, `debug`, no `warn`.
- Refresher throwing (HTTP client mock throws): owned sentinel still removed; foreign sentinel still kept.
- Failed write: with the existing directory-sentinel fixture (`testAbandonedDirectorySentinelStillSchedulesTheRefresh`), `writeSentinel()` returns `null`, the refresh is still scheduled, and its release removes nothing.

## Files to Change
- `source/source/lib/middlewares/CacheStalenessMiddleware.php` — `writeSentinel()` return value, `triggerRefresh()`/`scheduleRefresh()` plumbing, new `releaseSentinel()`, closure captures.
- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php` (and/or a new `CacheStalenessMiddlewareReleaseTest.php` in the same folder) — the tests above.
