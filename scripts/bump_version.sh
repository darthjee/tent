#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

README="$ROOT_DIR/README.md"
MAKEFILE="$ROOT_DIR/Makefile"
COMPOSER_JSON="$ROOT_DIR/source/composer.json"
GUIDE="$ROOT_DIR/docs/guides/tent/README.md"

# Each pattern is used both to check the files and to edit them.
CURRENT_PATTERN='\*\*Current Version:\*\* \[.*\](https://github.com/darthjee/tent/releases/tag/.*)'
NEXT_PATTERN='\*\*Next Release:\*\* \[.*\](https://github.com/darthjee/tent/compare/.*)'
MINIMUM_PATTERN='\*\*Minimum version:\*\* \[.*\](https://github.com/darthjee/tent/releases/tag/.*)'
MAKEFILE_PATTERN='^VERSION?=.*'
COMPOSER_PATTERN='"version": ".*"'

if [[ $# -ge 1 ]]; then
  VERSION="$1"
  if ! [[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Error: version must be in format X.Y.Z" >&2
    exit 1
  fi
fi

# Every file and pattern is checked before anything is read or written, so a
# bump is never partial. Failures are collected to be reported all at once.
# A string is used, as bash 3.2 cannot expand an empty array under set -u.
FAILURES=""

add_failure() {
  FAILURES="${FAILURES}Error: $1"$'\n'
}

check_file() {
  local file="$1" pattern
  shift

  if [[ ! -f "$file" ]]; then
    add_failure "file not found: $file"
    return 0
  fi

  for pattern in "$@"; do
    grep -q -- "$pattern" "$file" || add_failure "pattern not found in $file: $pattern"
  done
}

check_file "$README" "$CURRENT_PATTERN" "$NEXT_PATTERN"
check_file "$GUIDE" "$MINIMUM_PATTERN"
check_file "$MAKEFILE" "$MAKEFILE_PATTERN"
check_file "$COMPOSER_JSON" "$COMPOSER_PATTERN"

if [[ -n "$FAILURES" ]]; then
  printf '%s' "$FAILURES" >&2
  exit 1
fi

if [[ $# -eq 0 ]]; then
  CURRENT=$(grep -oE '\*\*Current Version:\*\* \[[0-9]+\.[0-9]+\.[0-9]+\]' "$README" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' || true)
  if [[ -z "$CURRENT" ]]; then
    echo "Error: could not read current version from $README" >&2
    exit 1
  fi
  MAJOR="${CURRENT%%.*}"
  REST="${CURRENT#*.}"
  MINOR="${REST%%.*}"
  PATCH="${REST#*.}"
  VERSION="${MAJOR}.${MINOR}.$((PATCH + 1))"
fi

MAJOR="${VERSION%%.*}"
REST="${VERSION#*.}"
MINOR="${REST%%.*}"
PATCH="${REST#*.}"
NEXT_VERSION="${MAJOR}.${MINOR}.$((PATCH + 1))"

# Every edit goes to a temporary file first (no sed -i, which differs between
# GNU and BSD), and the files are only written once all the edits succeeded.
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

sed \
  -e "s|$CURRENT_PATTERN|**Current Version:** [$VERSION](https://github.com/darthjee/tent/releases/tag/$VERSION)|" \
  -e "s|$NEXT_PATTERN|**Next Release:** [$NEXT_VERSION](https://github.com/darthjee/tent/compare/$VERSION...main)|" \
  "$README" > "$TMP_DIR/readme"

sed \
  "s|$MINIMUM_PATTERN|**Minimum version:** [$VERSION](https://github.com/darthjee/tent/releases/tag/$VERSION)|" \
  "$GUIDE" > "$TMP_DIR/guide"

sed \
  "s|$MAKEFILE_PATTERN|VERSION?=$VERSION|" \
  "$MAKEFILE" > "$TMP_DIR/makefile"

sed \
  "s|$COMPOSER_PATTERN|\"version\": \"$VERSION\"|" \
  "$COMPOSER_JSON" > "$TMP_DIR/composer"

# Copying the content back, instead of moving the file, keeps the file mode.
cat "$TMP_DIR/readme" > "$README"
cat "$TMP_DIR/guide" > "$GUIDE"
cat "$TMP_DIR/makefile" > "$MAKEFILE"
cat "$TMP_DIR/composer" > "$COMPOSER_JSON"

echo "Bumped to $VERSION (next release: $NEXT_VERSION)"
