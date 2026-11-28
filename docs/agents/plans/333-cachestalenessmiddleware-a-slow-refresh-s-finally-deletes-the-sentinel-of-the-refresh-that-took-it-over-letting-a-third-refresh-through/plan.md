# Plan: CacheStalenessMiddleware: a slow refresh's finally deletes the sentinel of the refresh that took it over, letting a third refresh through

Issue: [333-cachestalenessmiddleware-a-slow-refresh-s-finally-deletes-the-sentinel-of-the-refresh-that-took-it-over-letting-a-third-refresh-through.md](../../issues/333-cachestalenessmiddleware-a-slow-refresh-s-finally-deletes-the-sentinel-of-the-refresh-that-took-it-over-letting-a-third-refresh-through.md)

## Overview
Make the background refresh's `finally` remove the `.refreshing` sentinel only when it still holds the timestamp that refresh wrote (the bare timestamp is already unique across a takeover), log a `warn` when it was taken over, reword the takeover-side warn, and add an optional injectable clock so the race is testable deterministically. No sentinel format, configuration or `build()` change.

See [tent.md](tent.md) for the full plan.
