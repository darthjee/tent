# Harden the version bump

Change `scripts/bump_version.sh` so it works with GNU and BSD `sed` and never writes a partial bump. Arguments and written values stay the same.

1. Keep the argument format validation.
2. Before anything else, including reading the current version when no argument is given, check that the four files exist and that each of the five patterns matches. Use `grep -q` with the same expression as the matching `sed` edit. Collect every failure, print all of them and exit non-zero.
3. Only then read the current version (when there is no argument) and compute the next one.
4. Run each edit through `sed` into a file under a `mktemp -d` directory (no `sed -i`). `README.md` gets both of its edits in one run. Remove the directory with an `EXIT` trap.
5. After every `sed` run succeeded, copy each result back with `cat "$tmp" > "$file"`, which keeps the file mode.

Stay compatible with `bash` 3.2: do not expand an empty array under `set -u`.

Relies on: [testing-and-repo-changes.md](../../../specs/release-script/testing-and-repo-changes.md#scriptsbump_versionsh), [release-flow.md](../../../specs/release-script/release-flow.md#the-version-bump)

## Files to Change
- `scripts/bump_version.sh` — check everything first, portable edits.
