# Documentation

Separate commit from code and tests.

**Class docblock** (`CacheStalenessMiddleware.php`, "Debounce and abandoned refreshes", ~`:37–51`):
- "The sentinel is removed when the refresh finishes" → removed when the refresh finishes **if it still holds the time that refresh wrote**; a sentinel taken over by a later refresh is left to its new owner.
- Describe that an expired sentinel may belong to a crashed **or** a slow refresh, and that a slow refresh outliving the TTL causes at most one redundant refresh per TTL period, logging a warning when it finishes.
- Keep the best-effort note; add that a backwards clock step between two writes can still let a refresh remove its successor's sentinel.
- Document the `$clock` constructor argument (step 01) in the constructor docblock.

**`docs/guides/tent/middlewares.md`, "When a refresh happens"** (~`:162–170`):
- Sentinel bullet: "is removed when the refresh finishes" → only by the refresh that wrote it.
- Takeover bullet: replace the documented log line with the reworded one from step 03; say the previous refresh may have crashed or just be slower than the TTL.
- Add the new end-of-refresh `warn` line from step 02, explaining it means `sentinelTtlSeconds` is lower than the real refresh duration (raise it above the logged `elapsed`).
- Replace "A refresh which was taken over also removes the sentinel of its successor when it finishes (see #333)" with the guarantee: a slow refresh causes at most one redundant refresh per TTL period.
- Add a **Behaviour change** note (same style as the existing one at ~`:154`) stating the takeover log line was reworded (prefix and fields unchanged) for anyone matching its exact text.

No change to `docs/creating-middlewares.md` (its "best effort, not a lock" sentence stays accurate).

## Files to Change
- `source/source/lib/middlewares/CacheStalenessMiddleware.php` — class and constructor docblocks.
- `docs/guides/tent/middlewares.md` — "When a refresh happens" bullets and Behaviour change note.
