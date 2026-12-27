# Arguments, preflight and versions

Create the entry point and everything that runs before the repository changes.

- `release.sh`: `set -euo pipefail`, source every part (all before any checkout), end with `{ main "$@"; exit; }`. Nothing else.
- `flow.sh`: `main`. Order: arguments, `cd` to the root of the script's repository, preflight, version checks, then the steps of 02 and 03.
- `args.sh`: `<X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]`. No arguments or `--help` (which wins over everything) prints the usage and exits `0`. Unknown flag, missing or second version, `v` prefix or leading zero exits `2`. The help says `--yes` also skips the confirmation before the tag, which publishes.
- `preflight.sh`: `git`, `gh`, `grep`, `sed` present; `bash` 3.2 or newer; `gh auth status`; clean tree with `git status --porcelain --untracked-files=all`; `git fetch --prune origin`. Any failure exits `1`.
- `tags.sh` (first half): remote tags from `git ls-remote --tags origin`, only `X.Y.Z`, comparing an annotated tag by its peeled commit; numeric comparison with base 10 forced; highest tag; current version from `git show origin/main:README.md`, read as `bump_version.sh` reads it; `major`/`minor`/`patch`. A version not higher than every tag exits `2`. A failed tag query is never read as "no tags": retry with `retry_once`, then exit `1`.

Relies on: [Command line](../../../specs/release-script/release-flow.md#command-line), [Preflight and working tree](../../../specs/release-script/release-flow.md#preflight-and-working-tree), [Versions and tags](../../../specs/release-script/release-flow.md#versions-and-tags), [Script structure](../../../specs/release-script/release-flow.md#script-structure)

## Files to Change
- `scripts/release.sh` — new entry point, executable.
- `scripts/release/flow.sh`, `args.sh`, `preflight.sh`, `tags.sh` — new parts.
