#!/usr/bin/env bash
#
# Releases Tent: bump, PR, CI, squash merge, CI on main and tag. Runs on the
# host, with the maintainer's git and gh credentials.
#
#   scripts/release.sh --help
#
# Every part is sourced before the first checkout, so switching branches cannot
# change the code being run.
set -euo pipefail

RELEASE_DIR="$(CDPATH='' cd "$(dirname "${BASH_SOURCE[0]}")/release" && pwd)"

source "$RELEASE_DIR/args.sh"
source "$RELEASE_DIR/preflight.sh"
source "$RELEASE_DIR/tags.sh"
source "$RELEASE_DIR/summary.sh"
source "$RELEASE_DIR/branch.sh"
source "$RELEASE_DIR/checks.sh"
source "$RELEASE_DIR/ci_wait.sh"
source "$RELEASE_DIR/pr.sh"
source "$RELEASE_DIR/merge.sh"
source "$RELEASE_DIR/main_ci.sh"
source "$RELEASE_DIR/resume.sh"
source "$RELEASE_DIR/flow.sh"

{ main "$@"; exit; }
