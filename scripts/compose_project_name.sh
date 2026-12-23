#!/usr/bin/env bash
# Prints a COMPOSE_PROJECT_NAME unique to the checkout this script runs from.
#
# Compose's default project name is derived from the directory *basename*,
# which two sibling checkouts/worktrees can share (e.g. two "tent" clones at
# different paths). This derives the name from the checkout's absolute path
# instead, so every checkout gets a stable, collision-free project name
# regardless of its directory name.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

echo "tent_$(printf '%s' "$ROOT_DIR" | shasum -a 1 | cut -c1-10)"
