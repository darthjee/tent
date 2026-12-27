# Command line of release.sh.
#
# Globals used: none
# Globals set: HELP, ASSUME_YES, DRY_RUN, VERSION_ARGUMENT
# Functions used: none

print_usage() {
  cat <<'USAGE'
Usage: scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]

Releases Tent: bumps the version, opens the pull request, waits for CI, squash
merges, waits for CI on main and pushes the tag, which publishes.

  X.Y.Z      release this version
  major      count from the version on origin/main
  minor
  patch

  --yes      skip the confirmations, including the one before the tag, which
             publishes; no check is skipped
  --dry-run  stop after the local commit: no push, PR, merge or tag
  --help     print this help

With no arguments, only this help is printed.
USAGE
}

# A version without prefix or leading zeros, or an increment.
is_version_argument() {
  local number='(0|[1-9][0-9]*)'

  [[ "$1" == "major" || "$1" == "minor" || "$1" == "patch" ]] && return 0
  [[ "$1" =~ ^$number\.$number\.$number$ ]]
}

# Returns 2 for wrong arguments. --help, or no argument, wins over all else.
parse_arguments() {
  local argument

  HELP=0
  ASSUME_YES=0
  DRY_RUN=0
  VERSION_ARGUMENT=""

  [[ $# -gt 0 ]] || HELP=1
  for argument in "$@"; do
    [[ "$argument" != "--help" ]] || HELP=1
  done
  [[ $HELP -eq 0 ]] || return 0

  for argument in "$@"; do
    case "$argument" in
      --yes) ASSUME_YES=1 ;;
      --dry-run) DRY_RUN=1 ;;
      -*)
        echo "Unknown option: $argument" >&2
        return 2
        ;;
      *)
        if [[ -n "$VERSION_ARGUMENT" ]]; then
          echo "Only one version may be given" >&2
          return 2
        fi
        if ! is_version_argument "$argument"; then
          echo "Invalid version: $argument (expected X.Y.Z, major, minor or patch)" >&2
          return 2
        fi
        VERSION_ARGUMENT="$argument"
        ;;
    esac
  done

  if [[ -z "$VERSION_ARGUMENT" ]]; then
    echo "Missing version" >&2
    return 2
  fi
}
