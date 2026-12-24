# Lock detection and backward-compat backfill

Add `Tent\Service\ConfigurationLock`, mirroring the single-responsibility shape of the existing classes in `source/source/lib/service/` (e.g. `ServerErrorResponder`, `OutputGuard`). It decides, on every request, whether Tent is configured, checking in order:

1. **Explicit lock marker**: `source/configuration/.configured` exists. Presence alone is authoritative. It is a small JSON sentinel kept for observability only (never parsed to make the decision): `{"configuredAt": "<ISO-8601>", "method": "setup-wizard"|"backfill"}`.
2. **Backward-compat backfill**: the marker is absent, but `source/configuration/configure.php` exists and is non-empty. Treat it as already configured, and write the lock marker automatically, once, with `method: "backfill"`.
3. **Neither found**: genuinely unconfigured.

Relies on: [backend-design.md § Lock detection and backward-compat backfill](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#lock-detection-and-backward-compat-backfill).

## Files to Change

- `source/source/lib/service/ConfigurationLock.php` — new class implementing the three-step check above, keyed off `source/configuration/` (relative to `source/source/index.php`'s `__DIR__`), never off `docker_volumes/configuration/` (that's only the local dev bind-mount target for the same in-container path).
