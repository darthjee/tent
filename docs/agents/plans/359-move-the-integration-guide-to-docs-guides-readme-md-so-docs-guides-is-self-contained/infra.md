# Infra Plan: Move the integration guide to docs/guides/README.md so docs/guides/ is self-contained

Main plan: [plan.md](plan.md)

## Shared contracts

- You can rely on this: the guide now lives at `docs/guides/README.md`, and it keeps the `**Minimum version:** [X.Y.Z](https://github.com/darthjee/tent/releases/tag/X.Y.Z)` line unchanged.

## Implementation Steps

### Step 1 — Point bump_version.sh at the new guide path

In `scripts/bump_version.sh` (line 10), change `HOW_TO_USE="$ROOT_DIR/docs/guides/how-to-use-tent.md"` to `"$ROOT_DIR/docs/guides/README.md"`. You can also rename the variable to something like `GUIDE`. Leave the `sed` pattern unchanged.

To check it, run the script's `sed` command for the guide on a temporary copy of `docs/guides/README.md`. Confirm that the **Minimum version** line changes, then discard the copy. Don't run the full script, because it would bump the real version files.

## Files to Change

- `scripts/bump_version.sh`: the guide path.
